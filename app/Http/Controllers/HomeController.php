<?php

namespace App\Http\Controllers;

use App\Exports\ReceivedWorksExport;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Support\Facades\DB;
use App\Models\User;
use App\Models\UserRole;
use App\Models\Articulo;
use App\Models\Mesa;
use App\Models\PeriodoArticulo;

class HomeController extends Controller
{
    /**
     * Create a new controller instance.
     *
     * @return void
     */
    public function __construct()
    {
        $this->middleware('auth');
    }

    /**
     * Show the application dashboard.
     *
     * @return \Illuminate\Contracts\Support\Renderable
     */
    public function index(Request $request)
    {
        $user = $request->user();
        $role = $user->activeRole();
        $scope = Articulo::inProcess();
        $mesas = collect();
        $periodos = collect();
        $pendingPayments = null;
        $mesa = null;

        switch ($role) {
            case UserRole::ADMIN:
                $mesas = Mesa::orderBy('descripcion')->get();
                $periodos = PeriodoArticulo::withTrashed()->latest('fecha_inicio')->get();
                $scope = $this->filterReceivedWorks($scope, $request);
                break;
            case UserRole::LEADER:
                $mesa = Mesa::find($user->mesaForRole($role));
                $scope->where('id_mesa', $mesa?->id_mesa)->whereNotNull('id_mesa');
                $title = $request->string('titulo')->trim()->toString();
                if ($title !== '') {
                    $scope->where('titulo', 'like', '%' . $title . '%');
                }
                break;
            case UserRole::REVIEWER:
                $mesa = Mesa::find($user->mesaForRole($role));
                $scope->assignedToReviewer($user);
                break;
            case UserRole::AUTHOR:
                $scope->where('id_user', $user->id);
                break;
            case UserRole::ACCOUNTANT:
                $scope->where('estado', 1)->whereHas('pago');
                $pendingPayments = (clone $scope)->whereHas('pago', fn ($query) =>
                    $query->whereRaw('COALESCE(estado_pago, 2) = 2'))->count();
                break;
            default:
                $scope->whereRaw('1 = 0');
        }

        $counts = (clone $scope)->selectRaw('COALESCE(estado, 0) as estado, COUNT(*) as cantidad')
            ->groupByRaw('COALESCE(estado, 0)')->pluck('cantidad', 'estado');
        $articleList = (clone $scope)->with(['mesas', 'pago', 'ultimaCarta']);
        if ($role === UserRole::LEADER) {
            $articleList->with('reviewAssignments.userRevis');
        }
        $articles = in_array($role, [UserRole::ADMIN, UserRole::LEADER], true)
            ? $articleList->latest('created_at')->orderByDesc('id_articulo')->paginate(15)->withQueryString()
            : $articleList->latest('updated_at')->orderByDesc('id_articulo')->limit(10)->get();

        $assignedReviews = collect();
        if ($user->roles->contains('role', UserRole::REVIEWER)) {
            $assignedReviews = Articulo::assignedToReviewer($user)->pendingReview()
                ->latest('updated_at')->limit(5)->get(['id_articulo', 'titulo']);
        }

        $notices = match ($role) {
            UserRole::ADMIN => [
                ['Solicitudes de retiro pendientes', DB::table('article_withdrawals')->whereNull('decision')->count(), route('withdrawals.index')],
            ],
            UserRole::LEADER => [
                ['Artículos por asignar en tu mesa', $counts[0] ?? 0, route('lideres.index')],
                ['Artículos aceptados con revisión de carta de derechos pendiente', (clone $scope)->where('estado', 1)
                    ->where(fn ($query) => $query->doesntHave('ultimaCarta')
                        ->orWhereHas('ultimaCarta', fn ($letter) => $letter->where(fn ($status) => $status->whereNull('estado')->orWhere('estado', '!=', 1))))
                    ->count(), route('vista.artic.rev', ['texto' => '/1'])],
            ],
            UserRole::REVIEWER => [
                ['Artículos aceptados pendientes de revisión de carta de cesión de derechos', (clone $scope)->where('estado', 1)
                    ->where(fn ($query) => $query->doesntHave('ultimaCarta')
                        ->orWhereHas('ultimaCarta', fn ($letter) => $letter->where(fn ($status) => $status->whereNull('estado')->orWhere('estado', '!=', 1))))
                    ->count(), route('list.art')],
            ],
            UserRole::AUTHOR => [
                ['Artículos aceptados pendientes de carta o con carta devuelta', (clone $scope)->where('estado', 1)
                    ->where(fn ($query) => $query->doesntHave('ultimaCarta')->orWhereHas('ultimaCarta', fn ($rights) => $rights->where('estado', 2)))
                    ->count(), route('show.art')],
                ['Artículos aceptados con carta aprobada pendientes de pago o con pago devuelto', (clone $scope)->where('estado', 1)
                    ->whereHas('ultimaCarta', fn ($rights) => $rights->where('estado', 1))
                    ->where(fn ($query) => $query->doesntHave('pago')->orWhereHas('pago', fn ($payment) => $payment->where('estado_pago', 0)))
                    ->count(), route('show.art')],
            ],
            UserRole::ACCOUNTANT => [
                ['Comprobantes pendientes de revisión', $pendingPayments, route('contadores.index')],
            ],
            default => [],
        };
        $reopenings = $role === UserRole::AUTHOR
            ? DB::table('article_reopenings')->join('articulos', 'articulos.id_articulo', '=', 'article_reopenings.article_id')
                ->where('articulos.id_user', $user->id)
                ->whereIn('article_reopenings.action', ['files', 'rights'])
                ->where(fn ($query) => $query
                    ->where(fn ($files) => $files->where('article_reopenings.action', 'files')->where('articulos.estado', Articulo::FILE_CORRECTION))
                    ->orWhere(fn ($rights) => $rights->where('article_reopenings.action', 'rights')
                        ->whereIn('articulos.id_articulo', Articulo::where('estado', 1)
                            ->whereHas('ultimaCarta', fn ($letter) => $letter->where('estado', 2))->select('id_articulo'))))
                ->latest('article_reopenings.id')->limit(5)
                ->get(['articulos.titulo', 'article_reopenings.action', 'article_reopenings.reason'])
            : collect();

        return view('home', compact('role', 'counts', 'articles', 'mesas', 'periodos', 'mesa', 'pendingPayments', 'assignedReviews', 'notices', 'reopenings'));
    }

