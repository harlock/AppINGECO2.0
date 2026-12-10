<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Models\UserRole;
use DomainException;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class MergeUserAccounts extends Command
{
    protected $signature = 'usuarios:consolidar
        {principal : ID de la cuenta que conservará el acceso}
        {secundaria : ID de la cuenta de la misma persona que se archivará}
        {--apply : Aplicar la consolidación después de confirmar la identidad}';

    protected $description = 'Revisa o consolida dos cuentas de la misma persona';

    private const REFERENCES = [
        'articulos',
        'asigna_revisores',
        'comprobante_pagos',
    ];

    public function handle(): int
    {
        $principal = filter_var($this->argument('principal'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $secondary = filter_var($this->argument('secundaria'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (!$principal || !$secondary || $principal === $secondary) {
            $this->error('Indica dos identificadores de cuenta distintos.');

            return self::FAILURE;
        }

        try {
            $applied = DB::transaction(function () use ($principal, $secondary) {
                return $this->merge($principal, $secondary);
            }, 3);
        } catch (DomainException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->info($applied ? 'Consolidación aplicada.' : 'Vista previa. Usa --apply tras confirmar la identidad.');

        return self::SUCCESS;
    }

    private function merge(int $principal, int $secondary): bool
    {
        $users = User::whereKey([$principal, $secondary])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        $target = $users->get($principal);
        $source = $users->get($secondary);
        if (!$target || !$source || $target->merged_into || !$target->hasVerifiedEmail()) {
            throw new DomainException('La cuenta principal debe estar activa y tener un correo verificado.');
        }
        if ($source->merged_into) {
            if ((int) $source->merged_into === $principal) {
                return true;
            }

            throw new DomainException('La cuenta secundaria ya fue consolidada en otra cuenta.');
        }

        $targetRoles = $target->roles()->pluck('mesa_id', 'role')->all();
        $sourceRoles = $source->roles()->pluck('mesa_id', 'role')->all();
        $roles = $targetRoles;
        foreach ($sourceRoles as $role => $mesa) {
            if (isset($roles[$role], $mesa) && (int) $roles[$role] !== (int) $mesa) {
                throw new DomainException('Las cuentas tienen mesas distintas para ' . (UserRole::LABELS[$role] ?? $role) . '. Resuelve la asignación antes de consolidarlas.');
            }

            $roles[$role] = $roles[$role] ?? $mesa;
        }

        $duplicates = DB::table('asigna_revisores')->where('id_user', $source->id)
            ->whereIn('id_articulo', DB::table('asigna_revisores')->where('id_user', $target->id)->select('id_articulo'))
            ->exists();
        if ($duplicates) {
            throw new DomainException('Ambas cuentas tienen una asignación para el mismo artículo. Resuelve la asignación duplicada antes de consolidarlas.');
        }

        $this->line("Principal: {$target->id} ({$target->email})");
        $this->line("Secundaria: {$source->id} ({$source->email})");
        $this->line('Perfiles resultantes: ' . implode(', ', array_intersect_key(UserRole::LABELS, $roles)));
        foreach (self::REFERENCES as $table) {
            $this->line($table . ': ' . DB::table($table)->where('id_user', $source->id)->count());
        }

        if (!$this->option('apply')) {
            return false;
        }

        // Bloquea el acceso antes de reasignar los datos en la misma transacción.
        $source->forceFill(['merged_into' => $target->id, 'remember_token' => null])->save();
        $source->tokens()->delete();
        foreach (array_unique([config('auth.passwords.users.table'), 'password_resets']) as $table) {
            if ($table && Schema::hasTable($table)) {
                DB::table($table)->where('email', $source->email)->delete();
            }
        }

        foreach (self::REFERENCES as $table) {
            DB::table($table)->where('id_user', $source->id)->update(['id_user' => $target->id]);
        }

        $assignments = [];
        foreach ($roles as $role => $mesa) {
            $assignments[] = ['user_id' => $target->id, 'role' => $role, 'mesa_id' => $mesa];
        }
        if ($assignments) {
            UserRole::upsert($assignments, ['user_id', 'role'], ['mesa_id']);
        }
        $source->roles()->delete();
        UserRole::recordChange($target->id, null, $targetRoles, $roles);
        UserRole::recordChange($source->id, null, $sourceRoles, []);

        return true;
    }
}
