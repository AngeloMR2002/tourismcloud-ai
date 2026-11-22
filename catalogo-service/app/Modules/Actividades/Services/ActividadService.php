<?php

namespace App\Modules\Actividades\Services;

use App\Auth\IdentidadVerificada;
use App\Modules\Actividades\Models\Actividad;
use App\Modules\Atractivos\Models\CategoriaInteres;
use App\Modules\Destinos\Models\Destino;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\UploadedFile;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use LogicException;
use RuntimeException;
use Throwable;

class ActividadService
{
    public const int CONFLICTO_DESTINO_CONCURRENTE = 3001;

    public function __construct(private readonly AutorizacionActividad $autorizacion) {}

    /**
     * @param  array<string, mixed>  $filtros
     */
    public function listarCatalogo(array $filtros = [], int $porPagina = 12): LengthAwarePaginator
    {
        $consulta = $this->consultaCatalogo();

        $this->aplicarFiltros($consulta, $filtros);

        return $consulta
            ->orderBy('nombre')
            ->orderBy('id')
            ->paginate($porPagina)
            ->withQueryString();
    }

    public function obtenerDelCatalogo(int $id): Actividad
    {
        return $this->consultaCatalogo()->findOrFail($id);
    }

    private function consultaCatalogo(): Builder
    {
        return Actividad::query()
            ->with(['destino', 'categorias:id,nombre'])
            ->activas()
            ->whereHas('destino', function (Builder $consulta): void {
                $consulta->where('estado', 'activo');
            });
    }

    /**
     * @param  array{buscar?: string, destino_id?: int, estado?: string}  $filtros
     */
    public function listarDelOperador(IdentidadVerificada $identidad, array $filtros = [], int $porPagina = 15): LengthAwarePaginator
    {
        $consulta = $this->autorizacion->consultaDelOperador($identidad)
            ->with('destino');

        $this->aplicarFiltros($consulta, $filtros);

        if (! empty($filtros['estado'])) {
            $consulta->where('estado', $filtros['estado']);
        }

        return $consulta
            ->latest('updated_at')
            ->paginate($porPagina)
            ->withQueryString();
    }

    /**
     * Si existe una transacción exterior sobre pgsql, el resultado no es
     * definitivo hasta el commit de esa transacción. No realiza operaciones de archivos.
     *
     * @param  array<string, mixed>  $datos
     */
    public function crear(IdentidadVerificada $identidad, array $datos): Actividad
    {
        $this->autorizacion->exigirOperadorActivo($identidad);
        $datos = $this->validarDatosCreacion($datos);

        return DB::connection('pgsql')->transaction(function () use ($identidad, $datos): Actividad {
            $destino = Destino::on('pgsql')
                ->where('id', $datos['destino_id'])
                ->lockForUpdate()
                ->first();

            if ($destino === null) {
                throw ValidationException::withMessages([
                    'destino_id' => 'El destino seleccionado no existe.',
                ]);
            }

            $this->autorizacion->validarDestinoSeleccionable($identidad, $destino);
            $categorias = $datos['categorias'];

            if ($categorias !== []) {
                $categoriasExistentes = CategoriaInteres::on('pgsql')
                    ->whereIn('id', $categorias)
                    ->orderBy('id')
                    ->sharedLock()
                    ->get(['id']);

                if ($categoriasExistentes->count() !== count($categorias)) {
                    throw ValidationException::withMessages([
                        'categorias' => 'Una o más categorías seleccionadas no existen.',
                    ]);
                }
            }

            $horarios = $datos['horarios'] ?? null;
            unset($datos['categorias'], $datos['horarios']);
            $datos['imagen_portada'] = null;

            $actividad = Actividad::on('pgsql')->create($datos);

            if (! $actividad->exists || $actividad->getKey() === null) {
                throw new LogicException('No se pudo completar la creación de la actividad.');
            }

            $actividad->categorias()->sync($categorias);
            if ($horarios !== null) {
                app(HorariosActividad::class)->guardar($actividad, $horarios);
            }
            $actividad->setRelation('destino', $destino);

            return $actividad;
        });
    }