    public function exportReceivedWorks(Request $request)
    {
        $articles = $this->filterReceivedWorks(Articulo::inProcess(), $request)
            ->with(['mesas', 'pago'])->latest('created_at')->orderByDesc('id_articulo');

        return Excel::download(new ReceivedWorksExport($articles), 'trabajos-recibidos.xlsx');
    }

    private function filterReceivedWorks(Builder $scope, Request $request): Builder
    {
        $title = $request->input('titulo');
        if (is_string($title) && trim($title) !== '') {
            $scope->where('titulo', 'like', '%' . trim($title) . '%');
        }

        $mesa = $request->integer('mesa');
        $period = $request->input('periodo');
        if ($mesa > 0) {
            $scope->where('id_mesa', $mesa);
        }
        if ($period === 'sin-periodo') {
            $scope->whereNull('id_periodo');
        } elseif (is_scalar($period) && (int) $period > 0) {
            $scope->where('id_periodo', (int) $period);
        }

        return $scope;
    }

    public function actualizaTabla(Request $request)
    {
        $anio = $request->integer('anio') ?: null;
        $texto = trim((string) $request->input('texto'));
        $usuarios = User::whereNull('merged_into');

        if ($anio) {
            $usuarios->whereYear('created_at', $anio);
        }

        $verification = $request->validate(['verificacion' => 'nullable|in:verificado,pendiente'])['verificacion'] ?? null;
        if ($verification === 'verificado') {
            $usuarios->whereNotNull('email_verified_at');
        } elseif ($verification === 'pendiente') {
            $usuarios->whereNull('email_verified_at');
        }

        $filtro_usuarios = $usuarios->with('roles.mesa')
            ->where(function ($query) use ($texto) {
                foreach (preg_split('/\s+/', $texto, -1, PREG_SPLIT_NO_EMPTY) as $term) {
                    $query->where(function ($fields) use ($term) {
                        $fields->where('name', 'like', "%{$term}%")
                            ->orWhere('ap_paterno', 'like', "%{$term}%")
                            ->orWhere('ap_materno', 'like', "%{$term}%")
                            ->orWhere('email', 'like', "%{$term}%");
                    });
                }
            })
            ->latest()->paginate(25)->withQueryString();

        $leadershipMesas = Mesa::orderBy('descripcion')->get();
        return view('usuarios.lista_usuarios', compact(
            'filtro_usuarios', 'texto', 'anio', 'verification', 'leadershipMesas'
        ));
    }
}
