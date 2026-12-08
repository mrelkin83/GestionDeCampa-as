<?php

declare(strict_types=1);

namespace App\Controllers\Web;

use App\Core\Hash;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;

/**
 * Perfil del usuario y configuracion de la campana activa.
 *
 * Cambiar la contrasena exige la actual, igual que en la API. La sesion
 * propia se renueva al cambiarla, de modo que una sesion robada deja de
 * servir sin echar a la persona de la aplicacion.
 */
final class CuentaWebController extends WebController
{
    public function perfil(Request $request): Response
    {
        return $this->vista($request, 'pages/cuenta/perfil', ['titulo' => 'Mi perfil']);
    }

    public function actualizarPerfil(Request $request): Response
    {
        $usuario = $request->user();

        if ($usuario === null) {
            return $this->redirigir('/login');
        }

        $datos = $this->validar($request, [
            'first_name' => 'required|string|max:100',
            'last_name' => 'required|string|max:100',
            'phone' => 'nullable|string|max:20',
        ]);

        if ($datos === null) {
            return $this->redirigir('/perfil');
        }

        $usuario->update($datos);

        return $this->conExito('/perfil', 'Perfil actualizado.');
    }

    public function cambiarClave(Request $request): Response
    {
        $usuario = $request->user();

        if ($usuario === null) {
            return $this->redirigir('/login');
        }

        $datos = $this->validar($request, [
            'password_actual' => 'required|string',
            'password' => 'required|string|min:8|confirmed',
        ]);

        if ($datos === null) {
            return $this->redirigir('/perfil');
        }

        if (!Hash::check((string) $datos['password_actual'], (string) $usuario->getAttribute('password'))) {
            return $this->conError('/perfil', 'La contrasena actual no es correcta.');
        }

        if (Hash::check((string) $datos['password'], (string) $usuario->getAttribute('password'))) {
            return $this->conError('/perfil', 'La contrasena nueva debe ser distinta de la actual.');
        }

        // Al cambiar la clave se cierran las demas sesiones (web y tokens de API) y se renueva la propia.
        $version = max(1, (int) ($usuario->getAttribute('sesion_version') ?? 1)) + 1;

        $usuario->update([
            'password' => Hash::make((string) $datos['password']),
            'debe_cambiar_password' => false,
            'sesion_version' => $version,
            'password_changed_at' => \App\Core\Dates::nowString(),
        ]);
        \App\Core\Auth::revokeAllTokens($usuario);
        Session::login((int) $usuario->getKey(), $version);
        \App\Services\Auditoria::registrar('usuario.clave_cambiada', 'user', (int) $usuario->getKey(), ['propia' => true]);

        return $this->conExito('/perfil', 'Contrasena actualizada. Las demas sesiones se cerraron.');
    }

    public function configuracion(Request $request): Response
    {
        return $this->vista($request, 'pages/cuenta/configuracion', ['titulo' => 'Configuracion']);
    }
}