    /**
     * Valida exclusivamente datos de negocio, sin consultar la base de datos.
     *
     * @param  array<string, mixed>  $datos
     * @return array<string, mixed>
     */
    private function validarDatosCreacion(array $datos): array
    {
        $permitidos = [
            'destino_id', 'nombre', 'costo', 'estado', 'descripcion',
            'duracion_estimada_min', 'latitud', 'longitud', 'categorias', 'horarios',
        ];

        if (array_diff(array_keys($datos), $permitidos) !== []) {
            throw ValidationException::withMessages([
                'datos' => 'La creación contiene campos no permitidos.',
            ]);
        }

        $datos['destino_id'] = $this->validarIdentificadorCreacion($datos['destino_id'] ?? null, 'destino_id');
        $categorias = $datos['categorias'] ?? [];

        if (! is_array($categorias) || ! array_is_list($categorias)) {
            throw ValidationException::withMessages([
                'categorias' => 'Las categorías deben ser una lista de identificadores.',
            ]);
        }

        foreach ($categorias as $indice => $categoria) {
            $categorias[$indice] = $this->validarIdentificadorCreacion($categoria, 'categorias.'.$indice);
        }

        if (count(array_unique($categorias, SORT_STRING)) !== count($categorias)) {
            throw ValidationException::withMessages([
                'categorias' => 'Las categorías no deben contener identificadores duplicados.',
            ]);
        }

        $datos['categorias'] = $categorias;

        foreach (['descripcion', 'duracion_estimada_min'] as $campo) {
            if (array_key_exists($campo, $datos) && $datos[$campo] === '') {
                $datos[$campo] = null;
            }
        }

        $this->validarCoordenadasCreacion($datos);
        $datos['costo'] = $this->validarCostoCreacion($datos['costo'] ?? null);

        foreach (['duracion_estimada_min', 'latitud', 'longitud'] as $campo) {
            if (array_key_exists($campo, $datos) && $datos[$campo] !== null) {
                $this->validarNumeroCreacion($datos[$campo], $campo);
            }
        }

        if (array_key_exists('horarios', $datos)) {
            $datos['horarios'] = app(HorariosActividad::class)->validar($datos['horarios']);
        }

        return Validator::make($datos, [
            'destino_id' => ['required', 'string'],
            'nombre' => ['required', 'string', 'max:150'],
            'descripcion' => ['nullable', 'string', 'max:5000'],
            'costo' => ['required', 'string', 'numeric', 'min:0', 'max:99999999.99'],
            'duracion_estimada_min' => ['nullable', 'integer', 'min:1', 'max:14400'],
            'latitud' => ['nullable', 'required_with:longitud', 'numeric', 'between:-90,90'],
            'longitud' => ['nullable', 'required_with:latitud', 'numeric', 'between:-180,180'],
            'estado' => ['required', Rule::in(['activo', 'inactivo'])],
            'horarios' => ['sometimes', 'array'],
            'categorias' => ['array'],
            'categorias.*' => ['string'],
        ])->validate();
    }

    /** Normaliza importes compatibles con DECIMAL(10,2) sin redondeos ni floats. */
    private function validarCostoCreacion(mixed $valor): string
    {
        if (is_int($valor)) {
            $valor = (string) $valor;
        }

        if (! is_string($valor)
            || preg_match('/\A(?:0|[1-9][0-9]{0,7})(?:\.[0-9]{1,2})?\z/D', $valor) !== 1) {
            throw ValidationException::withMessages([
                'costo' => 'El costo debe ser un entero o una cadena decimal entre 0 y 99999999.99, con hasta dos decimales.',
            ]);
        }

        [$entero, $decimales] = array_pad(explode('.', $valor, 2), 2, '');

        return $entero.'.'.str_pad($decimales, 2, '0', STR_PAD_RIGHT);
    }

