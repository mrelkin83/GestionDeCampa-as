<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;

/**
 * Territorio del tablero del Dia D: opciones para el selector en cascada
 * (Departamento > Municipio > Comuna > Puesto > Mesa) acotadas al territorio del cargo, la cadena de
 * ancestros de un ambito y el ambito por omision de un cargo (su circunscripcion).
 */
final class TerritorioTableroService
{
    public const NIVELES = ['departamento', 'municipio', 'comuna', 'puesto', 'mesa'];

    /** Tope de filas por lista (un municipio grande tiene ~1.000 puestos). */
    private const MAX_OPCIONES = 1000;

    /** Nivel del selector a ambito de los agregados. */
    private const AMBITO_DE_NIVEL = [
        'departamento' => 'DEPARTAMENTO', 'municipio' => 'MUNICIPIO', 'comuna' => 'COMUNA', 'puesto' => 'PUESTO', 'mesa' => 'MESA',
    ];

    public static function ambitoDeNivel(string $nivel): ?string
    {
        return self::AMBITO_DE_NIVEL[$nivel] ?? null;
    }

    /**
     * Opciones de un nivel dentro de su padre, limitadas al territorio del cargo.
     * departamento: sin padre. municipio: padre = departamento. comuna: padre = municipio.
     * puesto: padre = comuna o municipio (padre_tipo). mesa: padre = puesto.
     *
     * @return list<array{id: int, nombre: string}>
     */
    public function opciones(string $nivel, ?int $padre, ?string $padreTipo, ?int $cargoId): array
    {
        $cargo = $cargoId === null ? null : Database::connection()->selectOne(
            'SELECT c.`departamento_id`, c.`municipio_id`, c.`zona_electoral_id`, mu.`departamento_id` AS municipio_departamento'
            . ' FROM `election_positions` c LEFT JOIN `municipios` mu ON mu.`id` = c.`municipio_id` WHERE c.`id` = ?',
            [$cargoId]
        );
        $depCargo = $cargo === null ? null : ($cargo['departamento_id'] ?? $cargo['municipio_departamento']);
        $munCargo = $cargo['municipio_id'] ?? null;
        $zonaCargo = $cargo['zona_electoral_id'] ?? null;
        $db = Database::connection();

        switch ($nivel) {
            case 'departamento':
                $sql = 'SELECT `id`, `nombre` FROM `departamentos`' . ($depCargo === null ? '' : ' WHERE `id` = ?') . ' ORDER BY `nombre`';
                $filas = $db->select($sql, $depCargo === null ? [] : [(int) $depCargo]);

                break;
            case 'municipio':
                if ($padre === null) {
                    return [];
                }

                $filas = $db->select(
                    'SELECT `id`, `nombre` FROM `municipios` WHERE `departamento_id` = ?' . ($munCargo === null ? '' : ' AND `id` = ?') . ' ORDER BY `nombre`',
                    $munCargo === null ? [$padre] : [$padre, (int) $munCargo]
                );

                break;
            case 'comuna':
                if ($padre === null) {
                    return [];
                }

                $filas = $db->select(
                    'SELECT `id`, CONCAT(UPPER(SUBSTRING(`tipo`, 1, 1)), SUBSTRING(`tipo`, 2), \' \', `nombre`) AS nombre FROM `zonas_electorales`'
                    . ' WHERE `municipio_id` = ?' . ($zonaCargo === null ? '' : ' AND `id` = ?') . ' ORDER BY `tipo`, `numero`, `nombre`',
                    $zonaCargo === null ? [$padre] : [$padre, (int) $zonaCargo]
                );

                break;
            case 'puesto':
                if ($padre === null) {
                    return [];
                }

                $porComuna = $padreTipo === 'comuna';
                $sql = 'SELECT `id`, `nombre` FROM `puestos_votacion` WHERE ' . ($porComuna ? '`zona_electoral_id`' : '`municipio_id`') . ' = ?';
                $bind = [$padre];

                if ($zonaCargo !== null) {
                    $sql .= ' AND `zona_electoral_id` = ?';
                    $bind[] = (int) $zonaCargo;
                }

                $filas = $db->select($sql . ' ORDER BY `nombre` LIMIT ' . self::MAX_OPCIONES, $bind);

                break;
            case 'mesa':
                if ($padre === null) {
                    return [];
                }

                $filas = array_map(static fn (array $f): array => ['id' => $f['id'], 'nombre' => 'Mesa ' . $f['numero']], $db->select(
                    'SELECT `id`, `numero` FROM `mesas` WHERE `puesto_votacion_id` = ? ORDER BY CAST(`numero` AS UNSIGNED), `numero` LIMIT ' . self::MAX_OPCIONES,
                    [$padre]
                ));

                break;
            default:
                return [];
        }

        return array_map(static fn (array $f): array => ['id' => (int) $f['id'], 'nombre' => (string) $f['nombre']], $filas);
    }

