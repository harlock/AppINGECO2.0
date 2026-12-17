<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\User;
use App\Models\UserRole;
use App\Models\Mesa;
use App\Models\Articulo;
use App\Models\AsignaRevisores;
use Illuminate\Support\Facades\Auth;
use App\Support\OperationalMail;
use App\Mail\RevisorAsignadoEmail;
use Illuminate\Support\Facades\DB;

class lideresController extends Controller
{
    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index(Request $request)
    {
        $mesa = $request->user()->mesaForRole(UserRole::LEADER);
        $reviewers = User::forMesaRole(UserRole::REVIEWER)
            ->where('user_roles.mesa_id', $mesa)->whereNotNull('user_roles.mesa_id')->whereNotNull('users.email_verified_at')
            ->orderBy('name')->get();
        $scope = Articulo::inProcess()->where('id_mesa', $mesa)->whereNotNull('id_mesa');
        $unassigned = (clone $scope)->where('estado', 0)
            ->whereNotIn('id_articulo', AsignaRevisores::whereNotNull('id_articulo')->select('id_articulo'))
            ->latest()->paginate(15, ['*'], 'pendientes');
        $assignments = AsignaRevisores::query()
            ->join('articulos', 'articulos.id_articulo', '=', 'asigna_revisores.id_articulo')
            ->join('users', 'users.id', '=', 'asigna_revisores.id_user')
            ->whereIn('articulos.id_articulo', $scope->select('id_articulo'))
            ->select('asigna_revisores.id', 'asigna_revisores.id_user as reviewer_id', 'articulos.id_articulo', 'articulos.id_user as author_id', 'articulos.titulo', 'articulos.estado', 'users.name', 'users.ap_paterno', 'asigna_revisores.created_at as assigned_at', 'articulos.updated_at as article_updated_at')
            ->latest('asigna_revisores.updated_at')->paginate(15, ['*'], 'asignaciones');

        $history = DB::table('reviewer_reassignments as reassignment')
            ->leftJoin('users as previous', 'previous.id', '=', 'reassignment.previous_reviewer_id')
            ->leftJoin('users as next', 'next.id', '=', 'reassignment.new_reviewer_id')
            ->leftJoin('users as leader', 'leader.id', '=', 'reassignment.leader_id')
            ->whereIn('reassignment.article_id', $assignments->pluck('id_articulo'))
            ->latest('reassignment.id')
            ->get(['reassignment.*', 'previous.name as previous_name', 'next.name as next_name', 'leader.name as leader_name'])
            ->groupBy('article_id');

        return view('lideres.index', compact('reviewers', 'unassigned', 'assignments', 'history'));
    }

