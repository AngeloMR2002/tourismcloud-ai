<?php

namespace App\Modules\Actividades\Controllers;

use App\Auth\IdentidadVerificada;
use App\Http\Controllers\Controller;
use App\Http\ExtractorJsonAdministrativo;
use App\Http\Middleware\AutenticarIdentidadFirmada;
use App\Modules\Actividades\Http\Requests\FiltroOperadorActividadRequest;
use App\Modules\Actividades\Models\Actividad;
use App\Modules\Actividades\Services\ActividadService;
use App\Modules\Actividades\Services\AutorizacionActividad;
use App\Modules\Actividades\Services\HorariosActividad;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/** Las futuras rutas deben aplicar identidad.firmada y operador.activo, en ese orden. */
final class OperadorActividadController extends Controller
{
    public function __construct(
        private readonly ActividadService $servicio,
        private readonly AutorizacionActividad $autorizacion,
        private readonly ExtractorJsonAdministrativo $extractor,
    ) {}

    public function index(FiltroOperadorActividadRequest $request): Response
    {
        return $this->ejecutar($request, function (IdentidadVerificada $identidad) use ($request): JsonResponse {
            $actividades = $this->servicio->listarDelOperador($identidad, $request->validated());
            $actividades->getCollection()->loadMissing('categorias');
            app(HorariosActividad::class)->cargar($actividades->getCollection());
            $actividades->through(fn (Actividad $actividad): array => $this->representar($actividad));

            return new JsonResponse(['data' => $actividades]);
        });
    }

    public function store(Request $request): Response
    {
        return $this->ejecutar($request, function (IdentidadVerificada $identidad) use ($request): JsonResponse {
            $actividad = $this->servicio->crear($identidad, $this->extractor->extraer($request));

            return new JsonResponse(['data' => $this->representar($actividad)], 201);
        });
    }

    public function show(Request $request, string $id): Response
    {
        return $this->ejecutar($request, function (IdentidadVerificada $identidad) use ($id): JsonResponse {
            $actividad = $this->autorizacion->consultaDelOperador($identidad)
                ->with(['destino', 'categorias'])
                ->findOrFail($this->validarId($id));

            return new JsonResponse(['data' => $this->representar($actividad)]);
        });
    }

    public function update(Request $request, string $id): Response
    {
        return $this->ejecutar($request, function (IdentidadVerificada $identidad) use ($request, $id): JsonResponse {
            $datos = $this->extractor->extraer($request);
            $actividad = $this->servicio->actualizar($identidad, $this->resolverActividad($id), $datos);

            return new JsonResponse(['data' => $this->representar($actividad)]);
        });
    }

    /** Recibe la portada como cuerpo binario firmado (JPEG, PNG o WebP). */
    public function subirPortada(Request $request, string $id): Response
    {
        return $this->ejecutar(
            $request,
            function (IdentidadVerificada $identidad) use ($request, $id): JsonResponse {
                $tipo = $request->header('Content-Type', '');

                if (! in_array($tipo, [
                    'image/jpeg',
                    'image/png',
                    'image/webp',
                ], true)) {
                    return new JsonResponse([
                        'error' => [
                            'codigo' => 'tipo_no_admitido',
                            'mensaje' => 'El formato de imagen no está permitido.',
                        ],
                    ], 415);
                }

                $cuerpo = $request->getContent();

                if (! is_string($cuerpo)
                    || $cuerpo === ''
                    || strlen($cuerpo) > 5 * 1024 * 1024) {
                    throw ValidationException::withMessages([
                        'imagen_portada' => 'La imagen no es válida o supera los 5 MB.',
                    ]);
                }

                $temporal = tempnam(sys_get_temp_dir(), 'actividad_');

                if ($temporal === false) {
                    throw new RuntimeException(
                        'No se pudo preparar la imagen.'
                    );
                }

                try {
                    if (file_put_contents($temporal, $cuerpo) !== strlen($cuerpo)) {
                        throw new RuntimeException(
                            'No se pudo preparar la imagen.'
                        );
                    }

                    $extension = match ($tipo) {
                        'image/jpeg' => 'jpg',
                        'image/png' => 'png',
                        'image/webp' => 'webp',
                    };

                    $archivo = new UploadedFile(
                        $temporal,
                        'portada.'.$extension,
                        $tipo,
                        null,
                        true
                    );

                    Validator::make(
                        ['imagen_portada' => $archivo],
                        ['imagen_portada' => [
                            'required',
                            'image',
                            'mimes:jpg,jpeg,png,webp',
                            'max:5120',
                        ]]
                    )->validate();

                    $actividad = $this->servicio->cambiarPortada(
                        $identidad,
                        $this->resolverActividad($id),
                        $archivo
                    );

                    return new JsonResponse([
                        'data' => $this->representar($actividad),
                    ]);
                } finally {
                    if (is_file($temporal)) {
                        unlink($temporal);
                    }
                }
            }
        );
    }

