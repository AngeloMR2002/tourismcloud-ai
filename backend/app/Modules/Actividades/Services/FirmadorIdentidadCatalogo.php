<?php

namespace App\Modules\Actividades\Services;

use App\Modules\Usuarios\Models\Usuario;
use App\Services\EmisorIdentidadCatalogo;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use InvalidArgumentException;
use SensitiveParameter;

final class FirmadorIdentidadCatalogo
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

        if ($usuario->rol !== 'operador_turistico' || $usuario->estado !== 'activo') {
            throw new AuthorizationException('Se requiere un operador turístico activo.');
        }

        if (! in_array($metodo, ['GET', 'POST', 'PATCH', 'DELETE'], true)
            || preg_match('~\A/api/operador/actividades(?:/(?:[1-9][0-9]{0,18}(?:/(?:estado|portada))?|destinos|categorias))?(?:\?[^\x00-\x20\x7f#\\\\]*)?\z~D', $destino) !== 1
            || strlen($destino) > 8192
            || ! in_array($tipoContenido, [
                '',
                'application/json',
                'image/jpeg',
                'image/png',
                'image/webp',
            ], true)) {
            throw new InvalidArgumentException('La petición no pertenece al contrato administrativo de Actividades.');
        }

        return EmisorIdentidadCatalogo::emitir($usuario, $metodo, $destino, $tipoContenido, $cuerpo);
    }
}
