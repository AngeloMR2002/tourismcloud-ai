<?php

namespace App\Modules\SolicitudesIA\Repositories;

use DomainException;
use Google\Auth\ApplicationDefaultCredentials;
use Google\Auth\CredentialsLoader;
use Google\Auth\FetchAuthTokenInterface;
use Illuminate\Support\Facades\Cache;
use RuntimeException;

/**
 * Token de acceso a Firestore real, sin claves en la imagen:
 * - con GOOGLE_CREDENCIALES_FEDERACION, la configuración de federación de identidades como texto (ai-service en
 *   AWS): solo se acepta el tipo external_account, que no contiene secretos;
 * - con GOOGLE_APPLICATION_CREDENTIALS, el archivo indicado: clave de cuenta de servicio (pruebas locales) o
 *   configuración de federación de identidades;
 * - sin él, las credenciales de la plataforma: en Cloud Run, la cuenta de servicio del propio servicio.
 */
class CredencialesFirestore
{
    private const ALCANCE = 'https://www.googleapis.com/auth/datastore';

    /** Margen para renovar el token antes de que venza. */
    private const MARGEN_SEGUNDOS = 60;

    public function token(): string
    {
        $clave = 'firestore:token:'.sha1(config('firestore.credentials_json').'|'.config('firestore.credentials_path'));
        $guardado = Cache::get($clave);
        if (is_string($guardado) && $guardado !== '') {
            return $guardado;
        }

        $resultado = $this->credenciales()->fetchAuthToken();
        $token = $resultado['access_token'] ?? null;
        if (! is_string($token) || $token === '') {
            throw new RuntimeException('No se pudo obtener el token de acceso a Firestore.');
        }

        // Según el tipo de credencial, la vigencia llega como expires_in (segundos) o expires_at (marca de tiempo).
        $vigencia = isset($resultado['expires_at'])
            ? (int) $resultado['expires_at'] - time()
            : (int) ($resultado['expires_in'] ?? 0);
        if ($vigencia > 2 * self::MARGEN_SEGUNDOS) {
            Cache::put($clave, $token, $vigencia - self::MARGEN_SEGUNDOS);
        }

        return $token;
    }

    public function credenciales(): FetchAuthTokenInterface
    {
        $federacion = config('firestore.credentials_json');
        if (is_string($federacion) && trim($federacion) !== '') {
            $json = json_decode($federacion, true);
            if (! is_array($json) || ($json['type'] ?? null) !== 'external_account') {
                throw new RuntimeException('GOOGLE_CREDENCIALES_FEDERACION debe contener una configuración de federación de identidades (external_account).');
            }

            return CredentialsLoader::makeCredentials([self::ALCANCE], $json);
        }

        $ruta = config('firestore.credentials_path');

        if (is_string($ruta) && $ruta !== '') {
            $json = is_file($ruta) ? json_decode((string) file_get_contents($ruta), true) : null;
            if (! is_array($json)) {
                throw new RuntimeException('GOOGLE_APPLICATION_CREDENTIALS no apunta a un archivo de credenciales de Google válido.');
            }

            return CredentialsLoader::makeCredentials([self::ALCANCE], $json);
        }

        try {
            return ApplicationDefaultCredentials::getCredentials([self::ALCANCE]);
        } catch (DomainException $error) {
            throw new RuntimeException('No hay credenciales de Google para Firestore: define GOOGLE_APPLICATION_CREDENTIALS o ejecuta en Cloud Run.', previous: $error);
        }
    }
}
