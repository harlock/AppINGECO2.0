@extends('layouts.app')

@section('content')
<link rel="stylesheet" href="{{ asset('css/article-forms.css') }}">
<link rel="stylesheet" href="{{ asset('css/received-works.css') }}">
<div class="container article-workspace py-4 py-md-5">
    <div class="d-flex flex-wrap justify-content-between gap-2">
        <h1 class="h2">Bandeja de revisión</h1>
        @if ($articles->isNotEmpty())
            <a class="btn btn-sm document-link document-link--article" href="{{ url('download_zip') }}"><span class="document-link-icon" aria-hidden="true">↓</span> Descargar artículos asignados (ZIP)</a>
        @endif
    </div>
    @include('components.operation-feedback')
    <form class="article-panel row g-2 mx-0 my-3" action="{{ route('list.art') }}">
        <div class="col-sm"><input name="texto" value="{{ $texto }}" class="form-control" placeholder="Busca por título" aria-label="Título"></div>
        <div class="col-sm-auto">
            <select name="estado" class="form-select" aria-label="Tareas de revisión">
                <option value="pendientes" @selected($state === 'pendientes')>Por atender</option>
                <option value="todos" @selected($state === 'todos')>Todos los asignados</option>
            </select>
        </div>
        <div class="col-sm-auto"><button class="btn btn-outline-primary">Aplicar filtros</button></div>
    </form>
    @forelse ($articles as $article)
        @php
            $status = (int) $article->estado;
            $rights = $article->ultimaCarta;
            $assignment = $article->reviewAssignments->first();
        @endphp
        <article class="article-panel mb-3">
            <div>
                <div class="d-flex justify-content-between flex-wrap gap-2 mb-2">
                    <div>
                        <h2 class="h5 mb-1">{{ $article->titulo }}</h2>
                        <p class="text-muted mb-0">Expediente {{ $article->id_articulo }} · {{ $article->mesas?->descripcion }}</p>
                    </div>
                    <x-article-status :state="$status" class="align-self-start" />
                </div>
                @if ($assignment?->created_at && $article->updated_at)
                    <p class="text-muted small mb-2">Asignado hace {{ $assignment->created_at->diffInDays(now()) }} días · {{ $article->daysWithoutChanges() }} días sin cambios</p>
                @endif
                <div class="d-flex flex-wrap gap-2">
                    <a class="btn btn-sm document-link document-link--article" href="{{ route('art.download', $article) }}"><span class="document-link-icon" aria-hidden="true">▤</span> Descargar artículo</a>
                    <a class="btn btn-sm document-link document-link--similarity" href="{{ route('art.downloadPlagio', $article) }}"><span class="document-link-icon" aria-hidden="true">≋</span> Reporte de similitud</a>
                    @if ($article->latest_revision)
                        <a class="btn btn-sm document-link document-link--article" href="{{ route('art.downloadRevision', $article) }}"><span class="document-link-icon" aria-hidden="true">↻</span> Descargar versión corregida</a>
                    @endif
                    @if ($status === 1 && $article->carta_aceptacion)
                        <a class="btn btn-sm document-link document-link--acceptance" href="{{ route('art.downloadCarta', $article) }}"><span class="document-link-icon" aria-hidden="true">★</span> Carta de aceptación</a>
                    @endif
                    @if ($status === 2 && $article->carta_rechazo)
                        <a class="btn btn-sm document-link document-link--rejection" href="{{ route('art.downloadRejectionLetter', $article) }}"><span class="document-link-icon" aria-hidden="true">×</span> Carta de rechazo</a>
                    @endif
                    @if ($article->archivo_evaluacion)
                        <a class="btn btn-sm document-link document-link--evaluation" href="{{ route('art.downloadEvaluacion', $article) }}"><span class="document-link-icon" aria-hidden="true">✓</span> Descargar evaluación (PDF)</a>
                    @endif
                    @if ($article->declaratoria_ia)
                        <a class="btn btn-sm document-link document-link--ai" href="{{ route('art.downloadAiDeclaration', $article) }}"><span class="document-link-icon" aria-hidden="true">✦</span> Declaratoria de IA</a>
                    @endif
                    @foreach ($article->supplementalSimilarityIds() as $report)
                        <a class="btn btn-sm document-link document-link--similarity" href="{{ route('art.downloadExtraSimilarity', [$article, $report]) }}"><span class="document-link-icon" aria-hidden="true">≋</span> Reporte de similitud {{ $loop->iteration + 1 }}</a>
                    @endforeach
                    @if ($rights?->archivo_derecho)
                        <a class="btn btn-sm document-link document-link--rights" href="{{ route('art.downloadArchivoDerecho', $article) }}"><span class="document-link-icon" aria-hidden="true">✉</span> Carta de derechos</a>
                    @endif
                </div>
                @if ($status === 1 && (int) $rights?->estado !== 1)
                    <div class="alert alert-warning mt-3 mb-0">
                        <strong>Revisión pendiente de la carta de cesión de derechos.</strong>
                        @if (!$rights)
                            El autor aún debe cargar la carta.
                        @elseif ((int) $rights->estado === 2)
                            El autor debe enviar la carta corregida.
                        @else
                            La carta ya está disponible. Verifica la firma y los datos de los autores antes de aprobarla.
                        @endif
                    </div>
                @endif
                @if ($status === 5)
                    <p class="alert alert-info mt-3 mb-0">En espera de la versión corregida. Recibirás un aviso por correo cuando el autor la envíe.</p>
                @endif
                @if (in_array($status, [3, 4], true))
                    <details class="mt-3">
                        <summary>Emitir dictamen</summary>
                        <form method="POST" enctype="multipart/form-data" action="{{ route('evaluar_art.update', $article) }}" data-evaluation-preview data-article-title="{{ $article->titulo }}" class="row g-3 mt-1">
                            @csrf
                            @method('PUT')
                            <p class="col-12 text-muted mb-0">Antes de enviar al autor, revisa el dictamen y los archivos adjuntos.</p>
                            <label class="col-md-6">Dictamen
                                <select class="form-select" name="estado" required>
                                    <option value="">Selecciona un resultado</option>
                                    <option value="1">Aceptar</option>
                                    <option value="5">Solicitar cambios</option>
                                    <option value="2">Rechazar</option>
                                </select>
                            </label>
                            <label class="col-md-6">Evaluación en PDF
                                <input class="form-control" type="file" name="archivo_evaluacion" accept=".pdf" data-inline-file-preview="dictamen-{{ $article->id_articulo }}" required>
                            </label>
                            <label class="col-md-6">Carta de aceptación (PDF obligatorio)
                                <input class="form-control" type="file" name="carta_aceptacion" accept=".pdf" data-letter-for="1">
                            </label>
                            <label class="col-md-6">Carta de rechazo (PDF obligatorio)
                                <input class="form-control" type="file" name="carta_rechazo" accept=".pdf" data-letter-for="2">
                            </label>
                            <p class="col-12 mb-0 alert alert-info" data-decision-notice="1" hidden>Después de aceptar, queda pendiente recibir y revisar la carta de derechos.</p>
                            <p class="col-12 mb-0 alert alert-info" data-decision-notice="5" hidden>El autor enviará una versión corregida para otra revisión. Consulta tu correo y la bandeja de revisión para ver cuándo regresa.</p>
                            <div class="col-12" id="dictamen-{{ $article->id_articulo }}" aria-live="polite"></div>
                            <div><button class="btn btn-primary">Revisar resultados</button></div>
                        </form>
                    </details>
                @elseif ($status === 1 && $rights && (int) $rights->estado === 3)
                    <details class="mt-3">
                        <summary>Revisar carta de derechos</summary>
                        <form method="POST" action="{{ route('art.updateArchivoDerecho', $article) }}" class="row g-2 mt-1">
                            @csrf
                            @method('PUT')
                            <label class="col-sm-4">Resultado
                                <select name="estado" class="form-select" required>
                                    <option value="">Selecciona</option>
                                    <option value="1">Aprobar</option>
                                    <option value="2">Solicitar corrección</option>
                                </select>
                            </label>
                            <label class="col-sm-8">Observación (obligatoria si solicitas corrección)
                                <input name="mensaje" maxlength="255" class="form-control">
                            </label>
                            <div><button class="btn btn-primary">Guardar revisión</button></div>
                        </form>
                    </details>
                @endif
            </div>
        </article>
    @empty
        <p class="border rounded bg-white p-4">No hay artículos que coincidan con estos filtros.</p>
    @endforelse
    {{ $articles->links() }}
</div>
@endsection
