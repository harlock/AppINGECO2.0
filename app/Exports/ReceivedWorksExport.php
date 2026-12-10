<?php

namespace App\Exports;

use App\Models\Articulo;
use App\Models\ComprobantePago;
use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use PhpOffice\PhpSpreadsheet\Cell\StringValueBinder;

class ReceivedWorksExport extends StringValueBinder implements FromQuery, WithCustomValueBinder, WithHeadings, WithMapping
{
    public function __construct(private Builder $articles)
    {
    }

    public function query(): Builder
    {
        return $this->articles;
    }

    public function headings(): array
    {
        return ['Expediente', 'Artículo', 'Mesa', 'Fecha de recepción', 'Estado', 'Pago'];
    }

    public function map($article): array
    {
        return [
            $article->id_articulo,
            $article->titulo,
            $article->mesas?->descripcion ?? 'Sin mesa',
            $article->created_at?->format('d/m/Y') ?? '',
            Articulo::STATUSES[$article->estado] ?? 'Estado sin clasificar',
            $article->pago
                ? (ComprobantePago::LABELS[$article->pago->estadoActual()] ?? 'Estado sin clasificar')
                : 'Sin comprobante',
        ];
    }
}
