<?php

namespace App\Modules\SolicitudesIA\Repositories;

use Google\Auth\Credentials\ServiceAccountCredentials;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

class SolicitudIARepository
{
    private const CONFIGURACION_LLM = '/configuracion_ia/proveedores_llm';

    public function obtenerConfiguracionLLM(): ?array
    {
        $url = $this->baseUrl().self::CONFIGURACION_LLM;
        $respuesta = $this->cliente()->get($url);
        if ($respuesta->notFound()) {
            return null;
        }

        return $this->convertirDocumento($respuesta->throw()->json('fields') ?? []);
    }

    public function guardarConfiguracionLLM(array $datos): void
    {
        $url = $this->baseUrl().self::CONFIGURACION_LLM;
        $this->cliente()->patch($url, ['fields' => $this->convertirCampos($datos)])->throw();
    }

    /**
     * Registra una afirmación de identidad consumida. Crear un documento con un ID fijo es
     * atómico en Firestore: si ya existe responde 409 y la afirmación se considera reutilizada.
     * El campo expira_en permite configurar una política TTL sobre la colección.
     *
     * @return bool false si la afirmación ya estaba registrada
     */
    public function registrarAfirmacionUsada(string $clave, int $expiraEn): bool
    {
        $url = $this->baseUrl().'/afirmaciones_usadas?documentId='.rawurlencode($clave);
        $respuesta = $this->cliente()->post($url, ['fields' => [
            'expira_en' => ['timestampValue' => gmdate('Y-m-d\TH:i:s\Z', $expiraEn)],
        ]]);

        if ($respuesta->status() === 409) {
            return false;
        }

        $respuesta->throw();

        return true;
    }

    private function baseUrl(): string
    {
        $projectId = config('firestore.project_id');
        $databaseId = config('firestore.database_id', '(default)');

        if (! is_string($projectId) || $projectId === '') {
            throw new RuntimeException('Falta configurar FIREBASE_PROJECT_ID.');
        }

        $emulador = $this->emulador();

        return sprintf(
            '%s/v1/projects/%s/databases/%s/documents',
            $emulador === null ? 'https://firestore.googleapis.com' : 'http://'.$emulador,
            rawurlencode($projectId),
            rawurlencode($databaseId)
        );
    }

    /** host:puerto del emulador, o null para usar Firestore real. */
    private function emulador(): ?string
    {
        $host = config('firestore.emulator_host');
        if ($host === null || $host === '') {
            return null;
        }

        if (! is_string($host) || preg_match('/\A[A-Za-z0-9.-]+:[0-9]{1,5}\z/D', $host) !== 1) {
            throw new RuntimeException('FIRESTORE_EMULATOR_HOST debe tener el formato host:puerto.');
        }
        if (app()->environment('production')) {
            throw new RuntimeException('El emulador de Firestore no puede usarse en producción.');
        }

        return $host;
    }

    private function obtenerToken(): string
    {
        // El emulador acepta el token «owner» como administrador y no valida credenciales.
        if ($this->emulador() !== null) {
            return 'owner';
        }

        $ruta = config('firestore.credentials_path');

        if (! is_string($ruta) || ! is_file($ruta)) {
            throw new RuntimeException(
                'No se encontró el archivo de credenciales de Firebase.'
            );
        }

        $credenciales = new ServiceAccountCredentials(
            ['https://www.googleapis.com/auth/datastore'],
            $ruta
        );

        $resultado = $credenciales->fetchAuthToken();

        if (empty($resultado['access_token'])) {
            throw new RuntimeException(
                'No se pudo obtener el token de acceso a Firestore.'
            );
        }

        return $resultado['access_token'];
    }

    private function cliente()
    {
        return Http::withToken($this->obtenerToken())
            ->acceptJson()
            ->timeout(15);
    }

    public function crear(array $datos): string
    {
        $id = (string) Str::uuid();
        $url = $this->baseUrl().'/solicitudes_ia?documentId='.$id;

        $respuesta = $this->cliente()->post(
            $url,
            [
                'fields' => $this->convertirCampos($datos),
            ]
        );

        $respuesta->throw();

        return $id;
    }

    public function obtener(string $id): ?array
    {
        $url = $this->baseUrl().'/solicitudes_ia/'.rawurlencode($id);
        $respuesta = $this->cliente()->get($url);

        if ($respuesta->status() === 404) {
            return null;
        }

        $respuesta->throw();

        $documento = $respuesta->json();

        return array_merge(
            ['id' => $id],
            $this->convertirDocumento($documento['fields'] ?? [])
        );
    }

    public function actualizar(string $id, array $datos): void
    {
        if ($datos === []) {
            return;
        }

        $campos = $this->convertirCampos($datos);

        $parametros = [];

        foreach (array_keys($datos) as $campo) {
            $parametros[] = [
                'updateMask.fieldPaths' => $campo,
            ];
        }

        $query = implode('&', array_map(
            fn (array $parametro) => 'updateMask.fieldPaths='.rawurlencode(
                $parametro['updateMask.fieldPaths']
            ),
            $parametros
        ));

        $url = $this->baseUrl().'/solicitudes_ia/'.rawurlencode($id).'?'.$query.'&currentDocument.exists=true';
        $respuesta = $this->cliente()->patch(
            $url,
            [
                'fields' => $campos,
            ]
        );

        $respuesta->throw();
    }

    private function convertirCampos(array $datos): array
    {
        $campos = [];

        foreach ($datos as $clave => $valor) {
            $campos[$clave] = $this->convertirValor($valor);
        }

        return $campos;
    }

    private function convertirValor(mixed $valor): array
    {
        if ($valor === null) {
            return ['nullValue' => null];
        }

        if (is_bool($valor)) {
            return ['booleanValue' => $valor];
        }

        if (is_int($valor)) {
            return ['integerValue' => (string) $valor];
        }

        if (is_float($valor)) {
            return ['doubleValue' => $valor];
        }

        if (is_array($valor)) {
            if (array_is_list($valor)) {
                return [
                    'arrayValue' => [
                        'values' => array_map(
                            fn ($item) => $this->convertirValor($item),
                            $valor
                        ),
                    ],
                ];
            }

            return [
                'mapValue' => [
                    'fields' => $this->convertirCampos($valor),
                ],
            ];
        }

        return ['stringValue' => (string) $valor];
    }

    private function convertirDocumento(array $campos): array
    {
        $resultado = [];

        foreach ($campos as $nombre => $valor) {
            $resultado[$nombre] = $this->convertirDesdeFirestore($valor);
        }

        return $resultado;
    }

    private function convertirDesdeFirestore(array $valor): mixed
    {
        if (array_key_exists('nullValue', $valor)) {
            return null;
        }

        if (array_key_exists('booleanValue', $valor)) {
            return (bool) $valor['booleanValue'];
        }

        if (array_key_exists('integerValue', $valor)) {
            return (int) $valor['integerValue'];
        }

        if (array_key_exists('doubleValue', $valor)) {
            return (float) $valor['doubleValue'];
        }

        if (array_key_exists('stringValue', $valor)) {
            return $valor['stringValue'];
        }

        if (array_key_exists('timestampValue', $valor)) {
            return $valor['timestampValue'];
        }

        if (array_key_exists('arrayValue', $valor)) {
            $elementos = $valor['arrayValue']['values'] ?? [];

            return array_map(
                fn (array $item) => $this->convertirDesdeFirestore($item),
                $elementos
            );
        }

        if (array_key_exists('mapValue', $valor)) {
            return $this->convertirDocumento(
                $valor['mapValue']['fields'] ?? []
            );
        }

        return null;
    }
}
