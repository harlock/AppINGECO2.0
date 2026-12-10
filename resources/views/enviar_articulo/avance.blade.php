@php
    use App\Models\Articulo;
    use App\Models\ComprobantePago;

    $rightsState = $rights?->estado === null ? null : (int) $rights->estado;
    [$tone, $title, $message] = match (true) {
        $state === 0 => ['info', 'Artículo recibido', 'El Líder de mesa debe asignar un Árbitro.'],
        in_array($state, [3, 4], true) => ['info', 'Evaluación pendiente', 'El Árbitro debe emitir el dictamen.'],
        $state === 5 => ['warning', 'Debes enviar una versión corregida', 'Consulta el dictamen y adjunta la corrección para una nueva revisión.'],
        $state === Articulo::FILE_CORRECTION => ['warning', 'Debes corregir los archivos', 'Entra a Actualizar archivos para completar las correcciones solicitadas.'],
        $state === 2 => ['secondary', 'Evaluación concluida', 'El artículo fue rechazado. Consulta el dictamen.'],
        $state !== 1 => ['secondary', 'Estado del expediente', 'Consulta el estado del artículo.'],
        !$rights => ['warning', 'Debes cargar la carta de cesión de derechos', 'Adjunta la carta firmada con los datos completos de todos los autores.'],
        $rightsState === 2 => ['warning', 'Debes corregir la carta de cesión de derechos', 'Revisa la observación y carga una nueva carta.'],
        $rightsState !== 1 => ['info', 'Carta de derechos en revisión', 'El Árbitro debe aprobarla para habilitar el envío del comprobante de pago.'],
        !$payment => ['warning', 'Debes enviar tu comprobante de pago', 'Tu carta de derechos fue aprobada. Adjunta el comprobante y captura la referencia.'],
        $paymentState === ComprobantePago::RETURNED => ['warning', 'Debes corregir tu comprobante de pago', 'Revisa la observación de Contabilidad y vuelve a enviarlo.'],
        $paymentState === ComprobantePago::PENDING => ['info', 'Pago pendiente de autorización', 'Contabilidad está revisando tu comprobante.'],
        $paymentState === ComprobantePago::APPROVED => ['success', 'Expediente completo · Pago autorizado', 'La evaluación, la carta de derechos y el pago están aprobados.'],
        default => ['secondary', 'Estado del pago', 'Consulta el estado de tu comprobante.'],
    };
@endphp

<div class="alert alert-{{ $tone }} mb-3">
    <strong class="d-block">{{ $title }}</strong>
    <p class="mb-0">{{ $message }}</p>
</div>
