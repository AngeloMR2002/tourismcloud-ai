<?php

namespace App\Http;

use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use JsonException;
use SensitiveParameter;
use stdClass;

/**
 * Presupone que identidad.firmada y operador.activo ya se ejecutaron.
 * No autentica, modifica el request ni utiliza sus bolsas normalizadas.
 */
final class ExtractorJsonAdministrativo
{
    /** @return array<array-key, mixed> */
    public function extraer(#[SensitiveParameter] Request $request): array
    {
        $this->validarTipoContenido($request);
        $cuerpo = $request->getContent();

        if (! is_string($cuerpo)) {
            $this->rechazar(400, 'json_invalido', 'El cuerpo JSON no es válido.');
        }

        if (strlen($cuerpo) > 65536) {
            $this->rechazar(413, 'cuerpo_demasiado_grande', 'El cuerpo excede el tamaño permitido.');
        }

        try {
            $raiz = json_decode($cuerpo, associative: false, depth: 32, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            $this->rechazar(400, 'json_invalido', 'El cuerpo JSON no es válido.');
        }

        if (! $raiz instanceof stdClass) {
            $this->rechazar(400, 'objeto_json_requerido', 'Se requiere un objeto JSON raíz.');
        }

        $this->rechazarClavesDuplicadas($cuerpo);
        $this->rechazarFloats($raiz);

        return get_object_vars($raiz);
    }

    /**
     * Solo detecta duplicados visibles en HeaderBag. Si un proxy o servidor ya
     * descartó valores duplicados, no es posible reconstruirlos desde Laravel.
     */
    private function validarTipoContenido(#[SensitiveParameter] Request $request): void
    {
        $cabeceras = $request->headers->all('Content-Type');

        if (count($cabeceras) !== 1 || ! is_string($cabeceras[0])
            || preg_match('/\A[ \t]*application\/json(?:[ \t]*;[ \t]*charset=(?:utf-8|"utf-8"))?[ \t]*\z/iD', $cabeceras[0]) !== 1) {
            $this->rechazar(415, 'tipo_contenido_no_admitido', 'El tipo de contenido no está admitido.');
        }
    }

    /**
     * Escanea únicamente contenedores, separadores y cadenas de un JSON cuya
     * sintaxis ya fue validada. Cada objeto mantiene su propio conjunto de claves.
     */
    private function rechazarClavesDuplicadas(#[SensitiveParameter] string $cuerpo): void
    {
        $pila = [];
        $longitud = strlen($cuerpo);
        $posicion = 0;

        while ($posicion < $longitud) {
            $caracter = $cuerpo[$posicion];

            if ($caracter === '"') {
                $inicio = $posicion;
                $posicion++;

                while ($posicion < $longitud) {
                    if ($cuerpo[$posicion] === '\\') {
                        $posicion += 2;

                        continue;
                    }

                    if ($cuerpo[$posicion] === '"') {
                        $posicion++;

                        break;
                    }

                    $posicion++;
                }

                $siguiente = $posicion;

                while ($siguiente < $longitud && in_array($cuerpo[$siguiente], [' ', "\t", "\r", "\n"], true)) {
                    $siguiente++;
                }

                $indice = count($pila) - 1;

                if ($indice >= 0 && $pila[$indice]['tipo'] === 'objeto' && $pila[$indice]['espera_clave']
                    && $siguiente < $longitud && $cuerpo[$siguiente] === ':') {
                    $literal = substr($cuerpo, $inicio, $posicion - $inicio);

                    try {
                        $nombre = json_decode($literal, associative: false, depth: 32, flags: JSON_THROW_ON_ERROR);
                    } catch (JsonException) {
                        $this->rechazar(400, 'json_invalido', 'El cuerpo JSON no es válido.');
                    }

                    if (! is_string($nombre)) {
                        $this->rechazar(400, 'json_invalido', 'El cuerpo JSON no es válido.');
                    }

                    $clave = 'clave:'.$nombre;

                    if (isset($pila[$indice]['claves'][$clave])) {
                        $this->rechazar(400, 'claves_json_duplicadas', 'El objeto JSON contiene claves duplicadas.');
                    }

                    $pila[$indice]['claves'][$clave] = true;
                    $pila[$indice]['espera_clave'] = false;
                }

                continue;
            }

            if ($caracter === '{') {
                $pila[] = ['tipo' => 'objeto', 'espera_clave' => true, 'claves' => []];
            } elseif ($caracter === '[') {
                $pila[] = ['tipo' => 'lista'];
            } elseif ($caracter === '}' || $caracter === ']') {
                array_pop($pila);
            } elseif ($caracter === ',') {
                $indice = count($pila) - 1;

                if ($indice >= 0 && $pila[$indice]['tipo'] === 'objeto') {
                    $pila[$indice]['espera_clave'] = true;
                }
            }

            $posicion++;
        }
    }

    private function rechazarFloats(#[SensitiveParameter] mixed $valor): void
    {
        if (is_float($valor)) {
            $this->rechazar(422, 'numero_json_no_admitido', 'El cuerpo contiene un valor numérico no admitido.');
        }

        if ($valor instanceof stdClass) {
            foreach (get_object_vars($valor) as $contenido) {
                $this->rechazarFloats($contenido);
            }
        } elseif (is_array($valor)) {
            foreach ($valor as $contenido) {
                $this->rechazarFloats($contenido);
            }
        }
    }

    private function rechazar(int $estado, string $codigo, string $mensaje): never
    {
        throw new HttpResponseException(new JsonResponse([
            'error' => [
                'codigo' => $codigo,
                'mensaje' => $mensaje,
            ],
        ], $estado));
    }
}
