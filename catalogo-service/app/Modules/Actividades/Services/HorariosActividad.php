<?php

namespace App\Modules\Actividades\Services;

use App\Modules\Actividades\Models\Actividad;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use stdClass;

class HorariosActividad
{
    public const array DIAS = ['lunes', 'martes', 'miercoles', 'jueves', 'viernes', 'sabado', 'domingo'];

    public function validar(mixed $entrada): array
    {
        if ($entrada instanceof stdClass) {
            $entrada = get_object_vars($entrada);
        }
        if (! is_array($entrada) || array_diff(array_keys($entrada), self::DIAS) !== []) {
            $this->error('horarios');
        }
        $resultado = [];
        foreach ($entrada as $dia => $horas) {
            if ($horas instanceof stdClass) {
                $horas = get_object_vars($horas);
            }
            if ($horas === null || $horas === []) {
                continue;
            }
            if (! is_array($horas) || array_diff(array_keys($horas), ['abre', 'cierra']) !== []) {
                $this->error('horarios.'.$dia);
            }
            $abre = $horas['abre'] ?? null;
            $cierra = $horas['cierra'] ?? null;
            if (($abre === '' || $abre === null) && ($cierra === '' || $cierra === null)) {
                continue;
            }
            foreach (['abre' => $abre, 'cierra' => $cierra] as $campo => $hora) {
                if (! is_string($hora) || preg_match('/\A(?:[01][0-9]|2[0-3]):[0-5][0-9]\z/D', $hora) !== 1) {
                    $this->error('horarios.'.$dia.'.'.$campo);
                }
            }
            if ($cierra <= $abre) {
                $this->error('horarios.'.$dia.'.cierra');
            }
            $resultado[$dia] = ['abre' => $abre, 'cierra' => $cierra];
        }

        return $resultado;
    }

    public function guardar(Actividad $actividad, array $horarios): void
    {
        DB::connection('pgsql')->table('horarios')->where('actividad_id', $actividad->id)->delete();
        foreach ($horarios as $dia => $horas) {
            DB::connection('pgsql')->table('horarios')->insert(['actividad_id' => $actividad->id, 'dia' => $dia, 'hora_inicio' => $horas['abre'].':00', 'hora_fin' => $horas['cierra'].':00', 'created_at' => now(), 'updated_at' => now()]);
        }
        $actividad->forceFill(['horarios_configurados' => true])->save();
        $actividad->horariosPreparados = $horarios;
    }

    public function cargar(iterable $actividades): void
    {
        $grupo = collect($actividades);
        if ($grupo->isEmpty()) {
            return;
        }
        $ids = $grupo->filter(fn ($actividad) => (bool) $actividad->horarios_configurados)->pluck('id');
        if ($ids->isEmpty()) {
            foreach ($grupo as $actividad) {
                $actividad->horariosPreparados = [];
            }

            return;
        }
        $filas = DB::connection('pgsql')->table('horarios')->whereIn('actividad_id', $ids)->get()->groupBy('actividad_id');
        foreach ($grupo as $actividad) {
            $horas = [];
            foreach ($filas->get($actividad->id, collect()) as $fila) {
                $horas[$fila->dia] = ['abre' => substr($fila->hora_inicio, 0, 5), 'cierra' => substr($fila->hora_fin, 0, 5)];
            } $actividad->horariosPreparados = $horas;
        }
    }

    private function error(string $campo): never
    {
        throw ValidationException::withMessages([$campo => 'Indica apertura y cierre en HH:mm; el cierre debe ser posterior a la apertura.']);
    }
}
