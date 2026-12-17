@extends('layouts.app')

@section('content')
<link rel="stylesheet" href="{{ asset('css/received-works.css') }}">
@php
    use App\Models\Articulo;
    use App\Models\ComprobantePago;
    use App\Models\UserRole;
@endphp
<div class="container py-4">
    @include('components.operation-feedback')
    <header class="bg-white border rounded p-4 mb-4">
        <p class="text-muted mb-1">{{ UserRole::LABELS[$role] ?? 'Cuenta' }}@if ($mesa) · {{ $mesa->descripcion }} @endif</p>
        <h1 class="h3 mb-3">Panel de INGECO</h1>
        @if (!in_array($role, [UserRole::ADMIN, UserRole::REVIEWER, UserRole::AUTHOR, UserRole::LEADER], true))
        <div class="d-flex flex-wrap gap-2">
            @switch($role)
                @case(UserRole::ACCOUNTANT)
                    <a class="btn btn-primary" href="{{ route('contadores.index') }}">Revisar pagos pendientes ({{ $pendingPayments }})</a>
                    <a class="btn btn-outline-primary" href="{{ route('contadores.index', 'todos') }}">Consultar pagos</a>
                    @break
            @endswitch
        </div>
        @endif
        @if ($role === UserRole::AUTHOR || $role === UserRole::ADMIN)
            <p class="mb-0 mt-3">
                @if ($periodoActivo)
                    Recepción abierta hasta {{ \Illuminate\Support\Carbon::parse($periodoActivo->fecha_fin)->format('d/m/Y') }}.
                @else
                    Recepción de artículos cerrada.
                @endif
            </p>
        @elseif (in_array($role, [UserRole::LEADER, UserRole::REVIEWER], true) && !$mesa)
            <p class="mb-0 mt-3">Este perfil todavía no tiene una mesa asignada.</p>
        @endif
    </header>

    @if ($reopenings->isNotEmpty() || collect($notices)->contains(fn ($notice) => $notice[1] > 0))
        <section class="bg-white border rounded p-3 mb-4">
            <h2 class="h5">Avisos del proceso</h2>
            <ul class="mb-0">
                @foreach ($notices as [$label, $amount, $url])
                    @if ($amount)
                        <li><a href="{{ $url }}">{{ $label }} ({{ $amount }})</a></li>
                    @endif
                @endforeach
                @foreach ($reopenings as $notice)
                    <li>
                        <strong>{{ $notice->titulo }}</strong> · {{ $notice->reason }}
                        <a href="{{ $notice->action === 'files' ? route('actualizar_archivos') : route('show.art') }}">Corregir archivos</a>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    @if ($assignedReviews->isNotEmpty())
        <section class="bg-white border rounded p-3 mb-4">
            <h2 class="h5">Mis evaluaciones pendientes</h2>
            <ul class="mb-3">
                @foreach ($assignedReviews as $assignedReview)
                    <li>{{ $assignedReview->titulo }}</li>
                @endforeach
            </ul>
            @if ($role === UserRole::REVIEWER)
                <a class="btn btn-primary" href="{{ route('list.art') }}">Abrir bandeja de revisión</a>
            @else
                <form method="POST" action="{{ route('roles.active') }}">
                    @csrf
                    <input type="hidden" name="role" value="{{ UserRole::REVIEWER }}">
                    <button class="btn btn-primary" name="open_reviews" value="1">Cambiar a Árbitro y abrir bandeja</button>
                </form>
            @endif
        </section>
    @endif

    @if ($role === UserRole::ADMIN)
        <form method="GET" action="{{ route('home') }}" class="row g-2 mb-4">
            <div class="col-12">
                <label class="form-label" for="titulo">Buscar por título del trabajo</label>
                <input class="form-control" type="search" id="titulo" name="titulo" value="{{ request()->string('titulo') }}">
            </div>
            <div class="col-md">
                <label class="form-label" for="periodo">Periodo</label>
                <select class="form-select" id="periodo" name="periodo">
                    <option value="">Todos los periodos</option>
                    <option value="sin-periodo" @selected(request('periodo') === 'sin-periodo')>Sin periodo identificado</option>
                    @foreach ($periodos as $period)
                        <option value="{{ $period->id_periodo }}" @selected((string) request('periodo') === (string) $period->id_periodo)>
                            {{ $period->fecha_inicio }} al {{ $period->fecha_fin }}{{ $period->trashed() ? ' (archivado)' : '' }}
                        </option>
                    @endforeach
                </select>
            </div>
            <div class="col-md">
                <label class="form-label" for="mesa">Mesa</label>
                <select class="form-select" id="mesa" name="mesa">
                    <option value="">Todas las mesas</option>
                    @foreach ($mesas as $option)
                        <option value="{{ $option->id_mesa }}" @selected((string) request('mesa') === (string) $option->id_mesa)>{{ $option->descripcion }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-auto align-self-end"><button class="btn btn-outline-primary">Aplicar filtros</button></div>
        </form>
    @endif

    @if ($role !== UserRole::ACCOUNTANT)
        <div class="row row-cols-2 row-cols-lg-6 g-2 mb-4">
            @foreach (Articulo::STATUSES as $state => $label)
                @continue($state === Articulo::WITHDRAWN)
                <div class="col">
                    <div class="h-100 bg-white border rounded p-3">
                        <div class="mb-2"><x-article-status :state="$state" /></div>
                        <p class="h4 mb-0">{{ $counts[$state] ?? 0 }}</p>
                    </div>
                </div>
            @endforeach
        </div>
    @endif

    @if ($role === UserRole::LEADER)
        @include('lideres.trabajos-inicio')
    @else
    <section aria-labelledby="dashboard-articles-title">
        <div class="d-flex flex-wrap align-items-baseline justify-content-between gap-2 mb-2">
            <h2 class="h5 mb-0" id="dashboard-articles-title">{{ $role === UserRole::ADMIN ? 'Trabajos recibidos' : 'Expedientes recientes' }}</h2>
            @if ($role === UserRole::ADMIN)
                <div class="d-flex flex-wrap align-items-center gap-2">
                    <p class="bg-light border rounded px-2 py-1 mb-0">Total de trabajos recibidos <strong>{{ $articles->total() }}</strong></p>
                    <a class="btn btn-outline-primary btn-sm" href="{{ route('received-works.excel', request()->only(['mesa', 'periodo', 'titulo'])) }}">Exportar a Excel</a>
                </div>
            @endif
        </div>
        <div class="table-responsive bg-white border rounded">
            <table class="table align-middle mb-0 @if ($role === UserRole::ADMIN) received-works-table @endif">
                <thead class="table-light">
                    <tr>
                        @if ($role === UserRole::ADMIN)
                            <th scope="col" class="text-nowrap">Expediente</th>
                        @endif
                        <th scope="col">Artículo</th>
                        <th scope="col">Mesa</th>
                        @if ($role === UserRole::ADMIN)
                            <th scope="col" class="text-nowrap">Fecha de recepción</th>
                        @endif
                        <th scope="col">{{ $role === UserRole::ADMIN ? 'Proceso y pendiente' : 'Estado' }}</th>
                        <th scope="col">Pago</th>
                        @if ($role === UserRole::ADMIN)
                            <th scope="col">Acción</th>
                        @endif
                    </tr>
                </thead>
                <tbody>
                    @forelse ($articles as $article)
                        <tr>
                            @if ($role === UserRole::ADMIN)
                                <td class="text-muted" data-label="Expediente">{{ $article->id_articulo }}</td>
                            @endif
                            <th scope="row" class="received-title">{{ $article->titulo }}</th>
                            <td data-label="Mesa">{{ $article->mesas?->descripcion ?? 'Sin mesa' }}</td>
                            @if ($role === UserRole::ADMIN)
                                <td class="text-nowrap" data-label="Fecha de recepción">{{ $article->created_at?->format('d/m/Y') ?? 'Sin fecha' }}</td>
                            @endif
                            <td data-label="{{ $role === UserRole::ADMIN ? 'Proceso y pendiente' : 'Estado' }}">
                                <x-article-status :state="$article->estado" />
                                @if ($role === UserRole::ADMIN)
                                    @include('administrador.pendiente-trabajo', ['expediente' => $article])
                                @endif
                            </td>
                            <td data-label="Pago">{{ $article->pago ? (ComprobantePago::LABELS[$article->pago->estadoActual()] ?? 'Estado sin clasificar') : 'Sin comprobante' }}</td>
                            @if ($role === UserRole::ADMIN)
                                <td data-label="Acción"><a class="btn btn-sm btn-outline-primary" href="{{ route('article.reopen.edit', $article) }}">Reabrir expediente</a></td>
                            @endif
                        </tr>
                    @empty
                        <tr><td colspan="{{ $role === UserRole::ADMIN ? 7 : 4 }}" class="text-muted p-3">No hay expedientes para mostrar.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($role === UserRole::ADMIN)
            @if ($articles->count())
                <p class="text-muted small mt-2 mb-0">Mostrando {{ $articles->firstItem() }}–{{ $articles->lastItem() }} de {{ $articles->total() }}</p>
            @endif
            <div class="mt-3">{{ $articles->links() }}</div>
        @endif
    </section>
    @endif
</div>
@endsection
