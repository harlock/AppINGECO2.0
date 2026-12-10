@extends('layouts.app')

@section('content')
<link rel="stylesheet" href="{{ asset('css/article-forms.css') }}">
<div class="container article-workspace py-4 py-md-5">
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
        <h1 class="h2 mb-0">Editar periodo de recepción</h1>
        <a href="{{ route('periodos.create') }}" class="btn btn-outline-primary">Volver a periodos</a>
    </div>
    @include('components.operation-feedback')

    <section class="article-panel" aria-labelledby="edit-period-title">
        <h2 class="h5 mb-3" id="edit-period-title">Fechas del periodo</h2>
        <form method="POST" action="{{ route('periodos.update', $periodo->id_periodo) }}">
            @csrf
            @method('PUT')
            @include('periodos.fields')
            <div class="article-actions d-sm-flex justify-content-sm-end">
                <button class="btn btn-primary">Guardar cambios</button>
            </div>
        </form>
    </section>
</div>
@endsection
