@extends('layouts.app')

@section('content')
<link rel="stylesheet" href="{{ asset('css/article-forms.css') }}">
<div class="container article-workspace py-4 py-md-5">
    <h1 class="h2 mb-3">Periodos de recepción</h1>
    @include('components.operation-feedback')

    <section class="article-panel mb-3" aria-labelledby="new-period-title">
        <h2 class="h5 mb-3" id="new-period-title">Agregar periodo</h2>
        <form action="{{ route('periodos.store') }}" method="POST">
            @csrf
            @include('periodos.fields')
            <div class="article-actions d-sm-flex justify-content-sm-end">
                <button class="btn btn-primary">Guardar periodo</button>
            </div>
        </form>
    </section>

    <section class="article-panel" aria-labelledby="periods-title">
        <h2 class="h5 mb-3" id="periods-title">Periodos registrados</h2>
        @php
            $today = now(config('app.operational_timezone'))->toDateString();
        @endphp
        @forelse ($periodos as $periodo)
            @php
                $periodStatus = $periodo->fecha_inicio > $today ? 'Programado' : ($periodo->fecha_fin < $today ? 'Cerrado' : 'Abierto');
            @endphp
            <div class="d-flex flex-wrap justify-content-between align-items-center border-top gap-2 py-3">
                <div>
                    <p class="fw-semibold mb-1">
                        {{ \Illuminate\Support\Carbon::parse($periodo->fecha_inicio)->format('d/m/Y') }}
                        al {{ \Illuminate\Support\Carbon::parse($periodo->fecha_fin)->format('d/m/Y') }}
                    </p>
                    <span class="badge {{ $periodStatus === 'Abierto' ? 'bg-success' : ($periodStatus === 'Programado' ? 'bg-primary' : 'bg-secondary') }}">
                        {{ $periodStatus }}
                    </span>
                </div>
                <div class="d-flex flex-wrap gap-2">
                    <a href="{{ route('periodos.edit', $periodo->id_periodo) }}" class="btn btn-sm btn-outline-primary">Editar</a>
                    <form action="{{ route('periodos.destroy', $periodo->id_periodo) }}" method="POST"
                        onsubmit="return confirm('¿Archivar este periodo?')">
                        @csrf
                        @method('DELETE')
                        <button class="btn btn-sm btn-outline-danger">Archivar</button>
                    </form>
                </div>
            </div>
        @empty
            <p class="article-help mb-0">No hay periodos registrados.</p>
        @endforelse
    </section>
</div>
@endsection
