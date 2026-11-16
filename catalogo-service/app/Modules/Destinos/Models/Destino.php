<?php

namespace App\Modules\Destinos\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use App\Modules\Atractivos\Models\Atractivo;
use App\Modules\Establecimientos\Models\Establecimiento;

class Destino extends Model
{
    use HasFactory;

    protected $table = 'destinos';

    protected $fillable = [
        'organizacion_id',
        'operador_id',
        'nombre',
        'descripcion',
        'pais',
        'region',
        'ciudad',
        'latitud',
        'longitud',
        'estado',
    ];

    // --- RELACIONES ---

    // Un destino tiene muchos atractivos
    public function atractivos()
    {
        return $this->hasMany(Atractivo::class, 'destino_id');
    }

    // Un destino tiene muchos establecimientos
    public function establecimientos()
    {
        return $this->hasMany(Establecimiento::class, 'destino_id');
    }
}

