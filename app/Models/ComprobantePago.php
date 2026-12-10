<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ComprobantePago extends Model
{
    use HasFactory;

    public const RETURNED = 0;
    public const APPROVED = 1;
    public const PENDING = 2;

    public const LABELS = [
        self::PENDING => 'Pendiente de revisión',
        self::APPROVED => 'Validado',
        self::RETURNED => 'Devuelto',
    ];

    protected $table = 'comprobante_pagos';
    protected $primaryKey = 'id_comprobante';
    protected $casts = ['estado_pago' => 'integer'];

    public function getFacturaAttribute($value): bool
    {
        return (int) $value === 1;
    }

    public function estadoActual(): int
    {
        return $this->estado_pago ?? self::PENDING;
    }

    protected $fillable = [
        'id_user',
        'id_articulo',
        'comprobante',
        'referencia',
        'factura',
        'constancia_fiscal',
        'observacion',
        'estado_pago',
        'primera_factura',
        'segunda_factura',
    ];

    public function revisionToken(): string
    {
        return hash('sha256', (string) $this->comprobante);
    }

    public static function forArticle(int $articleId): ?self
    {
        $payments = static::where('id_articulo', $articleId)->limit(2)->get();
        if ($payments->count() > 1) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'pago' => 'El expediente tiene comprobantes históricos duplicados y requiere conciliación.',
            ]);
        }

        return $payments->first();
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'id_user');
    }

    public function articulo()
    {
        return $this->belongsTo(Articulo::class, 'id_articulo');
    }
}
