<?php

declare(strict_types=1);

namespace App\Services\Logistica;

use App\Core\Database;
use App\Core\Dates;
use App\Models\Gasto;
use App\Models\TopeLegal;

/**
 * Crea el gasto de campana que respalda un costo de logistica (combustible, reembolso, refrigerios).
 *
 * El gasto nace en estado 'pendiente' (igual que uno registrado a mano en el modulo de Gastos): solo cuenta para el
 * tope legal cuando alguien con permiso lo aprueba alli. Si al registrarlo se excederia el tope, queda marcado
 * para validacion, con la misma regla que el modulo de Gastos.
 */
final class GastoEnlaceService
{
    /**
     * @param array{categoria: string, subcategoria: string, descripcion: string, monto: float, fecha: string, proveedor?: string|null, nit?: string|null, factura?: string|null, origen: string} $g
     * @return int id del gasto creado
     */
    public static function crear(int $campanaId, array $g, int $responsableId): int
    {
        $tope = TopeLegal::deCampana($campanaId);
        $limite = $tope === null ? 0.0 : (float) $tope->getAttribute('tope_gastos');
        $aprobado = (float) (Database::connection()->selectOne(
            "SELECT COALESCE(SUM(`monto`), 0) AS total FROM `gastos` WHERE `campana_id` = ? AND `estado` = 'aprobado' AND `deleted_at` IS NULL",
            [$campanaId]
        )['total'] ?? 0);
        $excede = $limite > 0 && ($aprobado + $g['monto']) > $limite;

        $gasto = Gasto::create([
            'campana_id' => $campanaId,
            'responsable_id' => $responsableId,
            'categoria' => $g['categoria'],
            'subcategoria' => mb_substr($g['subcategoria'], 0, 100),
            'descripcion' => mb_substr($g['descripcion'], 0, 500),
            'monto' => $g['monto'],
            'moneda' => 'COP',
            'fecha_gasto' => $g['fecha'],
            'fecha_registro' => Dates::today(),
            'proveedor' => self::corto($g['proveedor'] ?? null, 200),
            'nit_proveedor' => self::corto($g['nit'] ?? null, 20),
            'numero_factura' => self::corto($g['factura'] ?? null, 100),
            'estado' => 'pendiente',
            'requiere_validacion' => $excede,
            'observaciones_validacion' => $excede
                ? 'El gasto excederia el tope legal de gastos'
                : null,
            'notas_aprobacion' => 'Generado desde logistica: ' . $g['origen'],
        ]);

        return (int) $gasto->getKey();
    }

    private static function corto(?string $valor, int $max): ?string
    {
        return $valor === null || trim($valor) === '' ? null : mb_substr(trim($valor), 0, $max);
    }
}
