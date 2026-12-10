<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Articulo extends Model
{
    use HasFactory;

    protected $primaryKey = "id_articulo";

    protected $fillable = [
        'revista',
        'titulo',
        'estado',
        'modalidad',
        'archivo',
        'archivo_plagio',
        'declaratoria_ia',
        'id_mesa',
        'id_periodo',
        'id_user',
        'id_autor',
        'carta_aceptacion',
        'fecha_reenvio',
        'archivo_evaluacion',
    ];

    public const WITHDRAWN = 6;
    public const FILE_CORRECTION = 7;

    public const STATUSES = [
        0 => 'Recibido',
        4 => 'Asignado',
        3 => 'En revisión',
        5 => 'Cambios solicitados',
        1 => 'Aceptado',
        2 => 'Rechazado',
        self::WITHDRAWN => 'Retirado',
        self::FILE_CORRECTION => 'Por corregir archivos',
    ];

    public function latestWithdrawal(): ?object
    {
        return \Illuminate\Support\Facades\DB::table('article_withdrawals')
            ->where('article_id', $this->id_articulo)->latest('id')->first();
    }

    public function supplementalSimilarityIds()
    {
        $seen = [];
        $primary = \App\Support\ExpedienteFiles::path($this->archivo_plagio);
        if ($primary) {
            $hash = hash_file('sha256', $primary);
            if ($hash !== false) {
                $seen[$hash] = true;
            }
        }

        return \Illuminate\Support\Facades\DB::table('article_similarity_files')
            ->where('article_id', $this->id_articulo)->orderBy('id')->get(['id', 'path'])
            ->filter(function ($report) use (&$seen) {
                $file = \App\Support\ExpedienteFiles::path($report->path);
                $hash = $file ? hash_file('sha256', $file) : false;
                if ($hash === false) {
                    return true;
                }
                if (isset($seen[$hash])) {
                    return false;
                }
                $seen[$hash] = true;

                return true;
            })->pluck('id');
    }

    public function derechos()
    {
        return $this->hasMany(ArchivosDerechos::class, 'id_articulo');
    }

    public function ultimaCarta()
    {
        return $this->hasOne(ArchivosDerechos::class, 'id_articulo')->latestOfMany('id_derecho');
    }

    public function pago()
    {
        return $this->hasOne(ComprobantePago::class, 'id_articulo')->latestOfMany('id_comprobante');
    }

    public function reviewAssignments()
    {
        return $this->hasMany(AsignaRevisores::class, 'id_articulo');
    }

    public function daysWithoutChanges(): ?int
    {
        return $this->updated_at ? (int) $this->updated_at->diffInDays(now()) : null;
    }

    public function scopeInProcess($query)
    {
        return $query->where(fn ($articles) => $articles
            ->whereNull('articulos.estado')->orWhere('articulos.estado', '!=', self::WITHDRAWN));
    }

    public function scopeAssignedToReviewer($query, User $user)
    {
        return $query->inProcess()->where('id_mesa', $user->mesaForRole(UserRole::REVIEWER))
            ->whereNotNull('id_mesa')
            ->whereIn('id_articulo', AsignaRevisores::where('id_user', $user->id)->select('id_articulo'))
            ->where(fn ($articles) => $articles->whereNull('id_user')->orWhere('id_user', '!=', $user->id));
    }

    public function scopePendingReview($query)
    {
        return $query->where(function ($pending) {
            $pending->whereIn('estado', [3, 4])->orWhere(function ($accepted) {
                $accepted->where('estado', 1)->whereHas('ultimaCarta', fn ($rights) => $rights->where('estado', 3));
            });
        });
    }

    public function canBeReviewedBy(User $user): bool
    {
        $mesa = $user->mesaForRole(UserRole::REVIEWER);

        return $user->activeRole() === UserRole::REVIEWER
            && $mesa !== null
            && (int) $this->id_mesa === $mesa
            && (int) $this->id_user !== (int) $user->id
            && AsignaRevisores::where('id_articulo', $this->id_articulo)->where('id_user', $user->id)->exists();
    }

    public function canBeViewedBy(User $user): bool
    {
        return match ($user->activeRole()) {
            UserRole::ADMIN => true,
            UserRole::AUTHOR => (int) $this->id_user === (int) $user->id,
            UserRole::REVIEWER => $this->canBeReviewedBy($user),
            UserRole::LEADER => $this->id_mesa !== null
                && (int) $this->id_mesa === $user->mesaForRole(UserRole::LEADER),
            default => false,
        };
    }

    public function mesas()
    {
        return $this->hasOne('App\Models\Mesa', 'id_mesa', 'id_mesa')->withTrashed();
    }

    public function autorCorrespondencia()
    {
        return $this->belongsTo('App\Models\AutoresCorrespondencia', 'id_autor', 'id_autor');
    }
}