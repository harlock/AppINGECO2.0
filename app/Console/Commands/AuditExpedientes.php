<?php

namespace App\Console\Commands;

use App\Support\ExpedienteFiles;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class AuditExpedientes extends Command
{
    protected $signature = 'expedientes:conciliar';

    protected $description = 'Comprueba las referencias de archivos y detecta pagos duplicados sin modificar datos';

    private const FILES = [
        'articulos' => ['id_articulo', 'archivo', 'archivo_plagio', 'declaratoria_ia', 'archivo_evaluacion', 'carta_aceptacion', 'carta_rechazo'],
        'resource_documents' => ['id', 'path'],
        'article_revisions' => ['id', 'path'],
        'article_similarity_files' => ['id', 'path'],
        'archivos_derechos' => ['id_derecho', 'archivo_derecho'],
        'comprobante_pagos' => ['id_comprobante', 'comprobante', 'constancia_fiscal', 'primera_factura', 'segunda_factura'],
    ];

    public function handle(): int
    {
        $missing = 0;
        $summary = [];
        foreach (self::FILES as $table => $columns) {
            $key = array_shift($columns);
            $records = 0;
            $legacy = 0;
            $checked = 0;
            DB::table($table)->select($key, ...$columns)->chunkById(500, function ($rows) use (
                $table, $key, $columns, &$records, &$legacy, &$checked, &$missing
            ) {
                foreach ($rows as $row) {
                    $records++;
                    foreach ($columns as $field) {
                        $path = $row->$field;
                        if (!$path) {
                            continue;
                        }
                        $checked++;
                        if (!str_starts_with($path, 'expedientes/')) {
                            $legacy++;
                        }
                        if (!ExpedienteFiles::path($path)) {
                            $missing++;
                            $this->warn("Archivo ausente: {$table} #{$row->$key} ({$field})");
                        }
                    }
                }
            }, $key);
            $summary[] = [$table, $records, $checked, $legacy];
        }

        $duplicates = DB::table('comprobante_pagos')->whereNotNull('id_articulo')
            ->groupBy('id_articulo')->havingRaw('COUNT(*) > 1')->pluck('id_articulo');
        foreach ($duplicates as $article) {
            $this->warn("Comprobantes duplicados para el expediente #{$article}");
        }

        $this->table(['Tabla', 'Registros', 'Referencias comprobadas', 'Referencias en disco público histórico'], $summary);
        $this->line("Referencias ausentes: {$missing}. Expedientes con pagos duplicados: {$duplicates->count()}.");

        return $missing || $duplicates->isNotEmpty() ? self::FAILURE : self::SUCCESS;
    }
}
