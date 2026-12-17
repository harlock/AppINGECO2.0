<?php

namespace App\Http\Controllers;

use App\Models\Articulo;
use App\Models\PeriodoArticulo;
use App\Support\ExpedienteFiles;
use App\Support\OperationalMail;
use Illuminate\Validation\ValidationException;
use App\Models\UserRole;
use App\Models\Mesa;
use App\Models\AutoresCorrespondencia;
use App\Models\AsignaRevisores;
use App\Models\User;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Response;
use App\Mail\ArticulosEmail;
use App\Mail\ReenvioArticulosEmail;
use App\Mail\ArticulosAceptadosEmail;
use App\Mail\ArticulosRechazadosEmail;
use App\Mail\ArticulosAceptadosCambiosEmail;
use App\Models\ArchivosDerechos;

use ZipArchive;
use App\Models\ComprobantePago;
use App\Exports\ConsultaExport;
use Maatwebsite\Excel\Facades\Excel;

class ArticuloController extends Controller
{
    public $id_articulo, $titulo, $archivo, $id_mesa,
        $id_autor, $nom_autor, $ap_autor, $am_autor, $correo, $tel;
    public $id;
    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index(Request $request)
    {
        $user = $request->user();
        $texto = trim((string) $request->query('texto'));
        $state = $request->query('estado', 'todos');
        $articles = Articulo::assignedToReviewer($user)
            ->addSelect(['latest_revision' => DB::table('article_revisions')->select('id')
                ->whereColumn('article_id', 'articulos.id_articulo')->latest('id')->limit(1)])
            ->with(['ultimaCarta', 'mesas', 'reviewAssignments' => fn ($query) => $query->where('id_user', $user->id)->latest('created_at')])
            ->when($texto !== '', fn ($query) => $query->where('titulo', 'like', "%{$texto}%"))
            ->when($state === 'pendientes', fn ($query) => $query->pendingReview())
            ->latest('updated_at')->orderByDesc('id_articulo')->paginate(15)->withQueryString();

        return view('articulos.index', compact('articles', 'texto', 'state'));
    }

    public function showArticulos(Request $request)
    {
        $texto = trim((string) $request->query('texto'));
        $articulos = Articulo::inProcess()->where('id_user', $request->user()->id)
            ->with(['mesas', 'pago', 'ultimaCarta'])
            ->when($texto !== '', fn ($query) => $query->where('titulo', 'like', "%{$texto}%"))
            ->latest()->orderByDesc('id_articulo')->paginate(15)->withQueryString();

        return view('enviar_articulo.lista_articulos', compact('articulos', 'texto'));
    }

    public function showUpdateFiles()
    {
        $articles = Articulo::where('id_user', auth()->id())
            ->whereIn('estado', [0, Articulo::FILE_CORRECTION])->where('archivos_bloqueados', false)
            ->with('mesas')->latest()->paginate(15);

        return view('articulos.update_files', compact('articles'));
    }

    public function updateFiles(Request $request, int $id_articulo)
    {
        ExpedienteFiles::transaction(function (ExpedienteFiles $files) use ($request, $id_articulo) {
            $article = Articulo::where('id_user', $request->user()->id)->lockForUpdate()->findOrFail($id_articulo);
            abort_unless(in_array((int) $article->estado, [0, Articulo::FILE_CORRECTION], true) && !$article->archivos_bloqueados, 409,
                'Los archivos quedan bloqueados desde la primera asignación a un evaluador.');
            $request->validate([
                'articulo' => 'nullable|required_without_all:antiplagio,declaratoria_ia|file|mimes:doc,docx|max:10240',
                'antiplagio' => 'nullable|array|min:1|max:10',
                'antiplagio.*' => 'required|file|mimes:pdf|max:5120',
                'declaratoria_ia' => ($article->declaratoria_ia ? 'nullable' : 'required') . '|file|mimes:pdf|max:5120',
            ], [
                'articulo.required_without_all' => 'Selecciona al menos un archivo para actualizar.',
                'antiplagio.max' => 'Puedes cargar hasta 10 PDF de similitud.',
                'antiplagio.*.mimes' => 'Cada reporte de similitud debe ser un PDF.',
                'antiplagio.*.max' => 'Cada reporte de similitud debe pesar como máximo 5 MB.',
                'declaratoria_ia.required' => 'Debes cargar la declaratoria de IA en PDF.',
            ]);

            if ($request->hasFile('articulo')) {
                $article->archivo = $files->store($request->file('articulo'), 'articulos');
            }
            if ($request->hasFile('antiplagio')) {
                $reports = $this->distinctSimilarityReports($request->file('antiplagio'), 'antiplagio');
                $article->archivo_plagio = $files->store($reports[0], 'similitud');
                DB::table('article_similarity_files')->where('article_id', $id_articulo)->delete();
                $this->storeSupplementalSimilarity($files, $id_articulo, $reports);
            }
            if ($request->hasFile('declaratoria_ia')) {
                $article->declaratoria_ia = $files->store($request->file('declaratoria_ia'), 'declaratorias-ia');
            }
            $article->estado = 0;
            $article->save();
        });

        return back()->with('success', 'Archivos actualizados.');
    }

