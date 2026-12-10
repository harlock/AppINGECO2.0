<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class UserRole extends Model
{
    public $timestamps = false;

    public const ADMIN = 1;
    public const REVIEWER = 2;
    public const AUTHOR = 3;
    public const LEADER = 4;
    public const ACCOUNTANT = 5;

    public const LABELS = [
        self::ADMIN => 'Administrador',
        self::REVIEWER => 'Árbitro',
        self::AUTHOR => 'Autor',
        self::LEADER => 'Líder de mesa',
        self::ACCOUNTANT => 'Contabilidad',
    ];

    public function mesa()
    {
        return $this->belongsTo(Mesa::class, 'mesa_id', 'id_mesa');
    }

    public static function recordChange(int $userId, ?int $actorId, array $before, array $after): void
    {
        DB::table('user_role_changes')->insert([
            'user_id' => $userId,
            'actor_id' => $actorId,
            'before' => json_encode($before, JSON_THROW_ON_ERROR),
            'after' => json_encode($after, JSON_THROW_ON_ERROR),
            'created_at' => now(),
        ]);
    }
}
