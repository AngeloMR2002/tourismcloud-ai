<?php

namespace App\Modules\Destinos\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use App\Modules\Atractivos\Models\Atractivo;
use App\Modules\Establecimientos\Models\Establecimiento;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Destino extends Model
{
    use HasFactory, PerteneceAEmpresa;

    protected $table = 'destinos';

    protected $fillable = [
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
