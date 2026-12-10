<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('articulos', fn (Blueprint $table) => $table->boolean('archivos_bloqueados')->default(false));
        DB::table('articulos')->whereIn('estado', [1, 2, 3, 4, 5])
            ->orWhereIn('id_articulo', DB::table('asigna_revisores')->select('id_articulo'))
            ->update(['archivos_bloqueados' => true]);
    }

    public function down(): void
    {
        Schema::table('articulos', fn (Blueprint $table) => $table->dropColumn('archivos_bloqueados'));
    }
};
