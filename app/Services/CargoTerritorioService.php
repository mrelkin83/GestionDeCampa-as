<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\ValidationException;

/**
 * Territorio de un cargo electoral.
 *
 * `election_positions.departamento_id` y `municipio_id` NULL significan que
 * el cargo aplica a todo el pais. Un cargo municipal (la Alcaldia de Arauca)
 * solo aplica a las mesas de ese municipio y uno departamental, a las del
 * departamento. Si trae las dos columnas, las dos deben cumplirse.
 *
 * Lo usan la captura del acta (rechaza con 422 un cargo que no aplica), la
 * lista de mesas del testigo, el catalogo de cargos, los agregados y el CRUD
 * de elecciones.
 */
final class CargoTerritorioService
{
    /** ¿El cargo aplica a la mesa? Falso si la mesa o el cargo no existen. */
    public function aplicaAMesa(int $cargoId, int $mesaId): bool
    {
        $fila = Database::connection()->selectOne(
            'SELECT c.`departamento_id` AS c_dep, c.`municipio_id` AS c_mun, c.`zona_electoral_id` AS c_zona,'
            . ' mu.`id` AS m_mun, mu.`departamento_id` AS m_dep, p.`zona_electoral_id` AS m_zona'
            . ' FROM `election_positions` c, `mesas` m'
            . ' INNER JOIN `puestos_votacion` p ON p.`id` = m.`puesto_votacion_id`'
            . ' INNER JOIN `municipios` mu ON mu.`id` = p.`municipio_id`'
            . ' WHERE c.`id` = ? AND m.`id` = ?',
            [$cargoId, $mesaId]
        );

        if ($fila === null) {
            // Mesa sin municipio resoluble: solo aplican los cargos sin territorio.
            $cargo = Database::connection()->selectOne(
                'SELECT `departamento_id`, `municipio_id`, `zona_electoral_id` FROM `election_positions` WHERE `id` = ?',
                [$cargoId]
            );

            return $cargo !== null && $cargo['departamento_id'] === null && $cargo['municipio_id'] === null
                && $cargo['zona_electoral_id'] === null;
        }

        // Un cargo con comuna (JAL) solo aplica a las mesas de los puestos de esa comuna.
        return ($fila['c_mun'] === null || (int) $fila['c_mun'] === (int) $fila['m_mun'])
            && ($fila['c_dep'] === null || (int) $fila['c_dep'] === (int) $fila['m_dep'])
            && ($fila['c_zona'] === null || ($fila['m_zona'] !== null && (int) $fila['c_zona'] === (int) $fila['m_zona']));
    }

    /**
     * Cargos (de las elecciones activas o de una concreta) que aplican a una mesa.
     *
     * @return list<array<string, mixed>> id, tipo, nombre, nivel, election_id
     */
    public function cargosDeMesa(int $mesaId, ?int $eleccionId = null): array
    {
        $sql = 'SELECT c.`id`, c.`tipo`, c.`nombre`, c.`nivel`, c.`election_id`'
            . ' FROM `election_positions` c'
            . ' INNER JOIN `elections` e ON e.`id` = c.`election_id`'
            . ' INNER JOIN `mesas` m ON m.`id` = ?'
            . ' INNER JOIN `puestos_votacion` p ON p.`id` = m.`puesto_votacion_id`'
            . ' INNER JOIN `municipios` mu ON mu.`id` = p.`municipio_id`'
            . ' WHERE (c.`municipio_id` IS NULL OR c.`municipio_id` = mu.`id`)'
            . '   AND (c.`departamento_id` IS NULL OR c.`departamento_id` = mu.`departamento_id`)'
            . '   AND (c.`zona_electoral_id` IS NULL OR c.`zona_electoral_id` = p.`zona_electoral_id`)';
        $bindings = [$mesaId];

        if ($eleccionId !== null) {
            $sql .= ' AND c.`election_id` = ?';
            $bindings[] = $eleccionId;
        } else {
            $sql .= ' AND e.`activa` = 1';
        }

        return Database::connection()->select($sql . ' ORDER BY c.`nivel`, c.`nombre`', $bindings);
    }