    public function vistaArtRev(Request $request)
    {
        //dd($request);
        $texto = trim($request->get('texto'));
        $usuario = Auth::user();
        //dd($texto);
        if ($texto == "/1") {
            $Artic = DB::table('asigna_revisores')
                ->join('articulos', 'articulos.id_articulo', '=', 'asigna_revisores.id_articulo')
                ->join('mesas', 'mesas.id_mesa', 'articulos.id_mesa')
                ->where(fn ($query) => $query->whereNull('articulos.estado')->orWhere('articulos.estado', '!=', Articulo::WITHDRAWN))
                ->join('users', 'users.id', '=', 'asigna_revisores.id_user')
                ->where('articulos.estado', 1)
                ->where("articulos.id_mesa", $usuario->mesaForRole(UserRole::LEADER))
                ->select(
                    'articulos.id_articulo',
                    'articulos.revista',
                    'articulos.titulo',
                    'articulos.estado',
                    'articulos.modalidad',
                    'articulos.archivo',
                    'mesas.descripcion',
                    'users.id',
                    'users.telefono',
                    'users.email',
                    DB::raw("CONCAT(users.name, ' ', users.ap_paterno, ' ', users.ap_materno) as nombreCompleto"),
                )
                ->orderBy('users.created_at', 'desc')
                ->get();
        } elseif ($texto == "/2") {
            $Artic = DB::table('asigna_revisores')
                ->join('articulos', 'articulos.id_articulo', '=', 'asigna_revisores.id_articulo')
                ->join('mesas', 'mesas.id_mesa', 'articulos.id_mesa')
                ->where(fn ($query) => $query->whereNull('articulos.estado')->orWhere('articulos.estado', '!=', Articulo::WITHDRAWN))
                ->join('users', 'users.id', '=', 'asigna_revisores.id_user')
                ->where('articulos.estado', 2)
                ->where("articulos.id_mesa", $usuario->mesaForRole(UserRole::LEADER))
                ->select(
                    'articulos.id_articulo',
                    'articulos.revista',
                    'articulos.titulo',
                    'articulos.estado',
                    'articulos.modalidad',
                    'articulos.archivo',
                    'mesas.descripcion',
                    'users.id',
                    'users.telefono',
                    'users.email',
                    DB::raw("CONCAT(users.name, ' ', users.ap_paterno, ' ', users.ap_materno) as nombreCompleto"),

                )
                ->orderBy('users.created_at', 'desc')
                ->get();
        }
        elseif ($texto == "/0") {
            $Artic = DB::table('articulos')
                ->join('mesas', 'mesas.id_mesa', '=', 'articulos.id_mesa')
                ->where(fn ($query) => $query->whereNull('articulos.estado')->orWhere('articulos.estado', '!=', Articulo::WITHDRAWN))
                ->join('users', 'users.id', '=', 'articulos.id_user')
                ->where('articulos.estado', 0)
                ->where("articulos.id_mesa", $usuario->mesaForRole(UserRole::LEADER))
                ->select(
                    'articulos.id_articulo',
                    'articulos.revista',
                    'articulos.titulo',
                    'articulos.estado',
                    'articulos.modalidad',
                    'articulos.archivo',
                    'mesas.descripcion',
                    'users.id',
                    'users.telefono',
                    'users.email',
                    DB::raw("CONCAT(users.name, ' ', users.ap_paterno, ' ', users.ap_materno) as nombreCompleto")
                )
                ->orderBy('users.created_at', 'desc')
                ->get();
        }

        elseif ($texto == "/4") {
            $Artic = DB::table('asigna_revisores')
                ->join('articulos', 'articulos.id_articulo', '=', 'asigna_revisores.id_articulo')
                ->join('mesas', 'mesas.id_mesa', 'articulos.id_mesa')
                ->where(fn ($query) => $query->whereNull('articulos.estado')->orWhere('articulos.estado', '!=', Articulo::WITHDRAWN))
                ->join('users', 'users.id', '=', 'asigna_revisores.id_user')
                ->whereIn('articulos.estado', [3,4])
                ->where("articulos.id_mesa", $usuario->mesaForRole(UserRole::LEADER))
                ->select(
                    'articulos.id_articulo',
                    'articulos.revista',
                    'articulos.titulo',
                    'articulos.estado',
                    'articulos.modalidad',
                    'articulos.archivo',
                    'mesas.descripcion',
                    'users.id',
                    'users.telefono',
                    'users.email',
                    DB::raw("CONCAT(users.name, ' ', users.ap_paterno, ' ', users.ap_materno) as nombreCompleto"),

                )
                ->orderBy('users.created_at', 'desc')
                ->get();
        } elseif ($texto == "/6") {
            $Artic = DB::table('asigna_revisores')
                ->join('articulos', 'articulos.id_articulo', '=', 'asigna_revisores.id_articulo')
                ->join('mesas', 'mesas.id_mesa', 'articulos.id_mesa')
                ->where(fn ($query) => $query->whereNull('articulos.estado')->orWhere('articulos.estado', '!=', Articulo::WITHDRAWN))
                ->join('users', 'users.id', '=', 'asigna_revisores.id_user')
                ->where("articulos.id_mesa", $usuario->mesaForRole(UserRole::LEADER))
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
                    'mesas.descripcion',
                    'users.id',
                    'users.telefono',
                    'users.email',
                    DB::raw("CONCAT(users.name, ' ', users.ap_paterno, ' ', users.ap_materno) as nombreCompleto"),

                )
                ->orderBy('users.created_at', 'desc')
                ->get();
        } elseif ($texto == "/5") {
            $Artic = DB::table('asigna_revisores')
                ->join('articulos', 'articulos.id_articulo', '=', 'asigna_revisores.id_articulo')
                ->join('mesas', 'mesas.id_mesa', 'articulos.id_mesa')
                ->where(fn ($query) => $query->whereNull('articulos.estado')->orWhere('articulos.estado', '!=', Articulo::WITHDRAWN))
                ->join('users', 'users.id', '=', 'asigna_revisores.id_user')
                ->where('articulos.estado', 5)
                ->where("articulos.id_mesa", $usuario->mesaForRole(UserRole::LEADER))
                ->select(
                    'articulos.id_articulo',
                    'articulos.revista',
                    'articulos.titulo',
                    'articulos.estado',
                    'articulos.modalidad',
                    'articulos.archivo',
                    'mesas.descripcion',
                    'users.id',
                    'users.telefono',
                    'users.email',
                    DB::raw("CONCAT(users.name, ' ', users.ap_paterno, ' ', users.ap_materno) as nombreCompleto"),

                )
                ->orderBy('users.created_at', 'desc')
                ->get();
        } else {
            $Artic = DB::table('asigna_revisores')
               ->join('articulos', 'articulos.id_articulo', '=', 'asigna_revisores.id_articulo')
                ->join('mesas', 'mesas.id_mesa', 'articulos.id_mesa')
                ->where(fn ($query) => $query->whereNull('articulos.estado')->orWhere('articulos.estado', '!=', Articulo::WITHDRAWN))
                ->join('users', 'users.id', '=', 'asigna_revisores.id_user')
                ->where("articulos.id_mesa", $usuario->mesaForRole(UserRole::LEADER))
                ->where(function ($query) use ($texto) {
                   // $query->WhereRaw("CONCAT(users.name, ' ', users.ap_paterno, ' ',users.ap_materno) LIKE ?", ['%' . $texto . '%'])
                       $query ->orWhere('articulos.titulo', 'LIKE', '%' . $texto . '%')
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
                    'mesas.descripcion',
                    'users.id',
                    'users.telefono',
                    'users.email',
                    DB::raw("CONCAT(users.name, ' ', users.ap_paterno, ' ', users.ap_materno) as nombreCompleto"),

                )
               ->orderBy('users.created_at', 'desc')
                ->get();
        }
        //dd($Artic);
        return view('lideres.articulos_revision', compact('Artic'));
    }
    public function store(Request $request)
    {
        $validated = $request->validate([
            'id_articulo' => 'required|integer',
            'id' => 'required|integer',
        ]);

        $mesa = $request->user()->mesaForRole(UserRole::LEADER);
        abort_if($mesa === null, 403);
        $revisor = User::forMesaRole(UserRole::REVIEWER)
            ->where('user_roles.mesa_id', $mesa)->findOrFail($validated['id']);

        DB::transaction(function () use ($validated, $mesa, $revisor) {
            $articulo = Articulo::where('id_mesa', $mesa)->lockForUpdate()->findOrFail($validated['id_articulo']);
            abort_if((int) $articulo->id_user === (int) $revisor->id, 422,
                'El autor no puede revisar su propio artículo.');
            abort_if(AsignaRevisores::where('id_articulo', $articulo->id_articulo)->exists(),
                422, 'El artículo ya tiene un revisor asignado.');
            AsignaRevisores::create([
                'id_articulo' => $articulo->id_articulo,
                'id_user' => $revisor->id,
            ]);
            abort_unless((int) $articulo->estado === 0, 409, 'Solo se pueden asignar artículos recibidos.');
            $articulo->estado = 4;
            $articulo->archivos_bloqueados = true;
            $articulo->save();
            OperationalMail::queue($revisor->email, new RevisorAsignadoEmail($articulo->titulo, $articulo->revista, $articulo->modalidad));

        });

        return redirect()->route('lideres.index')->with('success', 'Revisor asignado correctamente.');
    }