    /** @param array<string, mixed> $datos */
    private function validarCoordenadasCreacion(array $datos): void
    {
        $tieneLatitud = array_key_exists('latitud', $datos);
        $tieneLongitud = array_key_exists('longitud', $datos);

        if ($tieneLatitud !== $tieneLongitud
            || ($tieneLatitud && (($datos['latitud'] === null) !== ($datos['longitud'] === null)))) {
            throw ValidationException::withMessages([
                'latitud' => 'La latitud y la longitud deben proporcionarse juntas o ser ambas null.',
                'longitud' => 'La latitud y la longitud deben proporcionarse juntas o ser ambas null.',
            ]);
        }
    }

    /**
     * Comprueba tipos y finitud sin modificar el valor original. La conversión
     * temporal solo detecta desbordamientos numéricos; nunca se aplica a IDs.
     */
    private function validarNumeroCreacion(mixed $valor, string $campo): void
    {
        if ((! is_int($valor) && ! is_float($valor) && ! is_string($valor))
            || ! is_numeric($valor) || ! is_finite((float) $valor)) {
            throw ValidationException::withMessages([
                $campo => 'El valor debe ser un número finito.',
            ]);
        }
    }

    private function validarIdentificadorCreacion(mixed $valor, string $campo): string
    {
        if (is_int($valor)) {
            $valor = (string) $valor;
        }

        if (! is_string($valor)
            || preg_match('/\A[1-9][0-9]{0,18}\z/D', $valor) !== 1
            || (strlen($valor) === 19 && strcmp($valor, '9223372036854775807') > 0)) {
            throw ValidationException::withMessages([
                $campo => 'El identificador debe ser un entero positivo dentro del rango BIGINT.',
            ]);
        }

        return $valor;
    }

