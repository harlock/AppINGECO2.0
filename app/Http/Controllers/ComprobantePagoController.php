<?php

namespace App\Http\Controllers;

use App\Models\Articulo;
use App\Models\ComprobantePago;
use App\Support\ExpedienteFiles;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class ComprobantePagoController extends Controller
{
    public function store(Request $request)
    {
        $data = $request->validate([
            'id_articulo' => 'required|integer',
            'comprobante' => 'required|file|mimes:pdf|max:5120',
            'referencia' => 'required|string|max:255',
            'factura' => 'required|boolean',
            'constancia_fiscal' => 'required_if:factura,1|nullable|file|mimes:pdf|max:5120',
        ]);

        ExpedienteFiles::transaction(function (ExpedienteFiles $files) use ($request, $data) {
            $article = Articulo::where('id_user', $request->user()->id)
                ->lockForUpdate()->findOrFail($data['id_articulo']);
            if ((int) $article->estado !== 1 || (int) $article->ultimaCarta?->estado !== 1) {
                throw ValidationException::withMessages(['comprobante' => 'Para enviar el pago, el artículo y su carta de derechos deben estar aceptados.']);
            }

            $payment = ComprobantePago::forArticle($article->id_articulo);
            if ($payment && $payment->estadoActual() !== ComprobantePago::RETURNED) {
                throw ValidationException::withMessages(['comprobante' => 'Ya existe un pago pendiente o validado para este artículo.']);
            }

            $payment ??= new ComprobantePago();
            $payment->fill([
                'id_user' => $request->user()->id,
                'id_articulo' => $article->id_articulo,
                'comprobante' => $files->store($request->file('comprobante'), 'pagos'),
                'referencia' => $data['referencia'],
                'factura' => (bool) $data['factura'],
                'constancia_fiscal' => $data['factura'] ? $files->store($request->file('constancia_fiscal'), 'constancias') : null,
                'estado_pago' => ComprobantePago::PENDING,
                'observacion' => null,
                'primera_factura' => null,
                'segunda_factura' => null,
            ]);
            $payment->deleted_at = null;
            $payment->save();
        });

        return back()->with('success', 'Comprobante enviado a revisión.');
    }

    public function requestInvoice(Request $request, int $article)
    {
        $request->validate(['constancia_fiscal' => 'required|file|mimes:pdf|max:5120']);

        ExpedienteFiles::transaction(function (ExpedienteFiles $files) use ($request, $article) {
            $record = Articulo::where('id_user', $request->user()->id)->lockForUpdate()->findOrFail($article);
            $payment = ComprobantePago::forArticle($record->id_articulo);
            if ((int) $record->estado !== 1 || !$payment
                || !in_array($payment->estadoActual(), [ComprobantePago::PENDING, ComprobantePago::APPROVED], true)) {
                throw ValidationException::withMessages(['constancia_fiscal' => 'Se requiere un comprobante pendiente o validado para solicitar factura.']);
            }

            if (!$payment->factura) {
                $payment->update([
                    'factura' => 1,
                    'constancia_fiscal' => $files->store($request->file('constancia_fiscal'), 'constancias'),
                ]);
            }
        });

        return back()->with('success', 'Solicitud de factura registrada.');
    }

    public function updateFacturas(Request $request, int $id_comprobante)
    {
        $request->validate([
            'primera_factura' => 'required|file|mimes:xml|max:2048',
            'segunda_factura' => 'required|file|mimes:pdf|max:2048',
        ]);
        $payment = ComprobantePago::findOrFail($id_comprobante);
        ExpedienteFiles::transaction(function (ExpedienteFiles $files) use ($request, $payment) {
            Articulo::lockForUpdate()->findOrFail($payment->id_articulo);
            $current = ComprobantePago::forArticle($payment->id_articulo);
            if ($current?->id_comprobante !== $payment->id_comprobante
                || $current->estadoActual() !== ComprobantePago::APPROVED || !$current->factura) {
                throw ValidationException::withMessages(['primera_factura' => 'Se requiere un pago validado con solicitud de factura.']);
            }

            $current->update([
                'primera_factura' => $files->store($request->file('primera_factura'), 'facturas'),
                'segunda_factura' => $files->store($request->file('segunda_factura'), 'facturas'),
            ]);
        });

        return back()->with('success', 'Factura XML y PDF disponibles para el autor.');
    }
}
