<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Sesion del navegador para la interfaz web.
 *
 * La API sigue autenticando con token portador -es lo que usan la PWA de
 * testigos y cualquier cliente externo-, pero la interfaz web se sirve
 * desde el propio servidor y la sesion con cookie es lo natural: no hay
 * que guardar credenciales en el navegador ni reenviarlas en cada
 * peticion.
 *
 * La cookie va HttpOnly y SameSite=Lax, de modo que ningun script puede
 * leerla y no viaja en peticiones cruzadas de terceros, que es la defensa
 * de base contra el robo de sesion y el CSRF.
 */
final class Session
{
    private const CLAVE_USUARIO = '_usuario_id';
    private const CLAVE_TOKEN = '_csrf';
    private const CLAVE_FLASH = '_flash';
    private const CLAVE_VERSION = '_sesion_version';

    public static function iniciar(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        // En las pruebas y en consola no hay sesion de PHP que iniciar.
        if (PHP_SAPI === 'cli') {
            return;
        }

        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'httponly' => true,
            'samesite' => 'Lax',
            'secure' => (string) Config::get('app.env') === 'production',
        ]);

        session_name('plataforma_sesion');
        session_start();
    }

    public static function get(string $clave, mixed $porOmision = null): mixed
    {
        return $_SESSION[$clave] ?? $porOmision;
    }

    public static function put(string $clave, mixed $valor): void
    {
        $_SESSION[$clave] = $valor;
    }

    public static function forget(string $clave): void
    {
        unset($_SESSION[$clave]);
    }

    // -----------------------------------------------------------------
    // Usuario
    // -----------------------------------------------------------------

    /**
     * Entra el usuario y renueva el id de sesion, contra la fijacion.
     *
     * $sesionVersion es users.sesion_version en el momento de entrar: si despues se incrementa (cierre de
     * sesiones desde Usuarios, cambio de clave), esta sesion deja de ser valida (ver WebAuthenticate).
     */
    public static function login(int $usuarioId, ?int $sesionVersion = null): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }

        self::put(self::CLAVE_USUARIO, $usuarioId);
        self::put(self::CLAVE_VERSION, $sesionVersion ?? 1);
    }

    /** Version de sesion con la que entro el usuario (1 si la sesion es anterior al mecanismo). */
    public static function sesionVersion(): int
    {
        $version = self::get(self::CLAVE_VERSION);

        return is_numeric($version) ? (int) $version : 1;
    }

    public static function logout(): void
    {
        $_SESSION = [];

        if (session_status() === PHP_SESSION_ACTIVE) {
            session_destroy();
        }
    }

    public static function usuarioId(): ?int
    {
        $id = self::get(self::CLAVE_USUARIO);

        return is_numeric($id) ? (int) $id : null;
    }

    // -----------------------------------------------------------------
    // Token contra falsificacion de peticiones (CSRF)
    // -----------------------------------------------------------------

    public static function token(): string
    {
        $token = self::get(self::CLAVE_TOKEN);

        if (!is_string($token) || $token === '') {
            $token = Hash::randomToken(20);
            self::put(self::CLAVE_TOKEN, $token);
        }

        return $token;
    }

    /** Compara en tiempo constante, para no filtrar el token por temporizacion. */
    public static function tokenValido(?string $enviado): bool
    {
        $esperado = self::get(self::CLAVE_TOKEN);

        return is_string($esperado) && is_string($enviado) && hash_equals($esperado, $enviado);
    }

    // -----------------------------------------------------------------
    // Mensajes de un solo uso
    // -----------------------------------------------------------------

    public static function flash(string $tipo, string $mensaje): void
    {
        $actual = self::get(self::CLAVE_FLASH, []);
        $actual = is_array($actual) ? $actual : [];
        $actual[] = ['tipo' => $tipo, 'mensaje' => $mensaje];
        self::put(self::CLAVE_FLASH, $actual);
    }

    /**
     * Devuelve los mensajes pendientes y los consume.
     *
     * @return list<array{tipo: string, mensaje: string}>
     */
    public static function tomarFlash(): array
    {
        $mensajes = self::get(self::CLAVE_FLASH, []);
        self::forget(self::CLAVE_FLASH);

        return is_array($mensajes) ? $mensajes : [];
    }

    /**
     * Guarda los datos del formulario para repoblarlo si la validacion
     * falla, y los errores por campo.
     *
     * @param array<string, mixed> $datos
     * @param array<string, list<string>> $errores
     */
    public static function recordarFormulario(array $datos, array $errores): void
    {
        self::put('_old', $datos);
        self::put('_errores', $errores);
    }

    /** @return array<string, mixed> */
    public static function tomarOld(): array
    {
        $old = self::get('_old', []);
        self::forget('_old');

        return is_array($old) ? $old : [];
    }

    /** @return array<string, list<string>> */
    public static function tomarErrores(): array
    {
        $errores = self::get('_errores', []);
        self::forget('_errores');

        return is_array($errores) ? $errores : [];
    }
}
