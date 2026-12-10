<?php

namespace App\Http\Controllers;

use App\Models\Articulo;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ArticleReopeningController extends Controller
{
    private const ACTIONS = [
        'evaluation' => 'Devolver a evaluación',
        'files' => 'Habilitar corrección de archivos del autor',
        'rights' => 'Solicitar una nueva carta de derechos',
    ];

    public function edit(Articulo $article)
    {
        $actions = self::ACTIONS;
        $history = DB::table('article_reopenings')->where('article_id', $article->id_articulo)->latest('id')->paginate(15);

        return view('administrador.reabrir', compact('article', 'actions', 'history'));
    }

    public function update(Request $request, Articulo $article)
    {
        $data = $request->validate([
            'action' => 'required|in:evaluation,files,rights',
            'reason' => 'required|string|max:255',
        ]);

        DB::transaction(function () use ($request, $article, $data) {
            $article = Articulo::lockForUpdate()->findOrFail($article->id_articulo);
            if ((int) $article->estado === Articulo::WITHDRAWN || $article->pago()->exists()) {
                throw ValidationException::withMessages(['action' => 'El expediente está retirado o tiene un pago registrado. Revisa el trámite antes de reabrirlo.']);
            }

            $assignments = $article->reviewAssignments()->get();
            $rights = $article->ultimaCarta;
            $previous = [
                'estado' => $article->estado,
                'archivo_evaluacion' => $article->archivo_evaluacion,
                'carta_aceptacion' => $article->carta_aceptacion,
                'carta_rechazo' => $article->carta_rechazo,
                'archivos_bloqueados' => $article->archivos_bloqueados,
                'asignaciones' => $assignments,
                'carta_derechos' => $rights,
            ];
            if ($data['action'] === 'rights') {
                if ((int) $article->estado !== 1 || !$rights) {
                    throw ValidationException::withMessages(['action' => 'Se requiere un artículo aceptado con una carta de derechos registrada.']);
                }
                $rights->update(['estado' => 2, 'mensaje' => $data['reason']]);
                $article->touch();
            } else {
                if ($data['action'] === 'evaluation' && $assignments->isEmpty()) {
                    throw ValidationException::withMessages(['action' => 'Asigna un revisor antes de devolver el artículo a evaluación.']);
                }
                if ($data['action'] === 'files') {
                    $article->reviewAssignments()->delete();
                    $article->archivos_bloqueados = false;
                }
                $article->estado = $data['action'] === 'files' ? Articulo::FILE_CORRECTION : 3;
                $article->archivo_evaluacion = null;
                $article->carta_aceptacion = '';
                $article->carta_rechazo = null;
                $article->save();
                if ($rights) {
                    $rights->update(['estado' => 2, 'mensaje' => 'La carta debe presentarse nuevamente después del nuevo dictamen.']);
                }
            }

            DB::table('article_reopenings')->insert([
                'article_id' => $article->id_articulo,
                'admin_id' => $request->user()->id,
                'action' => $data['action'],
                'reason' => $data['reason'],
                'previous' => json_encode($previous, JSON_THROW_ON_ERROR),
                'created_at' => now(),
            ]);
        });

        return back()->with('success', 'El expediente fue reabierto y se registró el motivo.');
    }
}