    /**
     * Elimina la portada de una actividad.
     */
    public function quitarPortada(Request $request, string $id): Response
    {
        return $this->ejecutar(
            $request,
            function (IdentidadVerificada $identidad) use ($id): JsonResponse {
                $actividad = $this->servicio->cambiarPortada(
                    $identidad,
                    $this->resolverActividad($id),
                    null,
                );

                return new JsonResponse([
                    'data' => $this->representar($actividad),
                ]);
            }
        );
    }

    public function destroy(Request $request, string $id): Response
    {
        return $this->ejecutar($request, function (IdentidadVerificada $identidad) use ($id): Response {
            $this->servicio->eliminar($identidad, $this->resolverActividad($id));

            return new Response('', Response::HTTP_NO_CONTENT);
        });
    }

    public function toggleEstado(Request $request, string $id): Response
    {
        return $this->ejecutar($request, function (IdentidadVerificada $identidad) use ($id): JsonResponse {
            $actividad = $this->servicio->toggleEstado($identidad, $this->resolverActividad($id));

            return new JsonResponse(['data' => $this->representar($actividad)]);
        });
    }

    /** Esta lectura no autoriza escrituras: el servicio recarga y bloquea los modelos. */
    private function resolverActividad(string $id): Actividad
    {
        return Actividad::on('pgsql')->useWritePdo()->findOrFail($this->validarId($id));
    }

    private function validarId(string $id): string
    {
        if (preg_match('/\A[1-9][0-9]{0,18}\z/D', $id) !== 1
            || (strlen($id) === 19 && strcmp($id, '9223372036854775807') > 0)) {
            throw (new ModelNotFoundException)->setModel(Actividad::class);
        }

        return $id;
    }

    /** Lista explícita para no exponer propietarios ni atributos de relaciones completas. */
    private function representar(Actividad $actividad): array
    {
        $actividad->loadMissing(['destino', 'categorias']);
        $destino = $actividad->getRelation('destino');

        return [
            'id' => (string) $actividad->getKey(),
            'destino_id' => (string) $actividad->destino_id,
            'horarios' => $actividad->horarios,
            'horarios_configurados' => (bool) $actividad->horarios_configurados,
            'nombre' => $actividad->nombre,
            'descripcion' => $actividad->descripcion,
            'costo' => $actividad->costo,
            'duracion_estimada_min' => $actividad->duracion_estimada_min,
            'latitud' => $actividad->latitud,
            'longitud' => $actividad->longitud,
            'estado' => $actividad->estado,
            'portada_url' => $actividad->portada_url,
            'ubicacion_url' => $actividad->ubicacion_url,
            'destino' => $destino === null ? null : [
                'id' => (string) $destino->getKey(),
                'nombre' => $destino->nombre,
                'estado' => $destino->estado,
            ],
            'categorias' => $actividad->getRelation('categorias')->map(static fn ($categoria): array => [
                'id' => (string) $categoria->getKey(),
                'nombre' => $categoria->nombre,
            ])->values()->all(),
        ];
    }

    /** No registra peticiones, JWT ni mensajes internos de excepciones. */
    private function ejecutar(Request $request, Closure $operacion): Response
    {
        $identidad = $request->attributes->get(AutenticarIdentidadFirmada::ATRIBUTO_IDENTIDAD);

        if (! $identidad instanceof IdentidadVerificada) {
            $respuesta = $this->error(401, 'identidad_no_autenticada', 'Se requiere una identidad firmada válida.');
            $respuesta->headers->set('WWW-Authenticate', 'Bearer');

            return $respuesta;
        }

        try {
            $this->autorizacion->exigirOperadorActivo($identidad);

            return $operacion($identidad);
        } catch (HttpResponseException $exception) {
            return $exception->getResponse();
        } catch (AuthorizationException) {
            return $this->error(403, 'operacion_no_autorizada', 'No se permite realizar esta operación.');
        } catch (ModelNotFoundException) {
            return $this->error(404, 'actividad_no_encontrada', 'La actividad no está disponible.');
        } catch (ValidationException $exception) {
            return new JsonResponse(['error' => [
                'codigo' => 'datos_invalidos',
                'mensaje' => 'Los datos enviados no son válidos.',
                'campos' => $exception->errors(),
            ]], 422);
        } catch (Throwable $exception) {
            // No confundir subclases como QueryException con el conflicto del servicio.
            if ($exception::class === RuntimeException::class
                && $exception->getCode() === ActividadService::CONFLICTO_DESTINO_CONCURRENTE) {
                return $this->error(409, 'conflicto_concurrente', 'La actividad cambió durante la operación.');
            }

            return $this->error(500, 'error_interno', 'No se pudo completar la operación.');
        }
    }

    private function error(int $estado, string $codigo, string $mensaje): JsonResponse
    {
        return new JsonResponse(['error' => ['codigo' => $codigo, 'mensaje' => $mensaje]], $estado);
    }
}
