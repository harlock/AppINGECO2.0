@extends('layouts.app')

@section('content')
<link rel="stylesheet" href="{{ asset('css/article-forms.css') }}">
<div class="container article-workspace mesa-workspace py-4 py-md-5">
    <div class="d-flex justify-content-between flex-wrap gap-2 mb-3">
        <h1 class="h2">Asignación de revisores</h1>
        <a class="btn btn-outline-primary" href="{{ route('vista.artic.rev') }}">Seguimiento de mesa</a>
    </div>
    @include('components.operation-feedback')
    <h2 class="h5">Artículos por asignar</h2>
    @forelse ($unassigned as $article)
        @php($eligible = $reviewers->reject(fn ($reviewer) => (int) $reviewer->id === (int) $article->id_user))
        <article class="article-panel mb-2">
            <div class="mesa-article-assignment">
                <div>
                    <h3 class="h6">{{ $article->titulo }}</h3>
                    <p class="text-muted mb-0">Expediente {{ $article->id_articulo }} · {{ $article->created_at?->format('d/m/Y') }}</p>
                </div>
                @if ($eligible->isNotEmpty())
                    <form method="POST" action="{{ route('lideres.store') }}" class="mesa-assign-form">
                        @csrf
                        <input type="hidden" name="id_articulo" value="{{ $article->id_articulo }}">
                        <label for="reviewer-{{ $article->id_articulo }}">Árbitro
                        <select id="reviewer-{{ $article->id_articulo }}" name="id" class="form-select" required>
                            <option value="">Selecciona revisor</option>
                            @foreach ($eligible as $reviewer)
                                <option value="{{ $reviewer->id }}">{{ $reviewer->name }} {{ $reviewer->ap_paterno }}</option>
                            @endforeach
                        </select>
                        </label>
                        <button class="btn btn-primary">Asignar árbitro</button>
                    </form>
                @else
                    <p class="text-muted mb-0">No hay revisores elegibles en la mesa.</p>
                @endif
            </div>
        </article>
    @empty
        <p class="border rounded bg-white p-3">No hay artículos pendientes de asignar.</p>
    @endforelse
    {{ $unassigned->appends(['asignaciones' => $assignments->currentPage()])->links() }}

    <h2 class="h5 mt-4">Asignaciones vigentes</h2>
    @forelse ($assignments as $assignment)
        <article class="article-panel mb-3 text-break">
            <h3 class="h6">{{ $assignment->titulo }}</h3>
            <p class="mb-1">Árbitro <strong>{{ $assignment->name }} {{ $assignment->ap_paterno }}</strong></p>
            <x-article-status :state="$assignment->estado" />
            @if ($assignment->assigned_at && $assignment->article_updated_at)
                <p class="small mt-2">Asignado hace {{ \Illuminate\Support\Carbon::parse($assignment->assigned_at)->diffInDays(now()) }} días ·
                    {{ \Illuminate\Support\Carbon::parse($assignment->article_updated_at)->diffInDays(now()) }} días sin cambios</p>
            @endif
            @if (in_array((int) $assignment->estado, [3, 4], true))
                @php($alternatives = $reviewers->reject(fn ($reviewer) => in_array((int) $reviewer->id, [(int) $assignment->reviewer_id, (int) $assignment->author_id], true)))
                <details class="mt-2">
                    <summary>Reasignar evaluación</summary>
                    @if ($alternatives->isNotEmpty())
                        <form method="POST" action="{{ route('lideres.reassign', $assignment->id) }}" class="mt-2">
                            @csrf
                            @method('PUT')
                            <input type="hidden" name="previous_reviewer" value="{{ $assignment->reviewer_id }}">
                            <label class="w-100">Nuevo Árbitro
                                <select name="reviewer" class="form-select" required>
                                    <option value="">Selecciona un Árbitro</option>
                                    @foreach ($alternatives as $reviewer)
                                        <option value="{{ $reviewer->id }}">{{ $reviewer->name }} {{ $reviewer->ap_paterno }}</option>
                                    @endforeach
                                </select>
                            </label>
                            <label class="w-100 my-2">Motivo
                                <textarea name="reason" class="form-control" maxlength="500" required></textarea>
                            </label>
                            <button class="btn btn-primary">Guardar reasignación</button>
                        </form>
                    @else
                        <p class="small mt-2">No hay otro Árbitro disponible en esta mesa.</p>
                    @endif
                </details>
                <form method="POST" action="{{ route('rev.artic.delete', $assignment->id) }}" class="mt-2" onsubmit="return confirm('¿Retirar la asignación?')">
                    @csrf
                    @method('DELETE')
                    <button class="btn btn-sm btn-outline-danger">Retirar asignación</button>
                </form>
            @endif
            @if ($history->has($assignment->id_articulo))
                <details class="mt-2">
                    <summary>Historial de reasignaciones</summary>
                    <ul class="small mt-2">
                        @foreach ($history[$assignment->id_articulo] as $entry)
                            <li>{{ $entry->created_at }} · {{ $entry->previous_name ?? $entry->previous_reviewer_id }} → {{ $entry->next_name ?? $entry->new_reviewer_id }}
                                · Registró {{ $entry->leader_name ?? $entry->leader_id }} · {{ $entry->reason }}</li>
                        @endforeach
                    </ul>
                </details>
            @endif
        </article>
    @empty
        <p class="article-panel">No hay asignaciones en esta mesa.</p>
    @endforelse
    {{ $assignments->appends(['pendientes' => $unassigned->currentPage()])->links() }}
</div>
@endsection
