@if ($expediente)
    @php
        $state = (int) $expediente->estado;
        $letter = $expediente->ultimaCarta;
        $payment = $expediente->pago;
        $pending = match (true) {
            $state === 0 => 'El Líder de mesa debe asignar un Árbitro.',
            in_array($state, [3, 4], true) => 'El Árbitro debe emitir el dictamen.',
            $state === 5 => 'El Autor debe enviar una versión corregida.',
            $state === \App\Models\Articulo::FILE_CORRECTION => 'El Autor debe corregir los archivos.',
            $state === 2 => 'Evaluación concluida. El trabajo fue rechazado.',
            $state !== 1 => 'Consulta el estado del expediente.',
            !$letter => 'El Autor debe cargar la carta de cesión de derechos.',
            (int) $letter->estado === 2 => 'El Autor debe corregir la carta de cesión de derechos.',
            (int) $letter->estado !== 1 => 'El Árbitro debe revisar la carta de cesión de derechos.',
            !$payment => 'El Autor debe cargar el comprobante de pago.',
            $payment->estadoActual() === \App\Models\ComprobantePago::RETURNED => 'El Autor debe corregir el comprobante de pago.',
            $payment->estadoActual() === \App\Models\ComprobantePago::PENDING => 'Contabilidad debe validar el comprobante de pago.',
            $payment->estadoActual() === \App\Models\ComprobantePago::APPROVED => 'Expediente completo. Pago autorizado.',
            default => 'Consulta el estado del pago.',
        };
    @endphp
    <p class="small mt-1 mb-0">{{ $pending }}</p>
@endif