    /**
     * Requiere una transacción propia. Bloquea destinos, actividad y categorías
     * en ese orden, sin reintentos ni operaciones de archivos.
     *
     * @param  array<string, mixed>  $datos
     */
    public function actualizar(
        IdentidadVerificada $identidad,
        Actividad $actividad,
        array $datos,
    ): Actividad {
        $this->autorizacion->exigirOperadorActivo($identidad);
        $actividadId = $this->validarIdentificadorCreacion($actividad->getKey(), 'actividad_id');
        $datos = $this->validarDatosActualizacion($datos);
        $conexion = DB::connection('pgsql');

        if ($conexion->transactionLevel() !== 0) {
            throw new LogicException('La actualización requiere una transacción propia sobre pgsql.');
        }

        $preliminar = Actividad::on('pgsql')
            ->useWritePdo()
            ->where('id', $actividadId)
            ->first(['destino_id']);

        if ($preliminar === null) {
            throw (new ModelNotFoundException)->setModel(Actividad::class, [$actividadId]);
        }

        $destinoPreliminarId = $this->validarIdentificadorCreacion($preliminar->destino_id, 'destino_id');
        $destinoSeleccionadoId = $datos['destino_id'] ?? $destinoPreliminarId;
        $destinoIds = $this->ordenarIdentificadoresActualizacion([$destinoPreliminarId, $destinoSeleccionadoId]);

        return $conexion->transaction(function () use (
            $identidad,
            $actividadId,
            $destinoPreliminarId,
            $destinoSeleccionadoId,
            $destinoIds,
            $datos,
        ): Actividad {
            $destinos = [];

            foreach ($destinoIds as $destinoId) {
                $destinos['id:'.$destinoId] = Destino::on('pgsql')
                    ->where('id', $destinoId)
                    ->lockForUpdate()
                    ->first();
            }

            $actual = Actividad::on('pgsql')
                ->withTrashed()
                ->where('id', $actividadId)
                ->lockForUpdate()
                ->first();

            if ($actual === null || $actual->trashed()) {
                throw (new ModelNotFoundException)->setModel(Actividad::class, [$actividadId]);
            }

            $destinoActualId = $this->validarIdentificadorCreacion($actual->destino_id, 'destino_id');

            if ($destinoActualId !== $destinoPreliminarId) {
                throw new RuntimeException(
                    'La actividad cambió de destino durante la actualización.',
                    self::CONFLICTO_DESTINO_CONCURRENTE,
                );
            }

            $destinoActual = $destinos['id:'.$destinoActualId];

            if ($destinoActual === null) {
                throw new LogicException('Integridad inválida: el destino actual de la actividad no existe.');
            }

            $this->autorizacion->autorizarPropiedadConDestino($identidad, $actual, $destinoActual);
            $destinoSeleccionado = $destinos['id:'.$destinoSeleccionadoId];

            if ($destinoSeleccionado === null) {
                throw ValidationException::withMessages([
                    'destino_id' => 'El destino seleccionado no existe.',
                ]);
            }

            $this->autorizacion->validarDestinoSeleccionable(
                $identidad,
                $destinoSeleccionado,
                $actual,
                $destinoActual,
            );

            $categorias = $datos['categorias'];

            foreach ($this->ordenarIdentificadoresActualizacion($categorias) as $categoriaId) {
                $categoria = CategoriaInteres::on('pgsql')
                    ->where('id', $categoriaId)
                    ->sharedLock()
                    ->first(['id']);

                if ($categoria === null) {
                    throw ValidationException::withMessages([
                        'categorias' => 'Una o más categorías seleccionadas no existen.',
                    ]);
                }
            }

            $horarios = $datos['horarios'] ?? null;
            unset($datos['categorias'], $datos['horarios']);
            if ($actual->update($datos) !== true) {
                throw new LogicException('No se pudo completar la actualización de la actividad.');
            }

            $actual->categorias()->sync($categorias);
            if ($horarios !== null) {
                app(HorariosActividad::class)->guardar($actual, $horarios);
            }
            $actual->setRelation('destino', $destinoSeleccionado);

            return $actual;
        });
    }

    /**
     * Valida solo los atributos escalares enviados. Las categorías omitidas o
     * null se normalizan a [], conservando el reemplazo completo original.
     *
     * @param  array<string, mixed>  $datos
     * @return array<string, mixed>
     */
    private function validarDatosActualizacion(array $datos): array
    {
        $permitidos = [
            'destino_id', 'nombre', 'costo', 'estado', 'descripcion',
            'duracion_estimada_min', 'latitud', 'longitud', 'categorias', 'horarios',
        ];

        if (array_diff(array_keys($datos), $permitidos) !== []) {
            throw ValidationException::withMessages([
                'datos' => 'La actualización contiene campos no permitidos.',
            ]);
        }

        if (array_key_exists('destino_id', $datos)) {
            $datos['destino_id'] = $this->validarIdentificadorCreacion($datos['destino_id'], 'destino_id');
        }

        if (array_key_exists('costo', $datos)) {
            $datos['costo'] = $this->validarCostoCreacion($datos['costo']);
        }

        $categorias = $datos['categorias'] ?? [];

        if (! is_array($categorias) || ! array_is_list($categorias)) {
            throw ValidationException::withMessages([
                'categorias' => 'Las categorías deben ser una lista de identificadores.',
            ]);
        }

        foreach ($categorias as $indice => $categoria) {
            $categorias[$indice] = $this->validarIdentificadorCreacion($categoria, 'categorias.'.$indice);
        }

        if (count(array_unique($categorias, SORT_STRING)) !== count($categorias)) {
            throw ValidationException::withMessages([
                'categorias' => 'Las categorías no deben contener identificadores duplicados.',
            ]);
        }

        $datos['categorias'] = $categorias;

        foreach (['descripcion', 'duracion_estimada_min'] as $campo) {
            if (array_key_exists($campo, $datos) && $datos[$campo] === '') {
                $datos[$campo] = null;
            }
        }

        $this->validarCoordenadasCreacion($datos);

        foreach (['duracion_estimada_min', 'latitud', 'longitud'] as $campo) {
            if (array_key_exists($campo, $datos) && $datos[$campo] !== null) {
                $this->validarNumeroCreacion($datos[$campo], $campo);
            }
        }

        if (array_key_exists('horarios', $datos)) {
            $datos['horarios'] = app(HorariosActividad::class)->validar($datos['horarios']);
        }

        return Validator::make($datos, [
            'destino_id' => ['sometimes', 'required', 'string'],
            'nombre' => ['sometimes', 'required', 'string', 'max:150'],
            'descripcion' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'costo' => ['sometimes', 'required', 'string', 'numeric', 'min:0', 'max:99999999.99'],
            'duracion_estimada_min' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:14400'],
            'latitud' => ['sometimes', 'nullable', 'numeric', 'between:-90,90'],
            'longitud' => ['sometimes', 'nullable', 'numeric', 'between:-180,180'],
            'estado' => ['sometimes', 'required', Rule::in(['activo', 'inactivo'])],
            'horarios' => ['sometimes', 'array'],
            'categorias' => ['array'],
            'categorias.*' => ['string'],
        ])->validate();
    }

