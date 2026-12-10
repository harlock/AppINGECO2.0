@extends('layouts.app')

@section('content')
<link rel="stylesheet" href="{{ asset('css/article-forms.css') }}">
<div class="container article-workspace py-4 py-md-5">
    <h1 class="h2 mb-3">Formatos y requisitos</h1>
    @include('components.operation-feedback')

    @if ($manage)
        <section class="article-panel mb-4" aria-labelledby="publish-document-title">
            <h2 class="h5" id="publish-document-title">Publicar documento</h2>
            <form method="POST" enctype="multipart/form-data" action="{{ route('resource-documents.store') }}" class="row g-3">
                @csrf
                <label class="col-md-6">Nombre del documento
                    <input name="title" class="form-control" value="{{ old('title') }}" maxlength="150" required>
                </label>
                <label class="col-md-6">Archivo
                    <input name="document" class="form-control" type="file" accept=".pdf,.docx,.xlsx" required>
                    <span class="form-text">PDF, Word o Excel. Hasta 10 MB.</span>
                </label>
                <fieldset class="col-12">
                    <legend class="h6 mb-2">Perfiles que podrán consultarlo</legend>
                    <div class="d-flex flex-wrap gap-3">
                        @foreach (\App\Models\UserRole::LABELS as $value => $label)
                            <label class="form-check">
                                <input type="checkbox" class="form-check-input" name="roles[]" value="{{ $value }}"
                                    @checked(in_array($value, (array) old('roles', [])))>
                                {{ $label }}
                            </label>
                        @endforeach
                    </div>
                </fieldset>
                <div class="col-12"><button class="btn btn-primary">Publicar documento</button></div>
            </form>
        </section>
    @endif

    <section class="article-panel" aria-labelledby="available-documents-title">
        <h2 class="h5 mb-3" id="available-documents-title">
            {{ $manage ? 'Documentos publicados' : 'Documentos para ' . \App\Models\UserRole::LABELS[$role] }}
        </h2>
        @forelse ($documents as $document)
            <article class="d-flex flex-wrap justify-content-between align-items-center border-top gap-2 py-3">
                <div>
                    <h3 class="h6 mb-1">{{ $document->title }}</h3>
                    @if ($manage)
                        <p class="text-muted small mb-1">{{ $audiences->get($document->id, collect())->map(fn ($entry) => \App\Models\UserRole::LABELS[$entry->role] ?? $entry->role)->join(', ') }}</p>
                        <span class="badge {{ $document->active ? 'bg-success' : 'bg-secondary' }}">{{ $document->active ? 'Disponible' : 'Inactivo' }}</span>
                    @endif
                </div>
                <div class="d-flex flex-wrap gap-2">
                    <a class="btn btn-sm btn-outline-primary" href="{{ route('resource-documents.download', $document->id) }}">Descargar {{ strtoupper($document->extension) }}</a>
                    @if ($manage)
                        <form method="POST" action="{{ route('resource-documents.update', $document->id) }}">
                            @csrf
                            @method('PUT')
                            <button class="btn btn-sm btn-outline-secondary" name="active" value="{{ $document->active ? 0 : 1 }}">
                                {{ $document->active ? 'Ocultar documento' : 'Volver a publicar' }}
                            </button>
                        </form>
                    @endif
                </div>
            </article>
        @empty
            <p class="article-help mb-0">No hay documentos disponibles.</p>
        @endforelse
        {{ $documents->links() }}
    </section>
</div>
@endsection
