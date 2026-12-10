<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('resource_documents', function (Blueprint $table) {
            $table->id();
            $table->string('title', 150);
            $table->string('path');
            $table->string('extension', 8);
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        Schema::create('resource_document_roles', function (Blueprint $table) {
            $table->foreignId('document_id')->constrained('resource_documents')->cascadeOnDelete();
            $table->unsignedTinyInteger('role');
            $table->primary(['document_id', 'role']);
            $table->index(['role', 'document_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('resource_document_roles');
        Schema::dropIfExists('resource_documents');
    }
};