    /**
     * Los IDs ya deben estar normalizados y validados como BIGINT positivos.
     *
     * @param  list<string>  $identificadores
     * @return list<string>
     */
    private function ordenarIdentificadoresActualizacion(array $identificadores): array
    {
        $identificadores = array_values(array_unique($identificadores, SORT_STRING));

        usort($identificadores, static function (string $a, string $b): int {
            return (strlen($a) <=> strlen($b)) ?: strcmp($a, $b);
        });

        return $identificadores;
    }

    public function eliminar(
        IdentidadVerificada $identidad,
        Actividad $actividad,
    ): void {
        $this->autorizacion->exigirOperadorActivo($identidad);
        $actividadId = $this->validarIdentificadorCreacion($actividad->getKey(), 'actividad_id');
        $conexion = DB::connection('pgsql');

        if ($conexion->transactionLevel() !== 0) {
            throw new LogicException('La eliminación requiere una transacción propia sobre pgsql.');
        }

        $preliminar = Actividad::on('pgsql')
            ->useWritePdo()
            ->where('id', $actividadId)
            ->first(['destino_id']);

        if ($preliminar === null) {
            throw (new ModelNotFoundException)->setModel(Actividad::class, [$actividadId]);
        }

        $destinoPreliminarId = $this->validarIdentificadorCreacion($preliminar->destino_id, 'destino_id');

        $conexion->transaction(function () use ($identidad, $actividadId, $destinoPreliminarId): void {
            $destinoActual = Destino::on('pgsql')
                ->where('id', $destinoPreliminarId)
                ->lockForUpdate()
                ->first();

            $actual = Actividad::on('pgsql')
                ->withTrashed()
                ->where('id', $actividadId)
                ->lockForUpdate()
                ->first();

            if ($actual === null || $actual->trashed()) {
                throw (new ModelNotFoundException)->setModel(Actividad::class, [$actividadId]);
            }

            $destinoActualId = $this->validarIdentificadorCreacion($actual->destino_id, 'destino_id');

            if ($destinoActualId !== $destinoPreliminarId) {
                throw new RuntimeException(
                    'La actividad cambió de destino durante la eliminación.',
                    self::CONFLICTO_DESTINO_CONCURRENTE,
                );
            }

            if ($destinoActual === null) {
                throw new LogicException('Integridad inválida: el destino actual de la actividad no existe.');
            }

            $this->autorizacion->autorizarPropiedadConDestino($identidad, $actual, $destinoActual);

            if ($actual->delete() !== true) {
                throw new LogicException('No se pudo completar la eliminación lógica de la actividad.');
            }
        });
    }

