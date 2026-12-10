<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PeriodoArticulo extends Model
{
    use HasFactory, \Illuminate\Database\Eloquent\SoftDeletes;

    protected $table = 'periodos_articulos';
    protected $primaryKey = 'id_periodo';
    public static function active()
    {
        $date = now(config('app.operational_timezone'))->toDateString();

        return static::where('fecha_inicio', '<=', $date)->where('fecha_fin', '>=', $date);
    }

    protected $fillable = ['fecha_inicio', 'fecha_fin'];
}
