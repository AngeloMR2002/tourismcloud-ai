<?php

namespace App\Modules\Valoraciones\Services;

use App\Auth\EmpresaActual;
use App\Auth\IdentidadVerificada;
use App\Modules\Atractivos\Models\Atractivo;
use App\Modules\Establecimientos\Models\Establecimiento;
use App\Modules\Valoraciones\Models\Valoracion;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class EscrituraValoraciones
{
    /** Reglas de validación. Públicas para generar con ellas el contrato OpenAPI. */
    public const array REGLAS = [
        'puntuacion' => ['required', 'integer', 'between:1,5'],
        'comentario' => ['sometimes', 'nullable', 'string', 'max:1000'],
    ];

    public function guardar(IdentidadVerificada $identidad, string $tipo, string $id, array $entrada): Valoracion
    {
        $this->validarId($id);
        if (array_diff(array_keys($entrada), ['puntuacion', 'comentario']) !== []) {
            throw ValidationException::withMessages(['datos' => 'La petición contiene campos no permitidos.']);
        }
        $datos = Validator::make($entrada, self::REGLAS)->validate();
        $comentario = isset($datos['comentario']) ? trim($datos['comentario']) : '';

        return DB::transaction(function () use ($identidad, $tipo, $id, $datos, $comentario): Valoracion {
            $recurso = match ($tipo) {
                'atractivo' => Atractivo::query(),
                'establecimiento' => Establecimiento::query(),
                default => abort(404),
            };
            $recurso->lockForUpdate()->findOrFail($id);
            $valoracion = Valoracion::query()->where('usuario_id', $identidad->identificador)
                ->where('valorable_type', $tipo)->where('valorable_id', $id)->lockForUpdate()->first();
            if ($valoracion === null) {
                $valoracion = new Valoracion(['usuario_id' => $identidad->identificador, 'valorable_type' => $tipo, 'valorable_id' => $id]);
                $valoracion->visita_verificada = false;
            }
            $valoracion->puntuacion = (int) $datos['puntuacion'];
            $valoracion->comentario = $comentario === '' ? null : $comentario;
            $valoracion->save();

            return $valoracion;
        });
    }

    public function eliminar(IdentidadVerificada $identidad, string $id, bool $moderacion = false): void
    {
        $this->validarId($id);
        if ($moderacion) {
            abort_unless($identidad->accion === 'valoraciones.eliminar_terceros', 403);
        }
        DB::transaction(function () use ($identidad, $id, $moderacion): void {
            $valoracion = Valoracion::query()->lockForUpdate()->findOrFail($id);
            abort_unless($moderacion || (string) $valoracion->usuario_id === $identidad->identificador, 403);
            // El administrador de una empresa solo modera reseñas de sus recursos.
            abort_if($moderacion && app(EmpresaActual::class)->id() !== null
                && ! $valoracion->valorable()->withTrashed()->exists(), 404);
            $valoracion->delete();
        });
    }

    private function validarId(string $id): void
    {
        abort_unless(preg_match('/\A[1-9][0-9]{0,18}\z/D', $id) === 1
            && (strlen($id) < 19 || strcmp($id, '9223372036854775807') <= 0), 404);
    }
}