    /**
     * Ancestros de un ambito, para preseleccionar el selector. Las claves siguen NIVELES; lo que no aplica
     * (comuna de un puesto sin zona) es null.
     *
     * @return array<string, int|null>
     */
    public function cadena(string $ambito, int $id): array
    {
        $cadena = array_fill_keys(self::NIVELES, null);
        $db = Database::connection();

        $fila = match ($ambito) {
            'MESA' => $db->selectOne(
                'SELECT m.`id` AS mesa, p.`id` AS puesto, p.`zona_electoral_id` AS comuna, mu.`id` AS municipio, mu.`departamento_id` AS departamento'
                . ' FROM `mesas` m INNER JOIN `puestos_votacion` p ON p.`id` = m.`puesto_votacion_id`'
                . ' INNER JOIN `municipios` mu ON mu.`id` = p.`municipio_id` WHERE m.`id` = ?',
                [$id]
            ),
            'PUESTO' => $db->selectOne(
                'SELECT NULL AS mesa, p.`id` AS puesto, p.`zona_electoral_id` AS comuna, mu.`id` AS municipio, mu.`departamento_id` AS departamento'
                . ' FROM `puestos_votacion` p INNER JOIN `municipios` mu ON mu.`id` = p.`municipio_id` WHERE p.`id` = ?',
                [$id]
            ),
            'COMUNA' => $db->selectOne(
                'SELECT NULL AS mesa, NULL AS puesto, z.`id` AS comuna, mu.`id` AS municipio, mu.`departamento_id` AS departamento'
                . ' FROM `zonas_electorales` z INNER JOIN `municipios` mu ON mu.`id` = z.`municipio_id` WHERE z.`id` = ?',
                [$id]
            ),
            'MUNICIPIO' => $db->selectOne(
                'SELECT NULL AS mesa, NULL AS puesto, NULL AS comuna, `id` AS municipio, `departamento_id` AS departamento FROM `municipios` WHERE `id` = ?',
                [$id]
            ),
            'DEPARTAMENTO' => $db->selectOne(
                'SELECT NULL AS mesa, NULL AS puesto, NULL AS comuna, NULL AS municipio, `id` AS departamento FROM `departamentos` WHERE `id` = ?',
                [$id]
            ),
            default => null,
        };

        if ($fila === null) {
            return $cadena;
        }

        foreach (self::NIVELES as $nivel) {
            $cadena[$nivel] = isset($fila[$nivel]) ? (int) $fila[$nivel] : null;
        }

        return $cadena;
    }

    /**
     * Ambito por omision de un cargo: su circunscripcion (comuna de la JAL, municipio del concejo y la
     * alcaldia, departamento de la asamblea y la gobernacion). Sin territorio, el departamento de la campana.
     *
     * @return array{0: string, 1: int}|null
     */
    public function ambitoPorOmision(int $cargoId, ?int $departamentoCampana): ?array
    {
        $cargo = Database::connection()->selectOne(
            'SELECT `departamento_id`, `municipio_id`, `zona_electoral_id` FROM `election_positions` WHERE `id` = ?',
            [$cargoId]
        );

        if ($cargo !== null) {
            $circ = ResultadosPreconteoService::circunscripcion($cargo);

            if ($circ !== null) {
                return $circ;
            }
        }

        return $departamentoCampana !== null && $departamentoCampana > 0 ? ['DEPARTAMENTO', $departamentoCampana] : null;
    }
}
