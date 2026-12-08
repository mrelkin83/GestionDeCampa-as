<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Config;
use App\Core\Database;
use App\Core\Dates;
use PDOException;

/**
 * Precios de la IA por modelo (Fase D4) y costo de una llamada.
 *
 * Resolucion: sobrescritura en la BD por proveedor + modelo > config/ia_precios.php
 * por modelo > desconocido. Con precio desconocido el costo se estima con el precio
 * 'conservador' de config/ia_precios.php y se marca desconocido: el presupuesto diario
 * nunca queda por debajo del gasto real por falta de un precio.
 *
 * Los precios fijos por proveedor (columnas precio_*_millon, .env) no intervienen.
 */
final class PreciosIaService
{
    public const FACTOR_CACHE_CREACION = 1.25;
    public const FACTOR_CACHE_LECTURA = 0.10;

    /**
     * Precio de un modelo. $modelos son candidatos en orden de preferencia (p. ej. el
     * que respondio y el que se pidio); gana el primero que tenga precio.
     *
     * @param list<string|null> $modelos
     * @return array{entrada: float, salida: float, origen: string, modelo: string}|null
     */
    public function precio(?int $proveedorId, array $modelos): ?array
    {
        $modelos = array_values(array_filter(array_map(static fn (?string $m): string => trim((string) $m), $modelos), static fn (string $m): bool => $m !== ''));

        $sobrescritos = $proveedorId === null || $proveedorId <= 0 ? [] : $this->sobrescritosDe($proveedorId);
        $defecto = $this->defectos();

        foreach ($modelos as $modelo) {
            $clave = self::coincidir(array_keys($sobrescritos), $modelo);

            if ($clave !== null) {
                return ['entrada' => $sobrescritos[$clave]['entrada'], 'salida' => $sobrescritos[$clave]['salida'], 'origen' => 'proveedor', 'modelo' => $clave];
            }

            $clave = self::coincidir(array_keys($defecto), $modelo);

            if ($clave !== null) {
                return ['entrada' => $defecto[$clave]['entrada'], 'salida' => $defecto[$clave]['salida'], 'origen' => 'defecto', 'modelo' => $clave];
            }
        }

        return null;
    }

    /**
     * Costo de una llamada.
     *
     * @param list<string|null> $modelos
     * @return array{costo: float, desconocido: bool, precio_entrada: float|null, precio_salida: float|null, origen: string}
     */
    public function costo(?int $proveedorId, array $modelos, int $tokensEntrada, int $tokensSalida, int $tokensCacheCreacion = 0, int $tokensCacheLectura = 0): array
    {
        $precio = $this->precio($proveedorId, $modelos);

        if ($precio !== null) {
            return [
                'costo' => self::calcular($tokensEntrada, $tokensSalida, $precio['entrada'], $precio['salida'], $tokensCacheCreacion, $tokensCacheLectura),
                'desconocido' => false,
                'precio_entrada' => $precio['entrada'],
                'precio_salida' => $precio['salida'],
                'origen' => $precio['origen'],
            ];
        }

        $techo = $this->conservador();

        return [
            'costo' => self::calcular($tokensEntrada, $tokensSalida, $techo['entrada'], $techo['salida'], $tokensCacheCreacion, $tokensCacheLectura),
            'desconocido' => true,
            'precio_entrada' => null,
            'precio_salida' => null,
            'origen' => 'desconocido',
        ];
    }

    /**
     * Costo en USD. Los tokens de cache se cobran aparte (la entrada normal NO los incluye):
     * creacion de cache = 1,25 x el precio de entrada; lectura de cache = 0,10 x.
     */
    public static function calcular(int $tokensEntrada, int $tokensSalida, float $precioEntrada, float $precioSalida, int $tokensCacheCreacion = 0, int $tokensCacheLectura = 0): float
    {
        return round(
            ($tokensEntrada / 1_000_000) * $precioEntrada
            + ($tokensSalida / 1_000_000) * $precioSalida
            + ($tokensCacheCreacion / 1_000_000) * $precioEntrada * self::FACTOR_CACHE_CREACION
            + ($tokensCacheLectura / 1_000_000) * $precioEntrada * self::FACTOR_CACHE_LECTURA,
            5
        );
    }

    /** @return array{entrada: float, salida: float} */
    public function conservador(): array
    {
        $c = (array) Config::get('ia_precios.conservador', []);

        return ['entrada' => (float) ($c['entrada'] ?? 15.0), 'salida' => (float) ($c['salida'] ?? 75.0)];
    }

