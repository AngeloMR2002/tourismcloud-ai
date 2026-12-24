<?php

namespace App\Modules\Destinos\Services;

use App\Modules\Usuarios\Models\Usuario;
use App\Services\EmisorIdentidadCatalogo;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use InvalidArgumentException;
use SensitiveParameter;

final class FirmadorDestinosCatalogo
{
    /** La identidad procede exclusivamente del guard de sesión web del monolito. */
    public function firmar(
        #[SensitiveParameter] Request $request,
        string $metodo,
        string $destino,
        string $tipoContenido,
        #[SensitiveParameter] string $cuerpo,
    ): string {
        $usuario = $request->user('web');

        if (! $usuario instanceof Usuario || ! $usuario->exists) {
            throw new AuthenticationException('Se requiere una sesión autenticada.', ['web']);
        }

        if (! $usuario->isAdmin() || $usuario->estado !== 'activo') {
            throw new AuthorizationException('Se requiere un administrador activo.');
        }

        // El administrador de la plataforma solo consulta los destinos; los gestiona cada empresa.
        if ($usuario->isAdministradorPlataforma() && $metodo !== 'GET') {
            throw new AuthorizationException('Los destinos se gestionan desde la cuenta de una empresa.');
        }

        // La portada viaja como imagen solo a su ruta de carga; el resto del contrato es JSON.
        $esCargaDePortada = $metodo === 'POST' && $destino === '/api/admin/destinos/cargas/portada';
        if (! in_array($metodo, ['GET', 'POST', 'PATCH'], true)
            || ($esCargaDePortada ? ! in_array($tipoContenido, ['image/jpeg', 'image/png', 'image/webp'], true)
                : preg_match('~\A/api/admin/destinos(?:/(?:[1-9][0-9]{0,18}(?:/estado)?))?(?:\?[^\x00-\x20\x7f#\\\\]*)?\z~D', $destino) !== 1
                    || $tipoContenido !== 'application/json')
            || strlen($destino) > 8192) {
            throw new InvalidArgumentException('La petición no pertenece al contrato administrativo de Destinos.');
        }

        return EmisorIdentidadCatalogo::emitir($usuario, $metodo, $destino, $tipoContenido, $cuerpo);
    }
}
