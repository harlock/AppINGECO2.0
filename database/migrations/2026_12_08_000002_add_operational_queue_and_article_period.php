<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('jobs')) {
            Schema::create('jobs', function (Blueprint $table) {
                $table->id();
                $table->string('queue')->index();
                $table->longText('payload');
                $table->unsignedTinyInteger('attempts');
                $table->unsignedInteger('reserved_at')->nullable();
                $table->unsignedInteger('available_at');
                $table->unsignedInteger('created_at');
            });
        }

        if (!Schema::hasColumn('periodos_articulos', 'deleted_at')) {
            Schema::table('periodos_articulos', fn (Blueprint $table) => $table->softDeletes());
        }

        $mysql = DB::connection()->getDriverName() === 'mysql';
        if ($mysql) {
            $periodKey = DB::selectOne("SHOW COLUMNS FROM periodos_articulos LIKE 'id_periodo'");
            if (!str_starts_with(strtolower($periodKey->Type), 'bigint') || !str_contains(strtolower($periodKey->Type), 'unsigned')) {
                DB::statement('ALTER TABLE periodos_articulos MODIFY id_periodo BIGINT UNSIGNED NOT NULL AUTO_INCREMENT');
            }
        }

        if (!Schema::hasColumn('articulos', 'id_periodo')) {
            Schema::table('articulos', function (Blueprint $table) {
                $table->foreignId('id_periodo')->nullable()->constrained('periodos_articulos', 'id_periodo')->nullOnDelete();
            });
        } elseif ($mysql && !DB::table('information_schema.KEY_COLUMN_USAGE')
            ->whereRaw('TABLE_SCHEMA = DATABASE()')->where('TABLE_NAME', 'articulos')
            ->where('COLUMN_NAME', 'id_periodo')->where('REFERENCED_TABLE_NAME', 'periodos_articulos')->exists()) {
            Schema::table('articulos', fn (Blueprint $table) => $table->foreign('id_periodo')
                ->references('id_periodo')->on('periodos_articulos')->nullOnDelete());
        }

        // Vincula el historial únicamente cuando las fechas identifican un periodo inequívoco.
        $periods = DB::table('periodos_articulos')->get();
        DB::table('articulos')->whereNull('id_periodo')->whereNotNull('created_at')
            ->chunkById(500, function ($articles) use ($periods) {
                foreach ($articles as $article) {
                    $date = substr($article->created_at, 0, 10);
                    $matching = $periods->filter(fn ($period) => $period->fecha_inicio <= $date && $period->fecha_fin >= $date);
                    if ($matching->count() === 1) {
                        DB::table('articulos')->where('id_articulo', $article->id_articulo)
                            ->update(['id_periodo' => $matching->first()->id_periodo]);
                    }
                }
            }, 'id_articulo');
    }

    public function down(): void
    {
        // Los periodos y correos pendientes deben conservarse en una reversión.
    }
};
