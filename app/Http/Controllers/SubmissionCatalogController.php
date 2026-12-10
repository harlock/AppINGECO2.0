<?php

namespace App\Http\Controllers;

use App\Models\Mesa;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class SubmissionCatalogController extends Controller
{
    public function index(Request $request)
    {
        $catalogs = ['revista' => 'Revistas', 'area' => 'Áreas', 'modalidad' => 'Modalidades'];
        $type = $request->validate(['tipo' => 'nullable|in:revista,area,modalidad'])['tipo'] ?? 'revista';
        $options = $type === 'area'
            ? Mesa::withTrashed()->orderBy('descripcion')->paginate(20)->withQueryString()
            : DB::table('submission_options')->where('type', $type)->orderBy('label')->paginate(20)->withQueryString();

        return view('administrador.catalogos', compact('catalogs', 'type', 'options'));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'type' => 'required|in:revista,modalidad,area',
            'label' => 'required|string|max:150',
        ]);
        if ($data['type'] === 'area') {
            $request->validate(['label' => ['unique:mesas,descripcion']]);
            Mesa::create(['descripcion' => $data['label']]);
        } else {
            $request->validate(['label' => [Rule::unique('submission_options')->where('type', $data['type'])]]);
            DB::table('submission_options')->insert($data);
        }

        return redirect()->route('submission.catalog.index', ['tipo' => $data['type']])->with('success', 'Opción agregada al registro.');
    }

    public function update(Request $request, string $type, int $id)
    {
        $active = (bool) $request->validate(['active' => 'required|boolean'])['active'];
        if ($type === 'area') {
            $area = Mesa::withTrashed()->findOrFail($id);
            $active ? $area->restore() : $area->delete();
        } else {
            $options = DB::table('submission_options')->where('type', $type)->where('id', $id);
            abort_unless($options->exists(), 404);
            $options->update(['active' => $active]);
        }

        return redirect()->route('submission.catalog.index', ['tipo' => $type])->with('success', 'Disponibilidad actualizada.');
    }
}
