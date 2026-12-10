<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasColumn('articulos', 'fecha_reenvio')) {
            Schema::table('articulos', fn (Blueprint $table) => $table->timestamp('fecha_reenvio')->nullable());
        }
        if (!Schema::hasColumn('articulos', 'archivo_evaluacion')) {
            Schema::table('articulos', fn (Blueprint $table) => $table->string('archivo_evaluacion')->nullable());
        }

        if (!Schema::hasTable('comprobante_pagos') && Schema::hasTable('comprobantes_pagos')) {
            Schema::rename('comprobantes_pagos', 'comprobante_pagos');
        }

        $missingPaymentColumns = array_diff(
            ['estado_pago', 'observacion', 'primera_factura', 'segunda_factura'],
            Schema::getColumnListing('comprobante_pagos')
        );
        if ($missingPaymentColumns) {
            Schema::table('comprobante_pagos', function (Blueprint $table) use ($missingPaymentColumns) {
                foreach ($missingPaymentColumns as $column) {
                    if ($column === 'estado_pago') {
                        $table->unsignedTinyInteger($column)->nullable();
                    } else {
                        $table->string($column)->nullable();
                    }
                }
            });
        }
    }

    public function down(): void
    {
        // A database provisioned outside migrations may already have had these columns.
    }
};
