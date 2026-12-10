@extends('layouts.app')

@section('content')
<link rel="stylesheet" href="{{ asset('css/article-forms.css') }}">
<div class="container article-workspace py-4 py-md-5">
    <div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-3">
        <h1 class="h2">Mis expedientes</h1>
        @if ($periodoActivo)
            <a href="{{ route('enviar_articulo.create') }}" class="btn btn-primary">Enviar artículo</a>
        @endif
    </div>
    <p><a href="{{ route('withdrawals.archive') }}">Consultar artículos retirados</a></p>
    @include('components.operation-feedback')
    <form class="article-panel mesa-assign-form mb-4" action="{{ route('show.art') }}">
        <input name="texto" value="{{ $texto }}" class="form-control" placeholder="Busca por título" aria-label="Título">
        <button class="btn btn-outline-primary">Buscar</button>
    </form>

    @forelse ($articulos as $article)
        @php
            $state = (int) $article->estado;
            $rights = $article->ultimaCarta;
            $payment = $article->pago;
            $paymentState = $payment?->estadoActual();
        @endphp
        <article class="article-panel mb-3">
            <div>
                <div class="d-flex flex-wrap justify-content-between gap-2">
                    <div>
                        <h2 class="h5 mb-1">{{ $article->titulo }}</h2>
                        <p class="text-muted">Expediente {{ $article->id_articulo }}
                            · {{ $article->mesas?->descripcion ?? 'Sin mesa' }}
                            · {{ $article->created_at?->format('d/m/Y') }}</p>
                    </div>
                    <x-article-status :state="$state" class="align-self-start" />
                </div>
                @include('enviar_articulo.avance')
                <div class="d-flex flex-wrap gap-2 mb-3">
                    @foreach ([
                        'archivo' => ['art.download', 'Artículo'],
                        'archivo_plagio' => ['art.downloadPlagio', 'Reporte de similitud'],
                        'archivo_evaluacion' => ['art.downloadEvaluacion', 'Dictamen'],
                        'carta_aceptacion' => ['art.downloadCarta', 'Carta de aceptación'],
                        'carta_rechazo' => ['art.downloadRejectionLetter', 'Carta de rechazo'],
                    ] as $field => [$route, $label])
                        @if ($article->$field)
                            <a class="btn btn-sm btn-outline-primary" href="{{ route($route, $article) }}">{{ $label }}</a>
                        @endif
                    @endforeach
                    @if ($article->declaratoria_ia)
                        <a class="btn btn-sm btn-outline-primary" href="{{ route('art.downloadAiDeclaration', $article) }}">Declaratoria de IA</a>
                    @endif
                    @foreach ($article->supplementalSimilarityIds() as $report)
                        <a class="btn btn-sm btn-outline-primary" href="{{ route('art.downloadExtraSimilarity', [$article, $report]) }}">Reporte de similitud {{ $loop->iteration + 1 }}</a>
                    @endforeach
                    @if ($rights?->archivo_derecho)
                        <a class="btn btn-sm btn-outline-primary" href="{{ route('art.downloadArchivoDerecho', $article) }}">Carta de derechos</a>
                    @endif
                </div>

                @if ($state === 5)
                    <h3 class="h6">Enviar versión corregida</h3>
                    <p class="text-muted">Consulta el dictamen antes de adjuntar la nueva versión. El artículo original se conserva.</p>
                    <form method="POST" enctype="multipart/form-data" action="{{ route('art.submitRevision', $article) }}" class="mesa-assign-form">
                        @csrf
                        <input type="file" name="revision" class="form-control" accept=".doc,.docx" aria-label="Artículo corregido en Word" required>
                        <button class="btn btn-primary">Revisar y reenviar</button>
                    </form>
                @elseif ($state === 1)
                    @if (!$rights || (int) $rights->estado === 2)
                        <h3 class="h6">{{ $rights ? 'Corrige tu carta de derechos' : 'Envía tu carta de derechos' }}</h3>
                        @if ($rights?->mensaje)
                            <p>{{ $rights->mensaje }}</p>
                        @endif
                        <form method="POST" enctype="multipart/form-data" action="{{ route('archivos_derechos.store') }}" data-document-reminder="Verifica que la carta de derechos esté firmada y que incluya los datos completos de todos los autores." class="mesa-assign-form">
                            @csrf
                            <input type="hidden" name="id_articulo" value="{{ $article->id_articulo }}">
                            <input type="file" class="form-control" name="archivo_derecho" accept=".pdf" aria-label="Carta de derechos en PDF" data-inline-file-preview="rights-preview-{{ $article->id_articulo }}" required>
                            <button class="btn btn-primary">Revisar carta</button>
                        </form>
                        <div id="rights-preview-{{ $article->id_articulo }}" aria-live="polite"></div>
                    @elseif ((int) $rights->estado === 1 && (!$payment || $paymentState === 0))
                        <details @if ($payment) open @endif>
                            <summary>{{ $payment ? 'Corrige el comprobante de pago' : 'Envía el comprobante de pago' }}</summary>
                            @if ($payment?->observacion)
                                <p class="mt-2">{{ $payment->observacion }}</p>
                            @endif
                            <form method="POST" action="{{ route('comprobantes.store') }}" enctype="multipart/form-data" class="row g-2 mt-1">
                                @csrf
                                <input type="hidden" name="id_articulo" value="{{ $article->id_articulo }}">
                                <label class="col-md-6">Referencia
                                    <input name="referencia" value="{{ $payment?->referencia }}" maxlength="255" class="form-control" required>
                                </label>
                                <label class="col-md-6">Comprobante PDF
                                    <input type="file" name="comprobante" accept=".pdf" class="form-control" required>
                                </label>
                                <label class="col-md-6">¿Necesitas factura?
                                    <select name="factura" class="form-select">
                                        <option value="0" @selected(!$payment?->factura)>No</option>
                                        <option value="1" @selected($payment?->factura)>Sí</option>
                                    </select>
                                </label>
                                <label class="col-md-6">Constancia fiscal PDF (obligatoria para facturar)
                                    <input type="file" name="constancia_fiscal" accept=".pdf" class="form-control">
                                </label>
                                <div><button class="btn btn-primary">Enviar comprobante</button></div>
                            </form>
                        </details>
                    @elseif ((int) $rights->estado === 1)
                        @if (!$payment->factura)
                            <details class="mt-2">
                                <summary>Solicitar factura</summary>
                                <form method="POST" action="{{ route('facturas.solicitar', $article) }}" enctype="multipart/form-data" class="mesa-assign-form mt-2">
                                    @csrf
                                    <label>Constancia fiscal en PDF
                                        <input type="file" class="form-control" name="constancia_fiscal" accept=".pdf" required>
                                    </label>
                                    <button class="btn btn-primary">Enviar solicitud</button>
                                </form>
                            </details>
                        @elseif ($paymentState === 2)
                            <p class="mb-0">Factura solicitada. El comprobante está pendiente de validación.</p>
                        @else
                            @if (!$payment->primera_factura || !$payment->segunda_factura)
                                <p class="mb-0">La factura solicitada está pendiente.</p>
                            @endif
                            @if ($payment->primera_factura)
                                <a class="btn btn-sm btn-outline-primary" href="{{ route('contadores.downloadFactura1', $article) }}">Factura XML</a>
                            @endif
                            @if ($payment->segunda_factura)
                                <a class="btn btn-sm btn-outline-primary" href="{{ route('contadores.downloadFactura2', $article) }}">Factura PDF</a>
                            @endif
                        @endif
                    @endif
                @elseif (in_array($state, [0, \App\Models\Articulo::FILE_CORRECTION], true) && !$article->archivos_bloqueados)
                    <div class="d-flex flex-wrap gap-2">
                        <a href="{{ route('actualizar_archivos') }}" class="btn btn-sm btn-outline-primary">Actualizar archivos</a>

                    </div>
                @endif
                @php($withdrawal = $article->latestWithdrawal())
                @if ($withdrawal && !$withdrawal->decision)
                    <p class="mt-3 mb-0">Solicitud de retiro pendiente de autorización.</p>
                @elseif ($state !== \App\Models\Articulo::WITHDRAWN)
                    @if ($withdrawal?->decision === 'rejected')
                        <p class="mt-3 mb-0">Retiro rechazado. {{ $withdrawal->decision_reason }}</p>
                    @endif
                    <details class="mt-3">
                        <summary>Solicitar retiro del expediente</summary>
                        <form method="POST" action="{{ route('withdrawals.store', $article) }}" class="mt-2">
                            @csrf
                            <label class="form-label w-100">Motivo del retiro
                                <textarea name="reason" required maxlength="500" class="form-control"></textarea>
                            </label>
                            <button class="btn btn-outline-danger">Enviar solicitud</button>
                        </form>
                    </details>
                @else
                    <p class="mt-3 mb-0">Retiro autorizado. {{ $withdrawal?->decision_reason }}</p>
                @endif
            </div>
        </article>
    @empty
        <p class="border rounded bg-white p-4">No hay artículos para mostrar.</p>
    @endforelse
    {{ $articulos->links() }}
</div>
@endsection
