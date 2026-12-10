@extends('layouts.app')

@section('content')
<div class="container py-4">
    <h1 class="h3 mb-3">Seguimiento de pagos</h1>
    @include('components.operation-feedback')

    <nav class="nav nav-pills gap-2 mb-3" aria-label="Estado del pago">
        @foreach (\App\Models\ComprobantePago::LABELS as $state => $label)
            <a class="nav-link {{ (int) $estado_pago === $state && $estado_pago !== 'todos' ? 'active' : '' }}"
                href="{{ route('contadores.index', ['estado_pago' => $state, 'texto' => $texto]) }}">
                {{ $label }} ({{ $counts[$state] ?? 0 }})
            </a>
        @endforeach
        <a class="nav-link {{ $estado_pago === 'todos' ? 'active' : '' }}"
            href="{{ route('contadores.index', ['estado_pago' => 'todos', 'texto' => $texto]) }}">Todos</a>
    </nav>

    <form class="d-flex gap-2 mb-4" action="{{ route('contadores.index', ['estado_pago' => $estado_pago]) }}">
        <input class="form-control" name="texto" value="{{ $texto }}" aria-label="Artículo o referencia"
            placeholder="Busca por artículo, revista, modalidad o referencia">
        <button class="btn btn-outline-primary">Buscar</button>
    </form>

    @forelse ($payments as $payment)
        @php($state = $payment->estadoActual())
        <article class="card mb-3">
            <div class="card-body">
                <div class="d-flex flex-wrap justify-content-between gap-2">
                    <div>
                        <h2 class="h5 mb-1">{{ $payment->articulo->titulo }}</h2>
                        <x-article-status :state="$payment->articulo->estado" class="mb-2" />
                        <p class="text-muted mb-2">{{ $payment->articulo->mesas?->descripcion ?? 'Sin mesa' }}
                            · Expediente {{ $payment->articulo->id_articulo }} · Referencia {{ $payment->referencia }}</p>
                        @if ($contact = $payment->articulo->autorCorrespondencia)
                            <p class="mb-2">{{ $contact->nom_autor }} {{ $contact->ap_autor }} · {{ $contact->correo }}</p>
                        @endif
                    </div>
                    <span class="align-self-start badge bg-{{ [0 => 'danger', 1 => 'success', 2 => 'warning text-dark'][$state] ?? 'secondary' }}">
                        {{ \App\Models\ComprobantePago::LABELS[$state] ?? 'Estado sin clasificar' }}
                    </span>
                </div>
                @if ($payment->observacion)
                    <p class="mb-2">{{ $payment->observacion }}</p>
                @endif
                <div class="d-flex flex-wrap gap-2">
                    <a class="btn btn-sm btn-outline-primary" href="{{ route('contadores.downloadComprobante', $payment->id_articulo) }}">Comprobante PDF</a>
                    @if ($payment->constancia_fiscal)
                        <a class="btn btn-sm btn-outline-primary" href="{{ route('contadores.downloadConstancia', $payment->id_articulo) }}">Constancia fiscal</a>
                    @endif
                    @if ($payment->primera_factura)
                        <a class="btn btn-sm btn-outline-primary" href="{{ route('contadores.downloadFactura1', $payment->id_articulo) }}">Factura XML</a>
                    @endif
                    @if ($payment->segunda_factura)
                        <a class="btn btn-sm btn-outline-primary" href="{{ route('contadores.downloadFactura2', $payment->id_articulo) }}">Factura PDF</a>
                    @endif
                    @if ($state === 2)
                        <form method="POST" action="{{ route('validar-pago', $payment->id_articulo) }}" onsubmit="return confirm('¿Validar el comprobante?')">
                            @csrf
                            <input type="hidden" name="revision" value="{{ $payment->revisionToken() }}">
                            <button class="btn btn-sm btn-success">Validar pago</button>
                        </form>
                    @endif
                </div>
                @if ($state === 2)
                    <details class="mt-3">
                        <summary class="text-danger">Devolver para corrección</summary>
                        <form method="POST" action="{{ route('regresar-pago', $payment->id_articulo) }}" class="mt-2">
                            @csrf
                            <input type="hidden" name="revision" value="{{ $payment->revisionToken() }}">
                            <label class="form-label" for="note-{{ $payment->id_comprobante }}">Motivo de devolución</label>
                            <textarea class="form-control mb-2" id="note-{{ $payment->id_comprobante }}" name="observacion" required maxlength="255" rows="2"></textarea>
                            <button class="btn btn-sm btn-danger">Devolver pago</button>
                        </form>
                    </details>
                @elseif ($state === 1 && $payment->factura)
                    <details class="mt-3">
                        <summary>{{ $payment->primera_factura ? 'Actualizar factura' : 'Adjuntar factura solicitada' }}</summary>
                        <form method="POST" enctype="multipart/form-data" action="{{ route('facturas.update', $payment->id_comprobante) }}" class="row g-2 mt-1">
                            @csrf
                            @method('PUT')
                            <label class="col-md">Factura XML
                                <input type="file" class="form-control" name="primera_factura" accept=".xml" required>
                            </label>
                            <label class="col-md">Factura PDF
                                <input type="file" class="form-control" name="segunda_factura" accept=".pdf" required>
                            </label>
                            <div class="col-md-auto align-self-end"><button class="btn btn-primary">Guardar factura</button></div>
                        </form>
                    </details>
                @endif
            </div>
        </article>
    @empty
        <p class="border rounded bg-white p-4">No hay comprobantes que coincidan con este filtro.</p>
    @endforelse
    {{ $payments->links() }}
</div>
@endsection
