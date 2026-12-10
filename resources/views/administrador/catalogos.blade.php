@extends('layouts.app')

@section('content')
<link rel="stylesheet" href="{{ asset('css/article-forms.css') }}">
<div class="container article-workspace py-4 py-md-5">
    <h1 class="h2 mb-3">Catálogos del registro</h1>
    <nav class="nav nav-pills flex-wrap gap-2 mb-4" aria-label="Catálogos disponibles">
        @foreach ($catalogs as $key => $label)
            <a class="nav-link @if ($key === $type) active @endif"
                href="{{ route('submission.catalog.index', ['tipo' => $key]) }}" @if ($key === $type) aria-current="page" @endif>{{ $label }}</a>
        @endforeach
    </nav>

    @include('components.operation-feedback')
    <section class="article-panel" aria-labelledby="catalog-title">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
            <h2 class="h5 mb-0" id="catalog-title">{{ $catalogs[$type] }}</h2>
            @if ($type === 'area')
                <a class="btn btn-sm btn-outline-primary" href="{{ route('mesas.index') }}">Gestión de mesas</a>
            @endif
        </div>
        <form class="mesa-assign-form mb-4" method="POST" action="{{ route('submission.catalog.store') }}">
            @csrf
            <input type="hidden" name="type" value="{{ $type }}">
            <label for="catalog-label">Nombre
                <input id="catalog-label" class="form-control" name="label" value="{{ old('label') }}" required maxlength="150">
            </label>
            <button class="btn btn-primary">Agregar</button>
        </form>

        @forelse ($options as $item)
            @php
                $active = $type === 'area' ? !$item->trashed() : (bool) $item->active;
                $name = $type === 'area' ? $item->descripcion : $item->label;
            @endphp
            <div class="d-flex flex-wrap justify-content-between align-items-center border-top gap-2 py-3">
                <div>
                    <span class="fw-semibold">{{ $name }}</span>
                    <span class="badge {{ $active ? 'bg-success' : 'bg-secondary' }}">{{ $active ? 'Activa' : 'Inactiva' }}</span>
                </div>
                <form method="POST" action="{{ route('submission.catalog.update', [$type, $type === 'area' ? $item->id_mesa : $item->id]) }}">
                    @csrf
                    @method('PUT')
                    <button class="btn btn-sm btn-outline-secondary" name="active" value="{{ $active ? 0 : 1 }}">{{ $active ? 'Dar de baja' : 'Reactivar' }}</button>
                </form>
            </div>
        @empty
            <p class="text-muted mb-0">No hay opciones registradas en este catálogo.</p>
        @endforelse
        {{ $options->links() }}
    </section>
</div>
@endsection