    public function toggleEstado(
        IdentidadVerificada $identidad,
        Actividad $actividad,
    ): Actividad {
        $this->autorizacion->exigirOperadorActivo($identidad);
        $actividadId = $this->validarIdentificadorCreacion($actividad->getKey(), 'actividad_id');
        $conexion = DB::connection('pgsql');

        if ($conexion->transactionLevel() !== 0) {
            throw new LogicException('El cambio de estado requiere una transacción propia sobre pgsql.');
        }

        $preliminar = Actividad::on('pgsql')
            ->useWritePdo()
            ->where('id', $actividadId)
            ->first(['destino_id']);

        if ($preliminar === null) {
            throw (new ModelNotFoundException)->setModel(Actividad::class, [$actividadId]);
        }

        $destinoPreliminarId = $this->validarIdentificadorCreacion($preliminar->destino_id, 'destino_id');

        return $conexion->transaction(function () use ($identidad, $actividadId, $destinoPreliminarId): Actividad {
            $destinoActual = Destino::on('pgsql')
                ->where('id', $destinoPreliminarId)
                ->lockForUpdate()
                ->first();

            $actual = Actividad::on('pgsql')
                ->withTrashed()
                ->where('id', $actividadId)
                ->lockForUpdate()
                ->first();

            if ($actual === null || $actual->trashed()) {
                throw (new ModelNotFoundException)->setModel(Actividad::class, [$actividadId]);
            }

            $destinoActualId = $this->validarIdentificadorCreacion($actual->destino_id, 'destino_id');

            if ($destinoActualId !== $destinoPreliminarId) {
                throw new RuntimeException(
                    'La actividad cambió de destino durante el cambio de estado.',
                    self::CONFLICTO_DESTINO_CONCURRENTE,
                );
            }

            if ($destinoActual === null) {
                throw new LogicException('Integridad inválida: el destino actual de la actividad no existe.');
            }

            $this->autorizacion->autorizarPropiedadConDestino($identidad, $actual, $destinoActual);

            $nuevoEstado = match ($actual->estado) {
                'activo' => 'inactivo',
                'inactivo' => 'activo',
                default => throw new LogicException('Estado de actividad inconsistente.'),
            };

            $actual->estado = $nuevoEstado;

            if ($actual->save() !== true) {
                throw new LogicException('No se pudo completar el cambio de estado de la actividad.');
            }

            $actual->setRelation('destino', $destinoActual);

            return $actual;
        });
    }

    /**
     * @param  array<string, mixed>  $filtros
     */
    private function aplicarFiltros(Builder $consulta, array $filtros): void
    {
        if (! empty($filtros['destino_id'])) {
            $consulta->deDestino((int) $filtros['destino_id']);
        }

        if (isset($filtros['costo_min']) && $filtros['costo_min'] !== '') {
            $consulta->where('costo', '>=', $filtros['costo_min']);
        }
        if (isset($filtros['duracion_min']) && $filtros['duracion_min'] !== '') {
            $consulta->where('duracion_estimada_min', '>=', $filtros['duracion_min']);
        }
        if (isset($filtros['costo_max']) && $filtros['costo_max'] !== '') {
            $consulta->where('costo', '<=', $filtros['costo_max']);
        }

        if (isset($filtros['duracion_max']) && $filtros['duracion_max'] !== '') {
            $consulta->where('duracion_estimada_min', '<=', $filtros['duracion_max']);
        }

        if (! empty($filtros['buscar'])) {
            $termino = '%'.$filtros['buscar'].'%';

            $consulta->where(function (Builder $subconsulta) use ($termino): void {
                $subconsulta
                    ->where('nombre', 'ilike', $termino)
                    ->orWhere('descripcion', 'ilike', $termino);
            });
        }
    }

