<?php

declare(strict_types=1);

namespace App\Services\CallCenter;

use App\Core\Database;
use App\Core\Dates;
use App\Core\ValidationException;
use App\Services\Auditoria;

/**
 * Guiones de llamada: el texto que el operador lee (con campos simples {nombre}, {apellido}, {municipio}, {barrio},
 * {puesto}) y sus preguntas, con respuestas cerradas opcionales.
 *
 * Formato de las preguntas al escribirlas (una por linea):
 *   Hay alguien en casa que vote?
 *   Como califica la gestion? : Buena | Regular | Mala
 * Lo que va tras ":" son las opciones (separadas por "|"); sin ":" la respuesta es libre.
 */
final class GuionLlamadaService
{
    public const MAX_PREGUNTAS = 20;
    public const MAX_OPCIONES = 10;

    /** Campos que el texto del guion puede usar. */
    public const CAMPOS = ['nombre', 'apellido', 'nombre_completo', 'municipio', 'barrio', 'puesto'];

    /** @return list<array<string, mixed>> */
    public function listar(int $campanaId, string $q = ''): array
    {
        $bind = [$campanaId];
        $cond = '';

        if ($q !== '') {
            $cond = ' AND g.titulo LIKE ?';
            $bind[] = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q) . '%';
        }