    public function articAdministrador(Request $request)
    {
        //dd($request);
        $texto = trim($request->get('texto'));
        //dd($texto);
        if ($texto == "/1") {
            $Artic = DB::table('asigna_revisores')
                ->join('articulos', 'articulos.id_articulo', '=', 'asigna_revisores.id_articulo')
                ->join('mesas', 'mesas.id_mesa', 'articulos.id_mesa')
                ->where(fn ($query) => $query->whereNull('articulos.estado')->orWhere('articulos.estado', '!=', Articulo::WITHDRAWN))
                ->join('users', 'users.id', '=', 'articulos.id_user')
                ->where('articulos.estado', 1)
                ->select(
                    'articulos.id_articulo',
                    'articulos.revista',
                    'articulos.titulo',
                    'articulos.estado',
                    'articulos.modalidad',
                    'articulos.archivo',
                    'articulos.carta_aceptacion',
                    'articulos.archivo_plagio',
                    'mesas.descripcion',
                    'users.id',
                    DB::raw("CONCAT(users.name, ' ', users.ap_paterno, ' ', users.ap_materno) as nombreCompleto"),
                    'users.telefono',
                    'users.email',
                )
                ->orderBy('users.created_at', 'desc')
                ->get();
        } elseif ($texto == "/2") {
            $Artic = DB::table('asigna_revisores')
                ->join('articulos', 'articulos.id_articulo', '=', 'asigna_revisores.id_articulo')
                ->join('mesas', 'mesas.id_mesa', 'articulos.id_mesa')
                ->where(fn ($query) => $query->whereNull('articulos.estado')->orWhere('articulos.estado', '!=', Articulo::WITHDRAWN))
                ->join('users', 'users.id', '=', 'articulos.id_user')
                ->where('articulos.estado', 2)
                ->select(
                    'articulos.id_articulo',
                    'articulos.revista',
                    'articulos.titulo',
                    'articulos.estado',
                    'articulos.modalidad',
                    'articulos.archivo',
                    'articulos.carta_aceptacion',
                    'articulos.archivo_plagio',
                    'mesas.descripcion',
                    'users.id',
                    DB::raw("CONCAT(users.name, ' ', users.ap_paterno, ' ', users.ap_materno) as nombreCompleto"),
                    'users.telefono',
                    'users.email',
                )
                ->orderBy('users.created_at', 'desc')
                ->get();
        } elseif ($texto == "/4") {
            $Artic = DB::table('asigna_revisores')
                ->join('articulos', 'articulos.id_articulo', '=', 'asigna_revisores.id_articulo')
                ->join('mesas', 'mesas.id_mesa', 'articulos.id_mesa')
                ->where(fn ($query) => $query->whereNull('articulos.estado')->orWhere('articulos.estado', '!=', Articulo::WITHDRAWN))
                ->join('users', 'users.id', '=', 'articulos.id_user')
                ->whereIn('articulos.estado', [3,4])
                ->select(
                    'articulos.id_articulo',
                    'articulos.revista',
                    'articulos.titulo',
                    'articulos.estado',
                    'articulos.modalidad',
                    'articulos.archivo',
                    'articulos.carta_aceptacion',
                    'articulos.archivo_plagio',
                    'mesas.descripcion',
                    'users.id',
                    DB::raw("CONCAT(users.name, ' ', users.ap_paterno, ' ', users.ap_materno) as nombreCompleto"),
                    'users.telefono',
                    'users.email',
                )
                ->orderBy('users.created_at', 'desc')
                ->get();
        } elseif ($texto == "/6") {
            $Artic = DB::table('asigna_revisores')
                ->join('articulos', 'articulos.id_articulo', '=', 'asigna_revisores.id_articulo')
                ->join('mesas', 'mesas.id_mesa', 'articulos.id_mesa')
                ->where(fn ($query) => $query->whereNull('articulos.estado')->orWhere('articulos.estado', '!=', Articulo::WITHDRAWN))
                ->join('users', 'users.id', '=', 'articulos.id_user')
                ->where(function ($query) use ($texto) {
                    $query->WhereRaw("CONCAT(users.name, ' ', users.ap_paterno, ' ',users.ap_materno) LIKE ?", ['%' . $texto . '%'])
                        ->orWhere('articulos.titulo', 'LIKE', '%' . $texto . '%')
                        ->orWhere('articulos.modalidad', 'LIKE', '%' . $texto . '%')
                        ->orWhere('articulos.revista', 'LIKE', '%' . $texto . '%');
                })
                ->select(
                    'articulos.id_articulo',
                    'articulos.revista',
                    'articulos.titulo',
                    'articulos.estado',
                    'articulos.modalidad',
                    'articulos.archivo',
                    'articulos.carta_aceptacion',
                    'articulos.archivo_plagio',
                    'mesas.descripcion',
                    'users.id',
                    DB::raw("CONCAT(users.name, ' ', users.ap_paterno, ' ', users.ap_materno) as nombreCompleto"),
                    'users.telefono',
                    'users.email',
                )
                ->orderBy('users.created_at', 'desc')
                ->get();
        }elseif ($texto == "/5") {
            $Artic = DB::table('asigna_revisores')
                ->join('articulos', 'articulos.id_articulo', '=', 'asigna_revisores.id_articulo')
                ->join('mesas', 'mesas.id_mesa', 'articulos.id_mesa')
                ->where(fn ($query) => $query->whereNull('articulos.estado')->orWhere('articulos.estado', '!=', Articulo::WITHDRAWN))
                ->join('users', 'users.id', '=', 'articulos.id_user')
                ->where('articulos.estado', 5)
                ->select(
                    'articulos.id_articulo',
                    'articulos.revista',
                    'articulos.titulo',
                    'articulos.estado',
                    'articulos.modalidad',
                    'articulos.archivo',
                    'articulos.carta_aceptacion',
                    'articulos.archivo_plagio',
                    'mesas.descripcion',
                    'users.id',
                    DB::raw("CONCAT(users.name, ' ', users.ap_paterno, ' ', users.ap_materno) as nombreCompleto"),
                    'users.telefono',
                    'users.email',
                )
                ->orderBy('users.created_at', 'desc')
                ->get();
        } elseif ($texto == "/7") {
            $Artic = DB::table('articulos')
                ->join('comprobante_pagos', 'articulos.id_articulo', '=', 'comprobante_pagos.id_articulo')
                ->join('mesas', 'mesas.id_mesa', 'articulos.id_mesa')
                ->where(fn ($query) => $query->whereNull('articulos.estado')->orWhere('articulos.estado', '!=', Articulo::WITHDRAWN))
                ->join('users', 'users.id', '=', 'articulos.id_user')
                ->where('articulos.estado', 1) // Solo artículos aceptados
                ->where('estado_pago', 1)
                ->select(
                    'articulos.id_articulo',
                    'articulos.revista',
                    'articulos.titulo',
                    'articulos.estado',
                    'articulos.modalidad',
                    'articulos.archivo',
                    'articulos.carta_aceptacion',
                    'articulos.archivo_plagio',
                    'mesas.descripcion',
                    'comprobante_pagos.estado_pago',
                    'users.id',
                    DB::raw("CONCAT(users.name, ' ', users.ap_paterno, ' ', users.ap_materno) as nombreCompleto"),
                    'users.telefono',
                    'users.email'
                )
                ->orderBy('users.created_at', 'desc')
                ->get();
        } else {
            // dd("ok");
            $Artic = DB::table('articulos')
                // ->join('articulos', 'articulos.id_articulo', '=', 'asigna_revisores.id_articulo')

                ->join('mesas', 'mesas.id_mesa', 'articulos.id_mesa')
                ->where(fn ($query) => $query->whereNull('articulos.estado')->orWhere('articulos.estado', '!=', Articulo::WITHDRAWN))
                ->join('users', 'users.id', '=', 'articulos.id_user')
                ->where(function ($query) use ($texto) {
                    $query->WhereRaw("CONCAT(users.name, ' ', users.ap_paterno, ' ',users.ap_materno) LIKE ?", ['%' . $texto . '%'])
                        ->orWhere('articulos.titulo', 'LIKE', '%' . $texto . '%')
                        ->orWhere('articulos.modalidad', 'LIKE', '%' . $texto . '%')
                        ->orWhere('articulos.revista', 'LIKE', '%' . $texto . '%');
                })
                ->select(
                    'articulos.id_articulo',
                    'articulos.revista',
                    'articulos.titulo',
                    'articulos.estado',
                    'articulos.modalidad',
                    'articulos.archivo',
                    'articulos.carta_aceptacion',
                    'articulos.archivo_plagio',
                    'mesas.descripcion',
                    'users.id',
                    DB::raw("CONCAT(users.name, ' ', users.ap_paterno, ' ', users.ap_materno) as nombreCompleto"),
                    'users.telefono',
                    'users.email',
                )
                ->orderBy('users.created_at', 'desc')
                ->get();
        }
        //dd($Artic);

        $pagos = DB::table('comprobante_pagos')
            ->select('id_articulo', 'comprobante', 'referencia', 'factura', 'constancia_fiscal', 'deleted_at', 'estado_pago')
            ->where('estado_pago', 1)
            ->get();

        $comprobanteUrls = [];
        foreach ($pagos as $pago) {
            $comprobanteUrls[$pago->id_articulo] = [
                'comprobante' => $pago->comprobante,
                'referencia' => $pago->referencia,
                'factura' => $pago->factura,
                'constancia_fiscal' => $pago->constancia_fiscal ? $pago->constancia_fiscal : null,
                'deleted_at' => $pago->deleted_at,
                'estado_pago' => $pago->estado_pago
            ];
        }

        $articulosConPagos = $pagos->pluck('id_articulo')->toArray();
        $expedientes = Articulo::with(['ultimaCarta', 'pago'])->whereKey($Artic->pluck('id_articulo')->unique())
            ->get()->keyBy('id_articulo');
        $autores = DB::table('articulos')
            ->join('autores_correspondencias', 'autores_correspondencias.id_autor', '=', 'articulos.id_autor')
            ->select('articulos.id_articulo', 'autores_correspondencias.correo', 'autores_correspondencias.nom_autor', 'autores_correspondencias.ap_autor', 'autores_correspondencias.am_autor', 'autores_correspondencias.tel')
            ->get()
            ->keyBy('id_articulo');

        return view('administrador.articulos_revisores', compact('Artic', 'pagos', 'comprobanteUrls', 'articulosConPagos', 'autores', 'expedientes'));
    }

