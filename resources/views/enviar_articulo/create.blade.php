@extends('layouts.app')

@section('content')
<link rel="stylesheet" href="{{ asset('css/article-forms.css') }}">
<div class="container article-workspace article-registration py-4 py-md-5">
    <div class="d-flex justify-content-between flex-wrap gap-2 mb-3">
        <div>
            <h1 class="h2 mb-2">Registrar artículo</h1>
            <p class="text-muted mb-0">Recepción abierta hasta {{ \Illuminate\Support\Carbon::parse($periodoActivo->fecha_fin)->format('d/m/Y') }}.</p>
        </div>
        <a class="btn btn-outline-primary align-self-start" href="{{ route('show.art') }}">Mis expedientes</a>
    </div>
    @include('components.operation-feedback')
    <form method="POST" action="{{ route('enviar_articulo.store') }}" enctype="multipart/form-data">
        @csrf
        <fieldset class="article-panel mb-3">
            <legend class="h5 float-none w-auto article-section-title">Datos del artículo</legend>
            <div class="row g-3">
                <label class="col-12">Título
                    <input name="titulo" value="{{ old('titulo') }}" class="form-control" required maxlength="255">
                </label>
                <label class="col-md-4">Revista de publicación
                    <select name="revista" class="form-select" required>
                        <option value="">Selecciona</option>
                        @foreach ($options->get('revista', collect()) as $option)
                            <option value="{{ $option->label }}" @selected(old('revista') === $option->label)>{{ $option->label }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="col-md-4">Área
                    <select name="id_mesa" class="form-select" required>
                        <option value="">Selecciona una mesa</option>
                        @foreach ($mesas as $mesa)
                            <option value="{{ $mesa->id_mesa }}" @selected((string) old('id_mesa') === (string) $mesa->id_mesa)>{{ $mesa->descripcion }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="col-md-4">Modalidad
                    <select name="modalidad" class="form-select" required>
                        <option value="">Selecciona</option>
                        @foreach ($options->get('modalidad', collect()) as $option)
                            <option value="{{ $option->label }}" @selected(old('modalidad') === $option->label)>{{ $option->label }}</option>
                        @endforeach
                    </select>
                </label>
            </div>
        </fieldset>

        <fieldset class="article-panel mb-3">
            <legend class="h5 float-none w-auto article-section-title">Documentos del artículo</legend>
            <div class="row g-3">
                <div class="col-md-6">
                    <label class="article-upload">
                        <strong>Artículo</strong>
                        <input name="archivo" type="file" class="form-control" accept=".docx" required>
                        <span class="form-text">Word (.docx), hasta 10 MB.</span>
                    </label>
                </div>
                <div class="col-md-6">
                    <label class="article-upload">
                        <strong>Reportes de similitud</strong>
                        <input name="archivo_plagio[]" type="file" class="form-control" accept=".pdf" multiple required>
                        <span class="form-text">Hasta 10 PDF de 5 MB cada uno.</span>
                    </label>
                </div>
                <div class="col-12">
                    <label class="article-upload">
                        <strong>Declaratoria de IA</strong> <span class="article-help">Obligatoria</span>
                        <input name="declaratoria_ia" type="file" class="form-control" accept=".pdf" required>
                        <span class="form-text">PDF de hasta 5 MB.</span>
                    </label>
                </div>
            </div>
        </fieldset>

        <fieldset class="article-panel mb-3">
            <legend class="h5 float-none w-auto article-section-title">Autor de correspondencia</legend>
            <div class="row g-3">
                <label class="col-md-4">Nombre
                    <input name="nom_autor" value="{{ old('nom_autor', auth()->user()->name) }}" class="form-control" maxlength="255" required>
                </label>
                <label class="col-md-4">Apellido paterno
                    <input name="ap_autor" value="{{ old('ap_autor', auth()->user()->ap_paterno) }}" class="form-control" maxlength="255" required>
                </label>
                <label class="col-md-4">Apellido materno
                    <input name="am_autor" value="{{ old('am_autor', auth()->user()->ap_materno) }}" class="form-control" maxlength="255" required>
                </label>
                <label class="col-md-8">Correo
                    <input name="correo" type="email" value="{{ old('correo', auth()->user()->email) }}" class="form-control" maxlength="255" required>
                </label>
                <label class="col-md-4">Teléfono (10 dígitos)
                    <input name="tel" type="tel" inputmode="numeric" pattern="[0-9]{10}" value="{{ old('tel', auth()->user()->telefono) }}" class="form-control" required>
                </label>
            </div>
        </fieldset>
        <div class="article-actions d-sm-flex justify-content-sm-end">
            <button class="btn btn-primary">Enviar artículo</button>
        </div>
    </form>
</div>
@endsection
