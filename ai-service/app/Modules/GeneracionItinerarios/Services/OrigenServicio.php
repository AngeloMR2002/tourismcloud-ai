<?php

namespace App\Modules\GeneracionItinerarios\Services;

/**
 * Decide si se puede llamar a otro servicio por HTTP sin cifrar. Fuera de este caso se exige HTTPS.
 *
 * - Loopback (localhost, 127.0.0.1, [::1]): solo en los entornos local y testing.
 * - Hosts declarados en SERVICIOS_HTTP_INTERNOS: en cualquier entorno, porque son nombres de la red
 *   privada de Docker o Kubernetes que el operador marcó como internos. La lista está vacía por defecto.
 */
final class OrigenServicio
{
    private const LOOPBACK = ['localhost', '127.0.0.1', '[::1]'];

    public static function permiteHttp(?string $host): bool
    {
        if (! is_string($host) || $host === '') {
            return false;
        }

        $host = strtolower($host);

        if (in_array($host, self::LOOPBACK, true)) {
            return app()->environment(['local', 'testing']);
        }

        return in_array($host, self::hostsInternos(), true);
    }

    /** @return list<string> */
    private static function hostsInternos(): array
    {
        $hosts = config('services.http_internos', []);

        return is_array($hosts) ? array_values(array_filter($hosts, 'is_string')) : [];
    }
}
