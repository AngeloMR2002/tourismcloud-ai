<?php

/**
 * Genera el .env de docker-compose a partir de .env.docker.example, reemplazando cada valor
 * «generar» por un secreto aleatorio. No sobrescribe un .env existente.
 *
 * Uso (no requiere PHP instalado):
 *   docker run --rm -v "${PWD}:/app" -w /app php:8.4-cli php scripts/generar-env-docker.php
 */

declare(strict_types=1);

$raiz = dirname(__DIR__);
$plantilla = $raiz.'/.env.docker.example';
$destino = $raiz.'/.env';

if (file_exists($destino)) {
    fwrite(STDERR, ".env ya existe; no se modifica. Bórralo si quieres generar secretos nuevos.\n");
    exit(1);
}

$lineas = file($plantilla, FILE_IGNORE_NEW_LINES);
if ($lineas === false) {
    fwrite(STDERR, "No se pudo leer .env.docker.example.\n");
    exit(1);
}

$generados = 0;
foreach ($lineas as $i => $linea) {
    if (preg_match('/\A([A-Z0-9_]+)=generar\z/', $linea, $m) !== 1) {
        continue;
    }

    $valor = str_ends_with($m[1], '_APP_KEY')
        ? 'base64:'.base64_encode(random_bytes(32))
        : bin2hex(random_bytes(32));
    $lineas[$i] = $m[1].'='.$valor;
    $generados++;
}

file_put_contents($destino, implode("\n", $lineas)."\n");
@chmod($destino, 0600);

echo "Se creó .env con {$generados} secretos aleatorios.\n";
