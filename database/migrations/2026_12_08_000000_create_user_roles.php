<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('user_roles', function (Blueprint $table) {
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('role');
            $table->unsignedBigInteger('mesa_id')->nullable();
            $table->foreign('mesa_id')->references('id_mesa')->on('mesas')->nullOnDelete();
            $table->primary(['user_id', 'role']);
            $table->index(['role', 'mesa_id']);
        });

        Schema::create('user_role_changes', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->json('before');
            $table->json('after');
            $table->timestamp('created_at');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->unsignedBigInteger('merged_into')->nullable();
        });

        DB::table('users')->select('id', 'user_type', 'id_mesa')->chunkById(500, function ($users) {
            DB::table('user_roles')->insert($users->map(fn ($user) => [
                'user_id' => $user->id,
                'role' => $user->user_type,
                'mesa_id' => in_array((int) $user->user_type, [2, 4], true) ? $user->id_mesa : null,
            ])->all());
        });
    }

    public function down(): void
    {
        throw new RuntimeException('Restaure el respaldo previo a la migración para revertir cuentas y perfiles.');
    }
};
