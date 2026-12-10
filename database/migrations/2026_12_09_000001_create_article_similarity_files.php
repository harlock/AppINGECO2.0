<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('article_similarity_files', function (Blueprint $table) {
            $table->id();
            $table->foreignId('article_id')->constrained('articulos', 'id_articulo')->cascadeOnDelete();
            $table->string('path');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('article_similarity_files');
    }
};
