<?php

declare(strict_types=1);

namespace App\Controllers\Web;

use App\Core\Request;
use App\Core\Response;
use App\Core\ValidationException;
use App\Services\Brigadas\BrigadasSupport;

/**
 * Base de las pantallas de voluntarios, equipos y puerta a puerta. Reutiliza lo comun de la logistica (404 en HTML,
 * campana activa, traduccion de errores de negocio) y agrega ayudas de presentacion.
 */
abstract class BrigadasWebController extends LogisticaWebController
{
    /** Quien gestiona brigadas puede registrar visitas en cualquier territorio de la campana. */
    protected function alcanceCompleto(Request $request): bool
    {
        return $this->puede($request, 'brigadas.manage');
    }

    /** Mensajes de un ValidationException en una sola frase. */
    protected static function mensajes(ValidationException $e): string
    {
        $mensajes = [];

        foreach ($e->errors() as $lista) {
            foreach ($lista as $m) {
                $mensajes[] = $m;
            }
        }

        return implode(' ', array_unique($mensajes)) ?: 'Revisa los datos.';
    }

    /** Respuesta JSON de un error de validacion (las pantallas que usan fetch). */
    protected static function errorJson(ValidationException $e): Response
    {
        return Response::error(self::mensajes($e), 422, $e->errors());
    }

    protected static function insigniaResultado(string $resultado): string
    {
        return self::insignia(BrigadasSupport::RESULTADOS[$resultado] ?? $resultado, match ($resultado) {
            'contactado' => 'exito',
            'ausente', 'volver' => 'aviso',
            'rechazo', 'direccion_invalida' => 'error',
            default => 'neutro',
        });
    }

    protected static function insigniaTerritorio(string $estado): string
    {
        return self::insignia(BrigadasSupport::ESTADOS_TERRITORIO[$estado] ?? $estado, match ($estado) {
            'terminado' => 'exito',
            'en_curso' => 'info',
            default => 'neutro',
        });
    }

    /** Fecha y hora corta: 2026-12-08 14:30:00 -> 08/12/2026 14:30. */
    public static function fechaHora(?string $valor): string
    {
        if ($valor === null || $valor === '') {
            return '—';
        }

        return self::fechaCorta($valor) . ' ' . substr($valor, 11, 5);
    }

    /**
     * Opciones de municipios para un selector.
     *
     * @return list<array{valor: string, texto: string}>
     */
    protected function opcionesMunicipios(): array
    {
        $filas = \App\Core\Database::connection()->select(
            'SELECT m.`id`, m.`nombre`, d.`nombre` AS departamento FROM `municipios` m LEFT JOIN `departamentos` d ON d.`id` = m.`departamento_id`'
            . ' ORDER BY m.`nombre` LIMIT 2000'
        );

        return array_map(static fn (array $f): array => [
            'valor' => (string) $f['id'],
            'texto' => (string) $f['nombre'] . ($f['departamento'] !== null ? ' (' . $f['departamento'] . ')' : ''),
        ], $filas);
    }

    /**
     * Puestos de votacion de los municipios (los mas usados) para el selector del territorio.
     *
     * @return list<array{valor: string, texto: string}>
     */
    protected function opcionesPuestos(?int $municipioId = null): array
    {
        $sql = 'SELECT `id`, `nombre` FROM `puestos_votacion`';
        $bind = [];

        if ($municipioId !== null && $municipioId > 0) {
            $sql .= ' WHERE `municipio_id` = ?';
            $bind[] = $municipioId;
        }

        $filas = \App\Core\Database::connection()->select($sql . ' ORDER BY `nombre` LIMIT 1500', $bind);

        return array_map(static fn (array $f): array => ['valor' => (string) $f['id'], 'texto' => (string) $f['nombre']], $filas);
    }
}
