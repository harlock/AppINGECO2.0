<?php

namespace App\Http\Controllers;

use App\Models\UserRole;
use App\Support\ExpedienteFiles;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class ResourceDocumentsController extends Controller
{
    public function index(Request $request)
    {
        $role = $request->user()->activeRole();
        abort_unless(isset(UserRole::LABELS[$role]), 403);
        $manage = $role === UserRole::ADMIN;
        $documents = DB::table('resource_documents')
            ->when(!$manage, fn ($query) => $query->where('active', true)
                ->whereIn('id', $this->accessForRole($role)))
            ->orderBy('title')->orderBy('id')->paginate(20);
        $audiences = $manage
            ? DB::table('resource_document_roles')->whereIn('document_id', $documents->pluck('id'))->get()->groupBy('document_id')
            : collect();

        return view('documentos.index', compact('documents', 'manage', 'audiences', 'role'));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'title' => 'required|string|max:150',
            'document' => 'required|file|mimes:pdf,docx,xlsx|max:10240',
            'roles' => 'required|array|min:1',
            'roles.*' => ['required', 'integer', 'distinct', Rule::in(array_keys(UserRole::LABELS))],
        ], [
            'title.required' => 'Escribe el nombre del documento.',
            'document.required' => 'Selecciona un archivo.',
            'document.mimes' => 'Selecciona un archivo PDF, Word (.docx) o Excel (.xlsx).',
            'document.max' => 'El archivo debe pesar como máximo 10 MB.',
            'roles.required' => 'Elige al menos un perfil que pueda consultar el documento.',
        ]);

        ExpedienteFiles::transaction(function (ExpedienteFiles $files) use ($request, $data) {
            $file = $request->file('document');
            $id = DB::table('resource_documents')->insertGetId([
                'title' => $data['title'],
                'path' => $files->store($file, 'recursos'),
                'extension' => $file->guessExtension(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('resource_document_roles')->insert(array_map(
                fn ($role) => ['document_id' => $id, 'role' => (int) $role], $data['roles']
            ));
        });

        return redirect()->route('resource-documents.index')->with('success', 'Documento publicado para los perfiles seleccionados.');
    }

    public function update(Request $request, int $document)
    {
        $data = $request->validate(['active' => 'required|boolean']);
        abort_unless(DB::table('resource_documents')->where('id', $document)->exists(), 404);
        DB::table('resource_documents')->where('id', $document)
            ->update(['active' => (bool) $data['active'], 'updated_at' => now()]);

        return back()->with('success', 'Disponibilidad del documento actualizada.');
    }

    public function download(Request $request, int $document)
    {
        $role = $request->user()->activeRole();
        abort_unless(isset(UserRole::LABELS[$role]), 403);
        $record = DB::table('resource_documents')->where('id', $document)
            ->when($role !== UserRole::ADMIN, fn ($query) => $query->where('active', true)
                ->whereIn('id', $this->accessForRole($role)))->first();
        abort_if(!$record, 404);

        $filename = Str::slug($record->title) ?: 'documento';

        return ExpedienteFiles::download($record->path, $filename . '.' . $record->extension);
    }

    private function accessForRole(int $role)
    {
        return DB::table('resource_document_roles')->where('role', $role)->select('document_id');
    }
}
