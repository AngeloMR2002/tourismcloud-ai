<?php

namespace App\Services;

use App\Modules\Usuarios\Models\Usuario;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use InvalidArgumentException;
use SensitiveParameter;

final class FirmadorConsultaCatalogo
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
            throw new AuthorizationException('Se requiere un usuario activo.');
        }

        if ($metodo !== 'GET' || $tipoContenido !== 'application/json' || $cuerpo !== ''
            || preg_match('~\A/api/consulta-catalogo/(?:destino|categoria|atractivo|actividad|establecimiento|ruta)(?:\?[^\x00-\x20\x7f#]*)?\z~D', $destino) !== 1) {
            throw new InvalidArgumentException('Petición ajena al contrato de consulta.');
        }

        return EmisorIdentidadCatalogo::emitir($usuario, $metodo, $destino, $tipoContenido, $cuerpo);
    }
}
