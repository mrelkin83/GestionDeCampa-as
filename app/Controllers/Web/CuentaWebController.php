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

        $usuario->update(['password' => Hash::make((string) $datos['password'])]);
        Session::login((int) $usuario->getKey());

        return $this->conExito('/perfil', 'Contrasena actualizada.');
    }

    public function configuracion(Request $request): Response
    {
        return $this->vista($request, 'pages/cuenta/configuracion', ['titulo' => 'Configuracion']);
    }
}
