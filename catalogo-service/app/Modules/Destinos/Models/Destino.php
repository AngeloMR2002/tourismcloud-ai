<?php

namespace App\Modules\Destinos\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use App\Modules\Atractivos\Models\Atractivo;
use App\Modules\Establecimientos\Models\Establecimiento;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Storage;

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

    /** El endpoint público devuelve el modelo tal cual: la URL de la portada viaja con él. */
    protected $appends = ['portada_url'];

    /** URL pública de la portada, solo si es un archivo propio de la carpeta de destinos. */
    public function getPortadaUrlAttribute(): ?string
    {
        $ruta = $this->imagen_portada;
        if (! is_string($ruta) || preg_match('~\Adestinos/portadas/[A-Za-z0-9_-]+\.(?:jpg|png|webp)\z~D', $ruta) !== 1) {
            return null;
        }
        /** @var FilesystemAdapter $disco */
        $disco = Storage::disk('public');

        return $disco->url($ruta);
    }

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