    public function exportarArticulos(Request $request)
    {
        $Artic = $this->articAdministrador($request);

        return Excel::download(new ConsultaExport($Artic), 'articulos.xlsx');
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function create()
    {
        if (!PeriodoArticulo::active()->exists()) {
            return redirect()->route('show.art')->with('error', 'La recepción de artículos está cerrada.');
        }

        $mesas = Mesa::orderBy('descripcion')->get();

        $options = DB::table('submission_options')->where('active', true)->orderBy('label')->get()->groupBy('type');

        return view('enviar_articulo.create', compact('mesas', 'options'));
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function store(Request $request)
    {
        $reports = $request->files->get('archivo_plagio');
        if ($reports instanceof \Symfony\Component\HttpFoundation\File\UploadedFile) {
            $request->files->set('archivo_plagio', [$reports]);
        }
        // Validación de los datos del formulario
        $request->validate([
            'revista' => ['required', 'string', \Illuminate\Validation\Rule::exists('submission_options', 'label')
                ->where('type', 'revista')->where('active', true)],
            'titulo' => 'required|string|max:255|unique:articulos',
            'archivo' => 'required|file|mimes:docx|max:10240',
            'archivo_plagio' => 'required|array|min:1|max:10',
            'archivo_plagio.*' => 'required|file|mimes:pdf|max:5120',
            'declaratoria_ia' => 'required|file|mimes:pdf|max:5120',
            'id_mesa' => 'required|integer|exists:mesas,id_mesa,deleted_at,NULL',
            'modalidad' => ['required', 'string', \Illuminate\Validation\Rule::exists('submission_options', 'label')
                ->where('type', 'modalidad')->where('active', true)],
            'nom_autor' => 'required|string|max:255',
            'ap_autor' => 'required|string|max:255',
            'am_autor' => 'required|string|max:255',
            'correo' => 'required|email|max:255',
            'tel' => 'required|numeric|digits:10',
        ], [
            'revista.required' => 'Es necesario seleccionar una revista.',
            'titulo.required' => 'El título del artículo es obligatorio.',
            'titulo.unique' => 'Ya existe un artículo con este título. Elija otro.',
            'archivo.required' => 'Debe adjuntar un archivo para el artículo.',
            'archivo.file' => 'El archivo debe ser un documento.',
            'archivo.max' => 'El tamaño del archivo no puede superar los 10 MB.',
            'archivo.size' => 'El tamaño del archivo no puede superar los 10 MB.',
            'archivo.mimes' => 'El archivo debe estar en formato DOCX.',
            'archivo_plagio.required' => 'Debe adjuntar el archivo de plagio.',
            'archivo_plagio.file' => 'El archivo de plagio debe ser un documento.',
            'archivo_plagio.max' => 'Puedes adjuntar hasta 10 reportes de similitud.',
            'archivo_plagio.*.max' => 'Cada reporte de similitud debe pesar como máximo 5 MB.',
            'archivo_plagio.*.mimes' => 'Cada reporte de similitud debe ser un PDF.',
            'declaratoria_ia.required' => 'Adjunta la declaratoria de IA en PDF.',
            'archivo_plagio.size' => 'El tamaño del archivo de plagio no puede superar los 5 MB.',
            'archivo_plagio.mimes' => 'El archivo de plagio debe estar en formato PDF.',
            'id_mesa.exists' => 'La mesa seleccionada no es válida.',
            'modalidad.required' => 'La modalidad del artículo es necesaria.',
            'nom_autor.required' => 'Es necesario colocar el nombre del autor.',
            'nom_autor.string' => 'El nombre del autor debe ser una cadena de texto.',
            'ap_autor.required' => 'Es necesario colocar el apellido paterno del autor.',
            'ap_autor.string' => 'El apellido paterno debe ser una cadena de texto.',
            'am_autor.required' => 'Es necesario colocar el apellido materno del autor.',
            'am_autor.string' => 'El apellido materno debe ser una cadena de texto.',
            'correo.required' => 'Es necesario colocar el correo electrónico del autor.',
            'correo.email' => 'El correo electrónico debe tener un formato válido.',
            'tel.required' => 'Es necesario colocar el teléfono del autor.',
            'tel.numeric' => 'El teléfono debe contener únicamente números.',
            'tel.digits' => 'El teléfono debe tener exactamente 10 dígitos.',
        ]);



        $reports = $this->distinctSimilarityReports($request->file('archivo_plagio'), 'archivo_plagio');
        ExpedienteFiles::transaction(function (ExpedienteFiles $files) use ($request, $reports) {
            $period = PeriodoArticulo::active()->orderBy('id_periodo')->lockForUpdate()->first();
            if (!$period) {
                throw ValidationException::withMessages(['periodo' => 'La recepción de artículos está cerrada.']);
            }

            $contact = AutoresCorrespondencia::withTrashed()->firstOrCreate(['correo' => $request->correo], [
                'nom_autor' => $request->nom_autor,
                'ap_autor' => $request->ap_autor,
                'am_autor' => $request->am_autor,
                'tel' => $request->tel,
            ]);
            if ($contact->trashed()) {
                $contact->restore();
            }

            $article = Articulo::create([
                'revista' => $request->revista,
                'titulo' => $request->titulo,
                'archivo' => $files->store($request->file('archivo'), 'articulos'),
                'archivo_plagio' => $files->store($reports[0], 'similitud'),
                'modalidad' => $request->modalidad,
                'id_mesa' => $request->id_mesa,
                'id_user' => $request->user()->id,
                'id_autor' => $contact->id_autor,
                'id_periodo' => $period->id_periodo,
                'carta_aceptacion' => '',
                'declaratoria_ia' => $files->store($request->file('declaratoria_ia'), 'declaratorias-ia'),
            ]);
            $this->storeSupplementalSimilarity($files, $article->id_articulo, $reports);
            OperationalMail::queue($contact->correo, new ArticulosEmail($article->titulo, $article->revista, $article->modalidad));
        });

        return redirect()->route('show.art')->with('success', 'Artículo registrado. El correo de confirmación está en cola.');
    }

    private function distinctSimilarityReports(array $reports, string $field): array
    {
        $hashes = array_map(fn ($report) => hash_file('sha256', $report->getPathname()), $reports);
        if (count(array_unique($hashes)) !== count($reports)) {
            throw ValidationException::withMessages([$field => 'Selecciona cada reporte de similitud una sola vez. Hay PDF idénticos en la carga.']);
        }

        return array_values($reports);
    }

    private function storeSupplementalSimilarity(ExpedienteFiles $files, int $articleId, array $reports): void
    {
        foreach (array_slice($reports, 1) as $report) {
            DB::table('article_similarity_files')->insert([
                'article_id' => $articleId,
                'path' => $files->store($report, 'similitud'),
            ]);
        }
    }

    public function download($id_articulo)
    {
        $articulo = Articulo::findOrFail($id_articulo);
        abort_unless($articulo->canBeViewedBy(auth()->user()), 403);
        $file = ExpedienteFiles::path($articulo->archivo);
        abort_if($file === null, 404, 'El archivo del artículo no está disponible.');

        if (auth()->user()->activeRole() === UserRole::REVIEWER) {
            Articulo::whereKey($id_articulo)->where('estado', 4)->update(['estado' => 3]);
        }

        return response()->download($file);
    }

    public function downloadPlagio($id_articulo)
    {
        return $this->downloadField($id_articulo, 'archivo_plagio');
    }

    public function downloadExtraSimilarity(int $article, int $report)
    {
        $record = Articulo::findOrFail($article);
        abort_unless($record->canBeViewedBy(auth()->user()), 403);
        $file = DB::table('article_similarity_files')->where('article_id', $article)->find($report);
        abort_if(!$file, 404);

        return ExpedienteFiles::download($file->path);
    }

    public function downloadAiDeclaration(int $id_articulo)
    {
        return $this->downloadField($id_articulo, 'declaratoria_ia');
    }

    public function downloadRejectionLetter(int $id_articulo)
    {
        return $this->downloadField($id_articulo, 'carta_rechazo');
    }

    public function downloadRevision(int $id_articulo)
    {
        $article = Articulo::findOrFail($id_articulo);
        abort_unless($article->canBeViewedBy(auth()->user()), 403);
        $path = DB::table('article_revisions')->where('article_id', $id_articulo)->latest('id')->value('path');

        return ExpedienteFiles::download($path);
    }

    public function downloadCarta($id_articulo)
    {
        return $this->downloadField($id_articulo, 'carta_aceptacion');
    }

    public function downloadEvaluacion($id_articulo)
    {
        return $this->downloadField($id_articulo, 'archivo_evaluacion');
    }

    private function downloadField(int $id, string $field)
    {
        $article = Articulo::findOrFail($id);
        abort_unless($article->canBeViewedBy(auth()->user()), 403);

        return ExpedienteFiles::download($article->$field);
    }

    public function downloadArchivoDerecho($id_articulo)
    {
        $article = Articulo::findOrFail($id_articulo);
        abort_unless($article->canBeViewedBy(auth()->user()), 403);

        return ExpedienteFiles::download($article->derechos()->latest('id_derecho')->firstOrFail()->archivo_derecho);
    }

    public function download_zip()
    {
        $user = auth()->user();
        abort_unless($user->activeRole() === UserRole::REVIEWER, 403);
        $mesa = $user->mesaForRole(UserRole::REVIEWER);
        abort_if($mesa === null, 403);

        $articulos = Articulo::assignedToReviewer($user)->get();
        $path = tempnam(sys_get_temp_dir(), 'ingeco-');
        abort_if($path === false, 500);
        $zip = new ZipArchive();

        try {
            abort_unless($zip->open($path, ZipArchive::OVERWRITE) === true, 500);
            $count = 0;
            foreach ($articulos as $articulo) {
                $file = ExpedienteFiles::path($articulo->archivo);
                if ($file && $zip->addFile($file, basename($file))) {
                    $count++;
                }
            }

            $closed = $zip->close();
            abort_if($count === 0, 404, 'No hay artículos disponibles para descargar.');
            abort_unless($closed, 500);

            return Response::download($path, 'articulos.zip')->deleteFileAfterSend(true);
        } catch (\Throwable $exception) {
            if (is_file($path)) {
                unlink($path);
            }
            throw $exception;
        }
    }

    /**
     * Update the specified resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \App\Models\Articulo  $articulo
     * @return \Illuminate\Http\Response
     */
    public function update(Request $request, Articulo $evaluar_art)
    {
        abort_unless($evaluar_art->canBeReviewedBy($request->user()), 403);

        $data = $request->validate([
            'estado' => 'required|integer|in:1,2,5',
            'archivo' => 'prohibited',
            'archivo_evaluacion' => 'required|file|mimes:pdf|max:10240',
            'carta_aceptacion' => 'exclude_unless:estado,1|required|file|mimes:pdf|max:10240',
            'carta_rechazo' => 'exclude_unless:estado,2|required|file|mimes:pdf|max:10240',
        ], [
            'archivo_evaluacion.required' => 'Adjunta la evaluación en PDF antes de enviar.',
            'carta_aceptacion.required' => 'Adjunta la carta de aceptación en PDF.',
            'carta_rechazo.required' => 'Adjunta la carta de rechazo en PDF.',
        ]);
        $state = (int) $data['estado'];

        ExpedienteFiles::transaction(function (ExpedienteFiles $files) use ($request, $evaluar_art, $state) {
            $article = Articulo::lockForUpdate()->findOrFail($evaluar_art->id_articulo);
            abort_unless($article->canBeReviewedBy($request->user()), 403);
            abort_unless(in_array((int) $article->estado, [3, 4], true), 409, 'El artículo ya tiene dictamen o no está en revisión.');

            $article->estado = $state;
            $article->archivo_evaluacion = $files->store($request->file('archivo_evaluacion'), 'evaluaciones');
            $article->carta_aceptacion = $state === 1 ? $files->store($request->file('carta_aceptacion'), 'cartas') : '';
            $article->carta_rechazo = $state === 2 ? $files->store($request->file('carta_rechazo'), 'cartas') : null;
            $article->save();

            $mail = match ($state) {
                1 => ArticulosAceptadosEmail::class,
                2 => ArticulosRechazadosEmail::class,
                5 => ArticulosAceptadosCambiosEmail::class,
            };
            OperationalMail::queue($article->autorCorrespondencia?->correo, new $mail($article->titulo, $article->revista, $article->modalidad));
        });

        return redirect()->route('list.art', ['estado' => 'todos'])->with('success', 'Evaluación publicada. El correo al autor quedó en cola.');
    }
    public function submitRevision(Request $request, int $id_articulo)
    {
        $request->validate(['revision' => 'required|file|mimes:doc,docx|max:10240']);

        ExpedienteFiles::transaction(function (ExpedienteFiles $files) use ($request, $id_articulo) {
            $article = Articulo::where('id_user', $request->user()->id)->lockForUpdate()->findOrFail($id_articulo);
            abort_unless((int) $article->estado === 5, 409, 'Solo se admite una versión corregida cuando el dictamen solicita cambios.');
            $reviewers = User::forMesaRole(UserRole::REVIEWER)->whereNotNull('email_verified_at')
                ->where('user_roles.mesa_id', $article->id_mesa)
                ->whereIn('users.id', $article->reviewAssignments()->select('id_user'))->get();
            if ($reviewers->isEmpty()) {
                throw ValidationException::withMessages(['revision' => 'El expediente requiere un árbitro vigente antes de reenviar.']);
            }

            DB::table('article_revisions')->insert([
                'article_id' => $article->id_articulo,
                'path' => $files->store($request->file('revision'), 'versiones'),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $article->update(['estado' => 4, 'fecha_reenvio' => now()]);
            foreach ($reviewers as $reviewer) {
                OperationalMail::queue($reviewer->email, new ReenvioArticulosEmail($article->titulo, $article->revista, $article->modalidad));
            }
        });

        return back()->with('success', 'Versión corregida enviada. El aviso al árbitro quedó en cola.');
    }
}
