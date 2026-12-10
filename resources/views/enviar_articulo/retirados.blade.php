@extends('layouts.app')

@section('content')
<link rel="stylesheet" href="{{ asset('css/article-forms.css') }}">
<div class="container article-workspace py-4 py-md-5">
    <div class="d-flex justify-content-between flex-wrap gap-2 mb-3">
        <h1 class="h2">Artículos retirados</h1>
        <a class="btn btn-outline-primary" href="{{ $role === \App\Models\UserRole::ADMIN ? route('art.admin') : route('show.art') }}">Volver a los artículos en proceso</a>
    </div>
    <form method="GET" action="{{ route('withdrawals.archive') }}" class="article-panel mesa-assign-form mb-4">
        <input class="form-control" name="texto" value="{{ $search }}" aria-label="Título del artículo" placeholder="Busca por título">
        <button class="btn btn-outline-primary">Buscar</button>
    </form>
    <div class="table-responsive bg-white border rounded mb-3">
        <table class="table align-middle mb-0">
            <thead><tr><th>Artículo</th><th>Área</th><th>Fecha de retiro</th><th>Motivo</th></tr></thead>
            <tbody>
                @forelse ($articles as $article)
                    <tr>
                        <td><strong>{{ $article->titulo }}</strong><div class="small text-muted">Expediente {{ $article->id_articulo }}</div><x-article-status :state="$article->estado" class="mt-1" /></td>
                        <td>{{ $article->mesas?->descripcion ?? 'Sin área' }}</td>
                        <td>{{ $article->retired_at ? \Illuminate\Support\Carbon::parse($article->retired_at)->format('d/m/Y') : 'Sin fecha registrada' }}</td>
                        <td>{{ $article->retired_reason ?? 'Sin motivo registrado' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="p-3">No hay artículos retirados para mostrar.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    {{ $articles->links() }}
</div>
@endsection
