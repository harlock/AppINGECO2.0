@extends('layouts.app')

@section('content')
<link rel="stylesheet" href="{{ asset('css/article-forms.css') }}">
<div class="container article-workspace py-4 py-md-5">
    <div class="d-flex justify-content-between flex-wrap gap-2 mb-3">
        <div>
            <h1 class="h2 mb-2">Actualizar archivos</h1>
            <p class="text-muted mb-0">Puedes actualizar los documentos hasta la primera asignación a un evaluador.</p>
        </div>
        <a class="btn btn-outline-primary align-self-start" href="{{ route('show.art') }}">Mis expedientes</a>
    </div>
    @include('components.operation-feedback')

    @forelse ($articles as $article)
        @php($id = $article->id_articulo)
        <article class="article-panel mb-3">
            <div>
                <h2 class="h5 mb-1">{{ $article->titulo }}</h2>
                <p class="text-muted">Expediente {{ $id }} · {{ $article->mesas?->descripcion ?? 'Sin área' }}</p>
                <h3 class="h6">Archivos vigentes</h3>
                <div class="d-flex flex-wrap gap-2 mb-3">
                    @if ($article->archivo)
                        <a class="btn btn-sm btn-outline-primary" href="{{ route('art.download', $id) }}">Artículo</a>
                    @endif
                    @if ($article->archivo_plagio)
                        <a class="btn btn-sm btn-outline-primary" href="{{ route('art.downloadPlagio', $id) }}">Reporte de similitud 1</a>
                    @endif
                    @foreach ($article->supplementalSimilarityIds() as $report)
                        <a class="btn btn-sm btn-outline-primary" href="{{ route('art.downloadExtraSimilarity', [$id, $report]) }}">Reporte de similitud {{ $loop->iteration + 1 }}</a>
                    @endforeach
                    @if ($article->declaratoria_ia)
                        <a class="btn btn-sm btn-outline-primary" href="{{ route('art.downloadAiDeclaration', $id) }}">Declaratoria de IA</a>
                    @else
                        <span class="badge bg-warning text-dark align-self-center">Falta la declaratoria de IA</span>
                    @endif
                </div>

                <form class="border-top pt-3" method="POST" enctype="multipart/form-data" action="{{ route('enviar_articulo.updateFiles', $id) }}">
                    @csrf
                    @method('PUT')
                    <h3 class="h6 article-section-title">Seleccionar archivos nuevos</h3>
                    <div class="row g-3">
                        <div class="col-md-4"><label class="article-upload"><strong>Reemplazar artículo</strong>
                            <input class="form-control" name="articulo" type="file" accept=".doc,.docx" data-inline-file-preview="update-article-{{ $id }}">
                            <span class="form-text">Word, hasta 10 MB.</span>
                        </label></div>
                        <div class="col-md-4"><label class="article-upload"><strong>Cargar reportes de similitud</strong>
                            <input class="form-control" name="antiplagio[]" type="file" accept=".pdf" multiple data-inline-file-preview="update-similarity-{{ $id }}">
                            <span class="form-text">Hasta 10 PDF de 5 MB cada uno. La selección reemplaza los reportes vigentes.</span>
                        </label></div>
                        <div class="col-md-4"><label class="article-upload"><strong>Cargar declaratoria de IA</strong>
                            <input class="form-control" name="declaratoria_ia" type="file" accept=".pdf"
                                data-inline-file-preview="update-ai-{{ $id }}" @required(!$article->declaratoria_ia)>
                            <span class="form-text">PDF de hasta 5 MB. {{ $article->declaratoria_ia ? 'Ya tienes una declaratoria cargada.' : 'Debes adjuntarla para guardar.' }}</span>
                        </label></div>
                    </div>
                    <div class="article-file-preview" id="update-article-{{ $id }}" aria-live="polite"></div>
                    <div class="article-file-preview" id="update-similarity-{{ $id }}" aria-live="polite"></div>
                    <div class="article-file-preview" id="update-ai-{{ $id }}" aria-live="polite"></div>
                    <div class="article-actions d-sm-flex justify-content-sm-end">
                        <button class="btn btn-primary">Revisar y guardar archivos</button>
                    </div>
                </form>
            </div>
        </article>
    @empty
        <p class="border rounded bg-white p-4">No tienes expedientes con archivos editables.</p>
    @endforelse
    {{ $articles->links() }}
</div>
@endsection
