<?php

namespace App\Modules\Valoraciones\Services;

use App\Modules\Usuarios\Models\Usuario;
use App\Services\EmisorIdentidadCatalogo;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use InvalidArgumentException;
use SensitiveParameter;

final class FirmadorValoracionesCatalogo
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

        if (! in_array($usuario->rol, ['turista', 'proveedor', 'operador_turistico', 'administrador', 'administrador_plataforma'], true) || $usuario->estado !== 'activo') {
            throw new AuthorizationException('Se requiere un operador turístico activo.');
        }

        $moderacion = preg_match('~\A/api/moderacion/valoraciones/[1-9][0-9]{0,18}\z~D', $destino) === 1;
        if ($moderacion && ! $usuario->isAdmin()) {
            throw new AuthorizationException('Se requiere autorización de administrador.');
        }
        if ($tipoContenido !== 'application/json'
            || ! (($metodo === 'DELETE' && preg_match('~\A/api/(?:usuario|moderacion)/valoraciones/[1-9][0-9]{0,18}\z~D', $destino) === 1)
                || ($metodo === 'PUT' && preg_match('~\A/api/usuario/valoraciones/(?:atractivo|establecimiento)/[1-9][0-9]{0,18}\z~D', $destino) === 1)
                || ($metodo === 'GET' && preg_match('~\A/api/usuario/valoraciones/(?:atractivo|establecimiento)/[1-9][0-9]{0,18}/mia\z~D', $destino) === 1))) {
            throw new InvalidArgumentException('La petición no pertenece al contrato de Valoraciones.');
        }

        return EmisorIdentidadCatalogo::emitir($usuario, $metodo, $destino, $tipoContenido, $cuerpo, $moderacion ? ['accion' => 'valoraciones.eliminar_terceros'] : []);
    }
}