    /**
     * Cambia o elimina la portada de una actividad.
     *
     * Mantiene la gestión de archivos separada de la actualización JSON.
     */
    public function cambiarPortada(
        IdentidadVerificada $identidad,
        Actividad $actividad,
        ?UploadedFile $portada,
    ): Actividad {
        $this->autorizacion->exigirOperadorActivo($identidad);

        $actividadId = $this->validarIdentificadorCreacion(
            $actividad->getKey(),
            'actividad_id'
        );

        $conexion = DB::connection('pgsql');

        if ($conexion->transactionLevel() !== 0) {
            throw new LogicException(
                'El cambio de portada requiere una transacción propia sobre pgsql.'
            );
        }

        $rutaNueva = null;
        $rutaAnterior = null;

        try {
            if ($portada !== null) {
                $rutaNueva = $this->guardarPortada($portada);
            }

            $actualizada = $conexion->transaction(
                function () use (
                    $identidad,
                    $actividadId,
                    $rutaNueva,
                    &$rutaAnterior
                ): Actividad {
                    $preliminar = Actividad::on('pgsql')
                        ->useWritePdo()
                        ->where('id', $actividadId)
                        ->first(['destino_id']);

                    if ($preliminar === null) {
                        throw (new ModelNotFoundException)
                            ->setModel(Actividad::class, [$actividadId]);
                    }

                    $destino = Destino::on('pgsql')
                        ->where('id', $preliminar->destino_id)
                        ->lockForUpdate()
                        ->first();

                    $actual = Actividad::on('pgsql')
                        ->withTrashed()
                        ->where('id', $actividadId)
                        ->lockForUpdate()
                        ->first();

                    if ($actual === null || $actual->trashed()) {
                        throw (new ModelNotFoundException)
                            ->setModel(Actividad::class, [$actividadId]);
                    }

                    if (
                        (string) $actual->destino_id !==
                        (string) $preliminar->destino_id
                    ) {
                        throw new RuntimeException(
                            'La actividad cambió de destino durante el cambio de portada.',
                            self::CONFLICTO_DESTINO_CONCURRENTE
                        );
                    }

                    if ($destino === null) {
                        throw new LogicException(
                            'El destino de la actividad no existe.'
                        );
                    }

                    $this->autorizacion->autorizarPropiedadConDestino(
                        $identidad,
                        $actual,
                        $destino
                    );

                    $rutaAnterior = $actual->imagen_portada;

                    $actual->imagen_portada = $rutaNueva;

                    if ($actual->save() !== true) {
                        throw new LogicException(
                            'No se pudo actualizar la portada.'
                        );
                    }

                    $actual->setRelation('destino', $destino);

                    return $actual;
                }
            );
        } catch (Throwable $exception) {
            if ($rutaNueva !== null) {
                $this->eliminarArchivoSeguro($rutaNueva);
            }

            throw $exception;
        }

        if ($rutaAnterior !== $rutaNueva) {
            $this->eliminarArchivoSeguro($rutaAnterior);
        }

        return $actualizada;
    }

    private function eliminarArchivoSeguro(?string $ruta): void
    {
        if (! $this->esRutaPortadaValida($ruta)) {
            return;
        }

        try {
            $disco = Storage::disk('public');

            if ($disco->exists($ruta)) {
                $disco->delete($ruta);
            }
        } catch (Throwable $throwable) {
            report($throwable);
        }
    }

    private function guardarPortada(UploadedFile $portada): string
    {
        $ruta = $portada->store('actividades/portadas', 'public');

        if (! is_string($ruta) || $ruta === '') {
            throw new RuntimeException('No fue posible guardar la imagen de portada.');
        }

        return $ruta;
    }

    private function esRutaPortadaValida(?string $ruta): bool
    {
        return is_string($ruta)
            && str_starts_with($ruta, 'actividades/portadas/')
            && ! str_contains($ruta, '..')
            && ! str_contains($ruta, '\\');
    }
}
