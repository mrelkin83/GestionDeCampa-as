<?php

declare(strict_types=1);

namespace App\Controllers\Web;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\ValidationException;
use App\Core\View;

/**
 * Base de los controladores web de logistica y movilizacion.
 *
 * Aporta lo comun: 404 en HTML cuando el registro no es de la campana activa (aislamiento multi-campana),
 * y la traduccion de un error de negocio (ValidationException) a "volver al formulario con el mensaje".
 */
abstract class LogisticaWebController extends WebController
{
    /** Respuesta 404 en HTML (el registro no existe o es de otra campana). */
    protected function noEncontrado(): Response
    {
        Session::iniciar();

        return Response::html(View::render('pages/404', [
            'flash' => Session::tomarFlash(),
            'csrf' => Session::token(),
        ]), 404);
    }

    /** Campana activa o redireccion con aviso si el usuario no tiene ninguna. */
    protected function campanaOAviso(Request $request): int|Response
    {
        $campanaId = $this->campanaId($request);

        return $campanaId ?? $this->conError('/dashboard', 'No tienes una campana activa.');
    }

    /**
     * Ejecuta una accion de escritura. Si el servicio rechaza los datos (placa repetida, solapamiento...),
     * recuerda el formulario, muestra el mensaje y vuelve a $volverA.
     *
     * @param callable(): Response $accion
     */
    protected function intentar(Request $request, string $volverA, callable $accion): Response
    {
        try {
            return $accion();
        } catch (ValidationException $e) {
            Session::recordarFormulario($request->except(['_token', 'password']), $e->errors());

            $mensajes = [];

            foreach ($e->errors() as $lista) {
                foreach ($lista as $mensaje) {
                    $mensajes[] = $mensaje;
                }
            }

            return $this->conError($volverA, implode(' ', array_unique($mensajes)) ?: 'Revisa los datos del formulario.');
        }
    }

    protected function puede(Request $request, string $permiso): bool
    {
        $usuario = $request->user();

        return $usuario !== null && ($usuario->hasRole('super_admin') || $usuario->hasPermission($permiso));
    }

    protected function usuarioId(Request $request): ?int
    {
        $id = $request->user()?->getKey();

        return $id === null ? null : (int) $id;
    }

    /** Etiqueta de estado en HTML (mismos colores que components/badge). Variantes: exito, error, aviso, info, neutro. */
    protected static function insignia(string $texto, string $variante = 'neutro'): string
    {
        $estilos = [
            'exito' => 'bg-green-100 text-green-800',
            'error' => 'bg-red-100 text-red-800',
            'aviso' => 'bg-amber-100 text-amber-800',
            'info' => 'bg-blue-100 text-blue-800',
            'neutro' => 'bg-gray-100 text-gray-700',
        ];

        return '<span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-medium '
            . ($estilos[$variante] ?? $estilos['neutro']) . '">' . e($texto) . '</span>';
    }

    /**
     * Insignias de avisos de vencimiento (SOAT, tecnomecanica, licencia).
     *
     * @param list<array{documento: string, estado: string, fecha: string, texto: string}> $avisos
     */
    protected static function insigniasAvisos(array $avisos): string
    {
        if ($avisos === []) {
            return '<span class="text-xs text-gray-400">Al dia</span>';
        }

        return '<div class="flex flex-wrap gap-1">' . implode('', array_map(
            static fn (array $a): string => self::insignia($a['texto'], $a['estado'] === 'vencido' ? 'error' : 'aviso'),
            $avisos
        )) . '</div>';
    }

    protected static function insigniaEstado(string $estado): string
    {
        return self::insignia(ucfirst(str_replace('_', ' ', $estado)), match ($estado) {
            'activo', 'finalizada' => 'exito',
            'inactivo', 'cancelada' => 'error',
            'en_curso' => 'info',
            default => 'neutro',
        });
    }

    /** Fecha corta para mostrar: 2026-12-08 -> 08/12/2026. */
    public static function fechaCorta(?string $fecha): string
    {
        if ($fecha === null || $fecha === '') {
            return '—';
        }

        $f = substr($fecha, 0, 10);

        return preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $f, $m) === 1 ? "{$m[3]}/{$m[2]}/{$m[1]}" : $fecha;
    }
}
