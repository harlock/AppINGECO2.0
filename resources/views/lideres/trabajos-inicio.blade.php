<section class="bg-white border rounded p-3 p-md-4">
    <h2 class="h5">Trabajos de la mesa</h2>
    <form action="{{ route('home') }}" class="row g-2 mb-3">
        <label class="col-md">Título del trabajo
            <input class="form-control" name="titulo" type="search" value="{{ request()->string('titulo') }}">
        </label>
        <div class="col-md-auto align-self-end"><button class="btn btn-primary">Buscar</button></div>
    </form>
    <p>Total de artículos <strong>{{ $articles->total() }}</strong></p>
    @forelse ($articles as $article)
        <article class="border-top py-3 text-break">
            <div class="d-flex flex-wrap align-items-start justify-content-between gap-2">
                <h3 class="h6 mb-0">{{ $article->titulo }}</h3>
                <x-article-status :state="$article->estado" />
            </div>
            <p class="small text-muted mb-1">Expediente {{ $article->id_articulo }} · {{ $article->created_at?->format('d/m/Y') }}</p>
            <p class="mb-1">Árbitro <strong>{{ $article->reviewAssignments->map(fn ($assignment) => $assignment->userRevis?->name)->filter()->join(', ') ?: 'Sin asignar' }}</strong></p>
            @include('administrador.pendiente-trabajo', ['expediente' => $article])
        </article>
    @empty
        <p class="text-muted">No hay trabajos para mostrar.</p>
    @endforelse
    {{ $articles->links() }}
</section>
