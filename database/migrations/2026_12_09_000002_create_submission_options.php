<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('submission_options', function (Blueprint $table) {
            $table->id();
            $table->string('type', 20);
            $table->string('label', 150);
            $table->boolean('active')->default(true);
            $table->unique(['type', 'label']);
        });
        DB::table('submission_options')->insert([
            ['type' => 'revista', 'label' => 'CAPÍTULO'],
            ['type' => 'modalidad', 'label' => 'Virtual'],
            ['type' => 'modalidad', 'label' => 'Presencial'],
        ]);
        Schema::table('articulos', fn (Blueprint $table) => $table->string('declaratoria_ia')->nullable());
    }

    public function down(): void
    {
        Schema::table('articulos', fn (Blueprint $table) => $table->dropColumn('declaratoria_ia'));
        Schema::dropIfExists('submission_options');
    }
};
