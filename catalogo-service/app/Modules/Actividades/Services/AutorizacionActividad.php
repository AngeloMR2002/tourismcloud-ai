<?php

namespace App\Modules\Actividades\Services;

use App\Auth\IdentidadVerificada;
use App\Modules\Actividades\Models\Actividad;
use App\Modules\Destinos\Models\Destino;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

final class AutorizacionActividad
{
    public function exigirOperadorActivo(IdentidadVerificada $identidad): void
    {
        if ($identidad->rol !== 'operador_turistico'
            || $identidad->estado !== 'activo'
            || $this->identificadorDecimal($identidad->identificador) === null) {
            throw new AuthorizationException('Se requiere un operador turístico activo.');
        }
    }

    /** @return Builder<Actividad> */
    public function consultaDelOperador(IdentidadVerificada $identidad): Builder
    {
        $this->exigirOperadorActivo($identidad);

        return Actividad::query()->whereHas('destino', function (Builder $consulta) use ($identidad): void {
            $consulta->where('destinos.operador_id', $identidad->identificador);
        });
    }

    /**
     * Autoriza lecturas consultando la relación, sin utilizar un destino cargado.
     * No sustituye a autorizarPropiedadConDestino() para escrituras, que requiere
     * modelos recargados y bloqueados por el servicio dentro de su transacción.
     */
    public function autorizarPropiedad(IdentidadVerificada $identidad, Actividad $actividad): void
    {
        $this->exigirOperadorActivo($identidad);

        if (! $actividad->exists || $actividad->trashed()
            || $this->identificadorDecimal($actividad->destino_id) === null) {
            throw new AuthorizationException('No se permite gestionar esta actividad.');
        }

        $esPropia = $actividad->destino()
            ->where('destinos.operador_id', $identidad->identificador)
            ->exists();

        if (! $esPropia) {
            throw new AuthorizationException('No se permite gestionar esta actividad.');
        }
    }

    /**
     * Autoriza sin consultas ni bloqueos adicionales. Para escrituras, el servicio
     * debe recargar y bloquear la actividad y su destino actual dentro de la misma
     * transacción de negocio antes de llamar a este método.
     */
    public function autorizarPropiedadConDestino(
        IdentidadVerificada $identidad,
        Actividad $actividad,
        Destino $destinoActual,
    ): void {
        $this->exigirOperadorActivo($identidad);

        $destinoActividadId = $this->identificadorDecimal($actividad->destino_id);
        $destinoActualId = $this->identificadorDecimal($destinoActual->getKey());
        $propietarioId = $this->identificadorDecimal($destinoActual->operador_id);

        if (! $actividad->exists || $actividad->trashed() || ! $destinoActual->exists
            || $destinoActividadId === null || $destinoActualId === null
            || $destinoActividadId !== $destinoActualId
            || $propietarioId === null || $propietarioId !== $identidad->identificador) {
            throw new AuthorizationException('No se permite gestionar esta actividad.');
        }
    }

    /**
     * El servicio debe entregar destinos persistidos, recargados y, para una
     * escritura, bloqueados junto con la actividad actual en su transacción.
     * Se permite conservar un destino inactivo, nunca cambiar a otro inactivo.
     * Si se proporciona el destino actual bloqueado, la autorización no consulta
     * la relación; sin él, se conserva la comprobación de propiedad de lectura.
     */
    public function validarDestinoSeleccionable(
        IdentidadVerificada $identidad,
        Destino $destino,
        ?Actividad $actual = null,
        ?Destino $destinoActual = null,
    ): void {
        if ($actual === null && $destinoActual !== null) {
            throw new InvalidArgumentException('No se puede indicar un destino actual sin una actividad.');
        }

        $this->exigirOperadorActivo($identidad);

        $destinoId = $this->identificadorDecimal($destino->getKey());
        $propietarioId = $this->identificadorDecimal($destino->operador_id);

        if (! $destino->exists || $destinoId === null
            || $propietarioId === null || $propietarioId !== $identidad->identificador) {
            throw new AuthorizationException('No se permite utilizar este destino.');
        }

        if ($actual !== null) {
            if ($destinoActual !== null) {
                $this->autorizarPropiedadConDestino($identidad, $actual, $destinoActual);
            } else {
                $this->autorizarPropiedad($identidad, $actual);
            }
        }

        $conservaDestinoActual = $actual !== null
            && $this->identificadorDecimal($actual->destino_id) === $destinoId;

        if ($destino->estado !== 'activo'
            && ! ($destino->estado === 'inactivo' && $conservaDestinoActual)) {
            throw ValidationException::withMessages([
                'destino_id' => 'El destino seleccionado debe estar activo.',
            ]);
        }
    }

    /**
     * Acepta enteros PHP y cadenas decimales positivas dentro del rango BIGINT.
     * No convierte cadenas a int ni acepta flotantes, signos o ceros iniciales.
     */
    private function identificadorDecimal(mixed $valor): ?string
    {
        if (is_int($valor)) {
            $valor = (string) $valor;
        }

        if (! is_string($valor) || preg_match('/\A[1-9][0-9]{0,18}\z/D', $valor) !== 1) {
            return null;
        }

        if (strlen($valor) === 19 && strcmp($valor, '9223372036854775807') > 0) {
            return null;
        }

        return $valor;
    }
}
