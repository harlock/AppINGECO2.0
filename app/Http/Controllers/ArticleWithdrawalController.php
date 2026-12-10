<?php

namespace App\Http\Controllers;

use App\Models\Articulo;
use App\Models\UserRole;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ArticleWithdrawalController extends Controller
{
    public function archive(Request $request)
    {
        $user = $request->user();
        $role = $user->activeRole();
        abort_unless(in_array($role, [UserRole::AUTHOR, UserRole::ADMIN], true), 403);

        $search = trim((string) $request->query('texto'));
        $authorization = DB::table('article_withdrawals')->where('decision', 'authorized');
        $articles = Articulo::where('articulos.estado', Articulo::WITHDRAWN)
            ->when($role === UserRole::AUTHOR, fn ($query) => $query->where('articulos.id_user', $user->id))
            ->when($search !== '', fn ($query) => $query->where('articulos.titulo', 'like', "%{$search}%"))
            ->leftJoinSub($authorization, 'withdrawal', 'withdrawal.article_id', '=', 'articulos.id_articulo')
            ->with('mesas')
            ->select('articulos.*', 'withdrawal.updated_at as retired_at', 'withdrawal.decision_reason as retired_reason')
            ->orderByDesc('articulos.updated_at')->orderByDesc('articulos.id_articulo')->paginate(20)->withQueryString();

        return view('enviar_articulo.retirados', compact('articles', 'search', 'role'));
    }

    public function index()
    {
        $requests = DB::table('article_withdrawals')
            ->join('articulos', 'articulos.id_articulo', '=', 'article_withdrawals.article_id')
            ->select('article_withdrawals.*', 'articulos.titulo')
            ->orderByRaw('CASE WHEN decision IS NULL THEN 0 ELSE 1 END')
            ->orderByDesc('article_withdrawals.id')->paginate(20);

        return view('administrador.retiros', compact('requests'));
    }

    public function store(Request $request, int $article)
    {
        $data = $request->validate(['reason' => 'required|string|max:500']);
        DB::transaction(function () use ($request, $article, $data) {
            $record = Articulo::where('id_user', $request->user()->id)->lockForUpdate()->findOrFail($article);
            if ((int) $record->estado === Articulo::WITHDRAWN
                || DB::table('article_withdrawals')->where('article_id', $article)->whereNull('decision')->exists()) {
                throw ValidationException::withMessages(['reason' => 'El expediente ya fue retirado o tiene una solicitud pendiente.']);
            }

            DB::table('article_withdrawals')->insert([
                'article_id' => $article,
                'author_id' => $request->user()->id,
                'reason' => $data['reason'],
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        return back()->with('success', 'Solicitud enviada a administración.');
    }

    public function update(Request $request, int $withdrawal)
    {
        $data = $request->validate([
            'decision' => 'required|in:authorized,rejected',
            'decision_reason' => 'required|string|max:500',
        ]);

        DB::transaction(function () use ($request, $withdrawal, $data) {
            $application = DB::table('article_withdrawals')->find($withdrawal);
            abort_if(!$application, 404);
            $article = Articulo::lockForUpdate()->findOrFail($application->article_id);
            $application = DB::table('article_withdrawals')->lockForUpdate()->find($withdrawal);
            abort_if($application->decision !== null, 409, 'La solicitud ya fue resuelta.');

            if ($data['decision'] === 'authorized') {
                if ($article->pago()->exists()) {
                    throw ValidationException::withMessages([
                        'decision' => 'El expediente tiene un comprobante. Concilia el trámite de pago antes de autorizar el retiro.',
                    ]);
                }
                $article->update(['estado' => Articulo::WITHDRAWN]);
            }

            DB::table('article_withdrawals')->where('id', $withdrawal)->update($data + [
                'admin_id' => $request->user()->id,
                'updated_at' => now(),
            ]);
        });

        return back()->with('success', 'Solicitud resuelta.');
    }
}
