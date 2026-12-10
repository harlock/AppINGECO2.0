<?php

namespace App\Http\Controllers;

use App\Mail\PagosRegresados;
use App\Mail\PagosValidados;
use App\Models\Articulo;
use App\Models\ComprobantePago;
use App\Models\UserRole;
use App\Support\ExpedienteFiles;
use App\Support\OperationalMail;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ContadoresController extends Controller
{
    public function index(Request $request, ?string $estado_pago = null)
    {
        $estado_pago ??= (string) ComprobantePago::PENDING;
        abort_unless(in_array($estado_pago, ['0', '1', '2', 'todos'], true), 404);

        $texto = trim((string) $request->query('texto'));
        $base = ComprobantePago::query()->whereHas('articulo', fn ($query) => $query->where('estado', 1));
        $counts = (clone $base)->selectRaw('COALESCE(estado_pago, 2) as estado, COUNT(*) as cantidad')
            ->groupByRaw('COALESCE(estado_pago, 2)')->pluck('cantidad', 'estado');

        $payments = $base->with(['articulo.mesas', 'articulo.autorCorrespondencia'])
            ->when($estado_pago !== 'todos', fn ($query) => $query->whereRaw('COALESCE(estado_pago, 2) = ?', [(int) $estado_pago]))
            ->when($texto !== '', fn ($query) => $query->where(function ($search) use ($texto) {
                $search->where('referencia', 'like', "%{$texto}%")
                    ->orWhereHas('articulo', fn ($articles) => $articles->where('titulo', 'like', "%{$texto}%")
                        ->orWhere('revista', 'like', "%{$texto}%")
                        ->orWhere('modalidad', 'like', "%{$texto}%"));
            }))->latest('updated_at')->orderByDesc('id_comprobante')->paginate(20)->withQueryString();

        return view('contadores.index', compact('payments', 'counts', 'estado_pago', 'texto'));
    }

    public function downloadComprobante(int $id_articulo)
    {
        $payment = $this->paymentForDownload($id_articulo);

        return ExpedienteFiles::download($payment->comprobante, 'comprobante.pdf');
    }

    public function downloadConstancia(int $id_articulo)
    {
        $payment = $this->paymentForDownload($id_articulo);

        return ExpedienteFiles::download($payment->constancia_fiscal, 'constancia-fiscal.pdf');
    }

    public function downloadFactura1(int $id_articulo)
    {
        $payment = $this->paymentForDownload($id_articulo, true);

        return ExpedienteFiles::download($payment->primera_factura, 'factura.xml');
    }

    public function downloadFactura2(int $id_articulo)
    {
        $payment = $this->paymentForDownload($id_articulo, true);

        return ExpedienteFiles::download($payment->segunda_factura, 'factura.pdf');
    }

    private function paymentForDownload(int $idArticulo, bool $invoice = false): ComprobantePago
    {
        $user = auth()->user();
        $article = Articulo::with('pago')->findOrFail($idArticulo);
        abort_unless(in_array($user->activeRole(), [UserRole::ADMIN, UserRole::ACCOUNTANT], true)
            || ($invoice && $user->activeRole() === UserRole::AUTHOR && (int) $article->id_user === (int) $user->id), 403);
        abort_if(!$article->pago, 404);

        return $article->pago;
    }

    public function validarPago(Request $request, int $id_articulo)
    {
        $data = $request->validate(['revision' => 'required|string|size:64']);

        return $this->resolvePayment($id_articulo, ComprobantePago::APPROVED, $data['revision']);
    }

    public function regresarPago(Request $request, int $id_articulo)
    {
        $data = $request->validate(['observacion' => 'required|string|max:255', 'revision' => 'required|string|size:64']);

        return $this->resolvePayment($id_articulo, ComprobantePago::RETURNED, $data['revision'], $data['observacion']);
    }

    private function resolvePayment(int $idArticulo, int $status, string $revision, ?string $note = null)
    {
        DB::transaction(function () use ($idArticulo, $status, $revision, $note) {
            $article = Articulo::lockForUpdate()->findOrFail($idArticulo);
            $payment = ComprobantePago::forArticle($idArticulo);
            if ($payment && !hash_equals($payment->revisionToken(), $revision)) {
                throw ValidationException::withMessages(['pago' => 'El comprobante cambió. Abre el nuevo archivo antes de resolver el pago.']);
            }
            if ($payment && $payment->estadoActual() === $status) {
                return;
            }
            if (!$payment || $payment->estadoActual() !== ComprobantePago::PENDING || (int) $article->estado !== 1) {
                throw ValidationException::withMessages(['pago' => 'Solo se pueden resolver comprobantes pendientes de artículos aceptados.']);
            }

            if ($status === ComprobantePago::APPROVED && !ExpedienteFiles::path($payment->comprobante)) {
                throw ValidationException::withMessages(['pago' => 'El archivo del comprobante no está disponible.']);
            }

            $payment->update(['estado_pago' => $status, 'observacion' => $note]);
            $mail = $status === ComprobantePago::APPROVED
                ? new PagosValidados($article->titulo, $article->revista, $article->modalidad)
                : new PagosRegresados($article->titulo, $article->revista, $article->modalidad);
            OperationalMail::queue($article->autorCorrespondencia?->correo, $mail);
        });

        return back()->with('success', $status === ComprobantePago::APPROVED
            ? 'Pago validado.' : 'Pago devuelto para corrección.');
    }
}
