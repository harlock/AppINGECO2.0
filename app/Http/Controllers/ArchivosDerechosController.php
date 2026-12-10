<?php

namespace App\Http\Controllers;

use App\Models\Articulo;
use App\Support\ExpedienteFiles;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ArchivosDerechosController extends Controller
{
    public function store(Request $request)
    {
        $data = $request->validate([
            'id_articulo' => 'required|integer',
            'archivo_derecho' => 'required|file|mimes:pdf|max:5120',
        ]);

        ExpedienteFiles::transaction(function (ExpedienteFiles $files) use ($request, $data) {
            $article = Articulo::where('id_user', $request->user()->id)->lockForUpdate()->findOrFail($data['id_articulo']);
            abort_unless((int) $article->estado === 1, 409, 'El artículo debe estar aceptado.');
            $rights = $article->derechos()->latest('id_derecho')->first();
            abort_if($rights && (int) $rights->estado === 1, 409, 'La carta de derechos ya fue aprobada.');
            $fields = [
                'archivo_derecho' => $files->store($request->file('archivo_derecho'), 'derechos'),
                'estado' => 3,
                'mensaje' => null,
            ];
            $rights ? $rights->update($fields) : $article->derechos()->create($fields);
        });

        return back()->with('success', 'Carta de derechos enviada a revisión.');
    }

    public function update(Request $request, int $id)
    {
        $data = $request->validate([
            'estado' => 'required|integer|in:1,2',
            'mensaje' => 'nullable|required_if:estado,2|string|max:255',
        ]);

        DB::transaction(function () use ($request, $id, $data) {
            $article = Articulo::lockForUpdate()->findOrFail($id);
            abort_unless($article->canBeReviewedBy($request->user()), 403);
            abort_unless((int) $article->estado === 1, 409, 'El artículo debe estar aceptado.');
            $rights = $article->derechos()->latest('id_derecho')->firstOrFail();
            if ((int) $rights->estado === (int) $data['estado']) {
                return;
            }
            abort_if((int) $rights->estado === 1, 409, 'La carta de derechos ya fue aprobada.');
            $rights->update(['estado' => $data['estado'], 'mensaje' => $data['mensaje'] ?? null]);
        });

        return back()->with('success', 'Revisión de la carta guardada.');
    }
}