        return Database::connection()->select(
            "SELECT g.*, (SELECT COUNT(*) FROM `campanas_llamadas` c WHERE c.guion_id = g.id) AS campanas
             FROM `guiones_llamada` g WHERE g.campana_id = ?{$cond} ORDER BY g.activo DESC, g.titulo ASC LIMIT 500",
            $bind
        );
    }

    /** @return array<string, mixed>|null null si no existe o es de otra campana */
    public function obtener(int $campanaId, int $id): ?array
    {
        $g = Database::connection()->selectOne('SELECT * FROM `guiones_llamada` WHERE `id` = ? AND `campana_id` = ?', [$id, $campanaId]);

        if ($g === null) {
            return null;
        }

        $g['preguntas'] = self::decodificarPreguntas($g['preguntas'] ?? null);

        return $g;
    }

    /**
     * @param array<string, mixed> $datos titulo, texto, preguntas_texto (y/o preguntas ya estructuradas), activo
     * @return array<string, mixed>
     * @throws ValidationException
     */
    public function crear(int $campanaId, array $datos, ?int $userId): array
    {
        [$titulo, $texto, $preguntas] = $this->validar($datos);
        $ahora = Dates::nowString();
        $id = Database::connection()->insert(
            'INSERT INTO `guiones_llamada` (`campana_id`, `titulo`, `texto`, `preguntas`, `activo`, `created_by`, `created_at`, `updated_at`) VALUES (?, ?, ?, ?, 1, ?, ?, ?)',
            [$campanaId, $titulo, $texto, json_encode($preguntas, JSON_UNESCAPED_UNICODE), $userId, $ahora, $ahora]
        );

        Auditoria::registrar('callcenter.guion.crear', 'guion_llamada', $id, ['campana_id' => $campanaId, 'titulo' => $titulo]);

        return (array) $this->obtener($campanaId, $id);
    }

    /**
     * @param array<string, mixed> $datos
     * @return array<string, mixed>|null null si no existe o es de otra campana
     * @throws ValidationException
     */
    public function actualizar(int $campanaId, int $id, array $datos, ?int $userId): ?array
    {
        if ($this->obtener($campanaId, $id) === null) {
            return null;
        }

        [$titulo, $texto, $preguntas] = $this->validar($datos);
        Database::connection()->affectingStatement(
            'UPDATE `guiones_llamada` SET `titulo` = ?, `texto` = ?, `preguntas` = ?, `updated_at` = ? WHERE `id` = ? AND `campana_id` = ?',
            [$titulo, $texto, json_encode($preguntas, JSON_UNESCAPED_UNICODE), Dates::nowString(), $id, $campanaId]
        );

        Auditoria::registrar('callcenter.guion.actualizar', 'guion_llamada', $id, ['campana_id' => $campanaId]);

        return $this->obtener($campanaId, $id);
    }

    public function cambiarActivo(int $campanaId, int $id, bool $activo): bool
    {
        $n = Database::connection()->affectingStatement(
            'UPDATE `guiones_llamada` SET `activo` = ?, `updated_at` = ? WHERE `id` = ? AND `campana_id` = ?',
            [$activo ? 1 : 0, Dates::nowString(), $id, $campanaId]
        );

        if ($n > 0) {
            Auditoria::registrar($activo ? 'callcenter.guion.activar' : 'callcenter.guion.desactivar', 'guion_llamada', $id, ['campana_id' => $campanaId]);
        }

        return $n > 0;
    }

    /** Guiones activos como opciones de un select. @return list<array{valor: string, texto: string}> */
    public function opciones(int $campanaId): array
    {
        return array_map(
            static fn (array $g): array => ['valor' => (string) $g['id'], 'texto' => (string) $g['titulo']],
            Database::connection()->select('SELECT `id`, `titulo` FROM `guiones_llamada` WHERE `campana_id` = ? AND `activo` = 1 ORDER BY `titulo` LIMIT 500', [$campanaId])
        );
    }

    /**
     * Sustituye los campos {nombre}... con los datos del votante. Un campo que no existe se deja tal cual.
     *
     * @param array<string, mixed> $votante nombre, apellido, nombre_completo, municipio, barrio, puesto
     */
    public static function resolver(string $texto, array $votante): string
    {
        $mapa = [];

        foreach (self::CAMPOS as $campo) {
            $mapa['{' . $campo . '}'] = trim((string) ($votante[$campo] ?? ''));
        }

        return strtr($texto, $mapa);
    }

    /**
     * Convierte el texto de preguntas del formulario en la estructura guardada.
     *
     * @return list<array{clave: string, texto: string, opciones: list<string>}>
     * @throws ValidationException
     */
    public static function parsearPreguntas(string $texto): array
    {
        $preguntas = [];

        foreach (preg_split('/\R/u', $texto) ?: [] as $linea) {
            $linea = trim($linea);

            if ($linea === '') {
                continue;
            }

            $opciones = [];

            if (str_contains($linea, ':')) {
                [$enunciado, $resto] = array_map('trim', explode(':', $linea, 2));
                $opciones = array_values(array_unique(array_filter(array_map('trim', explode('|', $resto)), static fn (string $o): bool => $o !== '')));
            } else {
                $enunciado = $linea;
            }

            if ($enunciado === '') {
                continue;
            }

            if (mb_strlen($enunciado) > 250) {
                throw new ValidationException(['preguntas_texto' => ['Cada pregunta puede tener hasta 250 caracteres.']]);
            }

            if (count($opciones) > self::MAX_OPCIONES) {
                throw new ValidationException(['preguntas_texto' => ['Cada pregunta admite hasta ' . self::MAX_OPCIONES . ' respuestas cerradas.']]);
            }

            foreach ($opciones as $o) {
                if (mb_strlen($o) > 80) {
                    throw new ValidationException(['preguntas_texto' => ['Cada respuesta cerrada puede tener hasta 80 caracteres.']]);
                }
            }

            $preguntas[] = ['clave' => 'p' . (count($preguntas) + 1), 'texto' => $enunciado, 'opciones' => $opciones];
        }

        if (count($preguntas) > self::MAX_PREGUNTAS) {
            throw new ValidationException(['preguntas_texto' => ['Un guion admite hasta ' . self::MAX_PREGUNTAS . ' preguntas.']]);
        }

        return $preguntas;
    }

    /** Inverso de parsearPreguntas(), para llenar el formulario de edicion. */
    public static function preguntasATexto(mixed $preguntas): string
    {
        $lineas = [];

        foreach (self::decodificarPreguntas($preguntas) as $p) {
            $lineas[] = $p['texto'] . ($p['opciones'] === [] ? '' : ' : ' . implode(' | ', $p['opciones']));
        }

        return implode("\n", $lineas);
    }

    /** @return list<array{clave: string, texto: string, opciones: list<string>}> */
    public static function decodificarPreguntas(mixed $valor): array
    {
        $lista = is_string($valor) ? json_decode($valor, true) : $valor;

        if (!is_array($lista)) {
            return [];
        }

        $r = [];

        foreach ($lista as $p) {
            if (is_array($p) && isset($p['clave'], $p['texto'])) {
                $r[] = [
                    'clave' => (string) $p['clave'],
                    'texto' => (string) $p['texto'],
                    'opciones' => array_values(array_map('strval', (array) ($p['opciones'] ?? []))),
                ];
            }
        }

        return $r;
    }

    /**
     * @param array<string, mixed> $datos
     * @return array{0: string, 1: string, 2: list<array{clave: string, texto: string, opciones: list<string>}>}
     * @throws ValidationException
     */
    private function validar(array $datos): array
    {
        $errores = [];
        $titulo = trim((string) ($datos['titulo'] ?? ''));
        $texto = trim((string) ($datos['texto'] ?? ''));

        if ($titulo === '' || mb_strlen($titulo) > 150) {
            $errores['titulo'] = ['El titulo es obligatorio (hasta 150 caracteres).'];
        }

        if ($texto === '' || mb_strlen($texto) > 5000) {
            $errores['texto'] = ['El texto del guion es obligatorio (hasta 5000 caracteres).'];
        }

        $preguntas = [];

        try {
            $preguntas = self::parsearPreguntas((string) ($datos['preguntas_texto'] ?? ''));
        } catch (ValidationException $e) {
            $errores += $e->errors();
        }

        if ($errores !== []) {
            throw new ValidationException($errores);
        }

        return [$titulo, $texto, $preguntas];
    }
}