    /**
     * Valida y normaliza el territorio recibido al crear o editar un cargo.
     * Si llega solo el municipio, el departamento se completa con el suyo.
     *
     * @param array<string, mixed> $datos
     * @return array{departamento_id: int|null, municipio_id: int|null}
     * @throws ValidationException 422 si no existen o no son coherentes
     */
    public function normalizar(array $datos): array
    {
        $departamento = $this->entero($datos['departamento_id'] ?? null);
        $municipio = $this->entero($datos['municipio_id'] ?? null);
        $db = Database::connection();

        if ($departamento !== null
            && $db->selectOne('SELECT 1 AS ok FROM `departamentos` WHERE `id` = ?', [$departamento]) === null
        ) {
            throw new ValidationException(['departamento_id' => ['El departamento no existe.']]);
        }

        if ($municipio !== null) {
            $fila = $db->selectOne('SELECT `departamento_id` FROM `municipios` WHERE `id` = ?', [$municipio]);

            if ($fila === null) {
                throw new ValidationException(['municipio_id' => ['El municipio no existe.']]);
            }

            if ($departamento !== null && $departamento !== (int) $fila['departamento_id']) {
                throw new ValidationException(['municipio_id' => ['El municipio no pertenece al departamento indicado.']]);
            }

            $departamento = (int) $fila['departamento_id'];
        }

        return ['departamento_id' => $departamento, 'municipio_id' => $municipio];
    }

    /** Tipos de cargo que son corporaciones (se eligen por lista con reparto de curules). */
    public const TIPOS_CORPORACION = ['concejo', 'asamblea', 'jal', 'edil'];

    /**
     * 'uninominal' o 'corporacion': el valor guardado en tipo_eleccion o, si es NULL, el que se deduce
     * del tipo del cargo (concejo, asamblea, jal y edil son corporaciones).
     */
    public static function tipoEleccion(string $tipo, ?string $explicito): string
    {
        if ($explicito === 'uninominal' || $explicito === 'corporacion') {
            return $explicito;
        }

        return in_array(strtolower($tipo), self::TIPOS_CORPORACION, true) ? 'corporacion' : 'uninominal';
    }

    /** El cargo es una JAL (o edil): su circunscripcion es una comuna o corregimiento. */
    public static function exigeComuna(string $tipo): bool
    {
        return in_array(strtolower($tipo), ['jal', 'edil'], true);
    }

    /**
     * Valida la comuna (zona electoral) de un cargo: debe existir y pertenecer al municipio del cargo.
     * Devuelve su id o null si no se indico.
     *
     * @param array<string, mixed> $datos
     * @throws ValidationException 422
     */
    public function normalizarZona(array $datos, ?int $municipioId): ?int
    {
        $zona = $this->entero($datos['zona_electoral_id'] ?? null);

        if ($zona === null) {
            return null;
        }

        $fila = Database::connection()->selectOne('SELECT `municipio_id` FROM `zonas_electorales` WHERE `id` = ?', [$zona]);

        if ($fila === null) {
            throw new ValidationException(['zona_electoral_id' => ['La comuna o corregimiento no existe.']]);
        }

        if ($municipioId !== null && (int) $fila['municipio_id'] !== $municipioId) {
            throw new ValidationException(['zona_electoral_id' => ['La comuna no pertenece al municipio del cargo.']]);
        }

        return $zona;
    }

    /** Descripcion corta del ambito del cargo ("Todo el pais", "Arauca", "Arauca / Arauca"). */
    public function etiqueta(?int $departamentoId, ?int $municipioId): string
    {
        $db = Database::connection();

        if ($municipioId !== null) {
            $fila = $db->selectOne(
                'SELECT mu.`nombre` AS municipio, d.`nombre` AS departamento FROM `municipios` mu'
                . ' LEFT JOIN `departamentos` d ON d.`id` = mu.`departamento_id` WHERE mu.`id` = ?',
                [$municipioId]
            );

            return $fila === null ? 'Municipio ' . $municipioId : $fila['municipio'] . ' (' . $fila['departamento'] . ')';
        }

        if ($departamentoId !== null) {
            $fila = $db->selectOne('SELECT `nombre` FROM `departamentos` WHERE `id` = ?', [$departamentoId]);

            return $fila === null ? 'Departamento ' . $departamentoId : (string) $fila['nombre'];
        }

        return 'Todo el pais';
    }

    private function entero(mixed $valor): ?int
    {
        if ($valor === null || $valor === '' || $valor === false) {
            return null;
        }

        return is_numeric($valor) && (int) $valor > 0 ? (int) $valor : null;
    }
}