    /**
     * Precios por defecto de config/ia_precios.php; los que tienen null se omiten.
     *
     * @return array<string, array{entrada: float, salida: float}>
     */
    public function defectos(): array
    {
        $mapa = [];

        foreach ((array) Config::get('ia_precios.modelos', []) as $modelo => $p) {
            if (is_array($p) && isset($p['entrada'], $p['salida']) && is_numeric($p['entrada']) && is_numeric($p['salida'])) {
                $mapa[(string) $modelo] = ['entrada' => (float) $p['entrada'], 'salida' => (float) $p['salida']];
            }
        }

        return $mapa;
    }

    /** @return list<string> modelos con entrada en config/ia_precios.php (con o sin precio) */
    public function modelosConocidos(): array
    {
        return array_map('strval', array_keys((array) Config::get('ia_precios.modelos', [])));
    }

    /**
     * Sobrescrituras guardadas, para la pantalla de ajustes.
     *
     * @return list<array{proveedor_id: int, modelo: string, precio_entrada_millon: float, precio_salida_millon: float}>
     */
    public function listar(): array
    {
        $filas = Database::connection()->select(
            'SELECT `proveedor_id`, `modelo`, `precio_entrada_millon`, `precio_salida_millon` FROM `ia_precios_modelo` ORDER BY `proveedor_id`, `modelo`'
        );

        return array_map(static fn (array $f): array => [
            'proveedor_id' => (int) $f['proveedor_id'],
            'modelo' => (string) $f['modelo'],
            'precio_entrada_millon' => (float) $f['precio_entrada_millon'],
            'precio_salida_millon' => (float) $f['precio_salida_millon'],
        ], $filas);
    }

    /**
     * Guarda (o con ambos precios null, borra) la sobrescritura de un proveedor + modelo.
     *
     * @throws ProveedorIaException
     */
    public function guardar(int $proveedorId, string $modelo, ?float $entrada, ?float $salida): void
    {
        $modelo = trim($modelo);

        if ($modelo === '' || mb_strlen($modelo) > 150) {
            throw new ProveedorIaException('El modelo es obligatorio (maximo 150 caracteres).', 422);
        }

        if ($entrada === null && $salida === null) {
            Database::connection()->affectingStatement(
                'DELETE FROM `ia_precios_modelo` WHERE `proveedor_id` = ? AND `modelo` = ?',
                [$proveedorId, $modelo]
            );

            return;
        }

        if ($entrada === null || $salida === null || $entrada < 0 || $salida < 0) {
            throw new ProveedorIaException('Indica los dos precios (entrada y salida), no negativos, o ninguno para borrar la sobrescritura.', 422);
        }

        $existe = Database::connection()->selectOne('SELECT `id` FROM `ia_proveedores` WHERE `id` = ?', [$proveedorId]);

        if ($existe === null) {
            throw new ProveedorIaException('Proveedor no encontrado.', 404);
        }

        $ahora = Dates::nowString();

        try {
            Database::connection()->statement(
                'INSERT INTO `ia_precios_modelo` (`proveedor_id`, `modelo`, `precio_entrada_millon`, `precio_salida_millon`, `created_at`, `updated_at`)'
                . ' VALUES (?, ?, ?, ?, ?, ?)'
                . ' ON DUPLICATE KEY UPDATE `precio_entrada_millon` = VALUES(`precio_entrada_millon`),'
                . ' `precio_salida_millon` = VALUES(`precio_salida_millon`), `updated_at` = VALUES(`updated_at`)',
                [$proveedorId, $modelo, $entrada, $salida, $ahora, $ahora]
            );
        } catch (PDOException $e) {
            throw new ProveedorIaException('No se pudo guardar el precio.', 500);
        }
    }

    /** @return array<string, array{entrada: float, salida: float}> */
    private function sobrescritosDe(int $proveedorId): array
    {
        $mapa = [];

        foreach (Database::connection()->select(
            'SELECT `modelo`, `precio_entrada_millon`, `precio_salida_millon` FROM `ia_precios_modelo` WHERE `proveedor_id` = ?',
            [$proveedorId]
        ) as $f) {
            $mapa[(string) $f['modelo']] = ['entrada' => (float) $f['precio_entrada_millon'], 'salida' => (float) $f['precio_salida_millon']];
        }

        return $mapa;
    }

    /**
     * Clave que casa con el modelo: igual (sin importar mayusculas ni los adornos de Bedrock/Vertex) o prefijo mas largo.
     *
     * @param list<string|int> $claves
     */
    public static function coincidir(array $claves, string $modelo): ?string
    {
        // Bedrock y Vertex adornan el id (anthropic., us., global., ARN, @version): mismo precio de lista.
        $modelo = ProveedorNube::normalizarModelo($modelo);
        $mejor = null;

        foreach ($claves as $clave) {
            $clave = (string) $clave;
            $minus = ProveedorNube::normalizarModelo($clave);

            if ($minus !== '' && str_starts_with($modelo, $minus) && ($mejor === null || strlen($clave) > strlen($mejor))) {
                $mejor = $clave;
            }
        }

        return $mejor;
    }
}