    public function reassign(Request $request, int $id)
    {
        $data = $request->validate([
            'reviewer' => 'required|integer',
            'reason' => 'required|string|max:500',
            'previous_reviewer' => 'required|integer',
        ]);
        $leader = $request->user();
        $mesa = $leader->mesaForRole(UserRole::LEADER);
        abort_if($mesa === null, 403);
        $assignment = AsignaRevisores::findOrFail($id);

        DB::transaction(function () use ($data, $leader, $mesa, $assignment) {
            $article = Articulo::where('id_mesa', $mesa)->lockForUpdate()->findOrFail($assignment->id_articulo);
            $current = AsignaRevisores::lockForUpdate()->findOrFail($assignment->id);
            abort_unless(in_array((int) $article->estado, [3, 4], true), 409, 'Solo se pueden reasignar evaluaciones pendientes.');
            abort_unless((int) $current->id_user === (int) $data['previous_reviewer'], 409, 'La asignación cambió. Recarga la página.');
            $reviewer = User::forMesaRole(UserRole::REVIEWER)->where('user_roles.mesa_id', $mesa)
                ->whereNotNull('users.email_verified_at')->findOrFail($data['reviewer']);
            abort_if((int) $reviewer->id === (int) $article->id_user || (int) $reviewer->id === (int) $current->id_user
                || AsignaRevisores::where('id_articulo', $article->id_articulo)->where('id_user', $reviewer->id)->exists(),
                422, 'Selecciona otro Árbitro de la mesa.');

            DB::table('reviewer_reassignments')->insert([
                'article_id' => $article->id_articulo,
                'previous_reviewer_id' => $current->id_user,
                'new_reviewer_id' => $reviewer->id,
                'leader_id' => $leader->id,
                'reason' => $data['reason'],
                'created_at' => now(),
            ]);
            $current->id_user = $reviewer->id;
            $current->created_at = now();
            $current->save();
            OperationalMail::queue($reviewer->email, new RevisorAsignadoEmail($article->titulo, $article->revista, $article->modalidad));
        });

        return back()->with('success', 'Artículo reasignado. El cambio quedó registrado.');
    }

    public function eliminarRevArtic($id)
    {
        $mesa = auth()->user()->mesaForRole(UserRole::LEADER);
        abort_if($mesa === null, 403);
        DB::transaction(function () use ($id, $mesa) {
            $assignment = AsignaRevisores::findOrFail($id);
            $article = Articulo::where('id_mesa', $mesa)->lockForUpdate()->findOrFail($assignment->id_articulo);
            abort_unless(in_array((int) $article->estado, [3, 4], true), 409, 'El artículo ya tiene dictamen.');
            $assignment->delete();
            if (!AsignaRevisores::where('id_articulo', $article->id_articulo)->exists()) {
                $article->update(['estado' => 0]);
            }
        });
        return redirect()->back();
    }
}
