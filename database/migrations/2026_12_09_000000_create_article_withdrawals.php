<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('article_withdrawals', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('article_id');
            $table->unsignedBigInteger('author_id');
            $table->unsignedBigInteger('admin_id')->nullable();
            $table->string('reason', 500);
            $table->string('decision', 16)->nullable();
            $table->string('decision_reason', 500)->nullable();
            $table->timestamps();
            $table->index(['article_id', 'decision']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('article_withdrawals');
    }
};
