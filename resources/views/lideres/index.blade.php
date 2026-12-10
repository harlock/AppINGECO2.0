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
    <div class="table-responsive bg-white border rounded">
        <table class="table align-middle mb-0">
            <thead><tr><th>Artículo</th><th>Revisor</th><th>Estado</th><th>Seguimiento</th><th></th></tr></thead>
            <tbody>
                @forelse ($assignments as $assignment)
                    <tr>
                        <td>{{ $assignment->titulo }}</td>
                        <td>{{ $assignment->name }} {{ $assignment->ap_paterno }}</td>
                        <td><x-article-status :state="$assignment->estado" /></td>
                        <td class="small">
                            @if ($assignment->assigned_at && $assignment->article_updated_at)
                                Asignado hace {{ \Illuminate\Support\Carbon::parse($assignment->assigned_at)->diffInDays(now()) }} días<br>
                                {{ \Illuminate\Support\Carbon::parse($assignment->article_updated_at)->diffInDays(now()) }} días sin cambios
                            @endif
                        </td>
                        <td>
                            @if (in_array((int) $assignment->estado, [3, 4], true))
                                <form method="POST" action="{{ route('rev.artic.delete', $assignment->id) }}" onsubmit="return confirm('¿Retirar la asignación?')">
                                    @csrf
                                    @method('DELETE')
                                    <button class="btn btn-sm btn-outline-danger">Retirar</button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="p-3">No hay asignaciones en esta mesa.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    {{ $assignments->appends(['pendientes' => $unassigned->currentPage()])->links() }}
</div>
@endsection
