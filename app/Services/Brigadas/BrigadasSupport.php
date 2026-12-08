<?php

declare(strict_types=1);

namespace App\Services\Brigadas;

use App\Core\Database;
use App\Core\ValidationException;
use App\Services\ConsentimientoService;

/**
 * Utilidades comunes de voluntarios, equipos y puerta a puerta: catalogos de valores, normalizacion de
 * direcciones y de habilidades, y comprobaciones de pertenencia a la campana.
 */
final class BrigadasSupport
{
    /** Habilidades de un voluntario (valores del SET de la base) y su etiqueta. */
    public const HABILIDADES = [
        'brigadista' => 'Brigadista',
        'conductor' => 'Conductor',
        'testigo' => 'Testigo',
        'logistica' => 'Logística',
        'digital' => 'Digital',
        'juridico' => 'Jurídico',
        'call_center' => 'Call center',
        'otro' => 'Otro',
    ];

    public const TIPOS_EQUIPO = [
        'territorial' => 'Territorial',
        'puerta_a_puerta' => 'Puerta a puerta',
        'logistica' => 'Logística',
        'testigos' => 'Testigos',
        'comunicaciones' => 'Comunicaciones',
        'otro' => 'Otro',
    ];

    public const ESTADOS_TERRITORIO = [
        'pendiente' => 'Pendiente',
        'en_curso' => 'En curso',
        'terminado' => 'Terminado',
    ];

    public const RESULTADOS = [
        'contactado' => 'Contactado',
        'ausente' => 'Ausente',
        'rechazo' => 'Rechazo',
        'direccion_invalida' => 'Dirección inválida',
        'volver' => 'Volver',
    ];

    /** Medios de consentimiento validos (los del CRM, que ya incluyen 'puerta_a_puerta'). */
    public static function medios(): array
    {
        return ConsentimientoService::MEDIOS;
    }

    /**
     * Normaliza habilidades (lista, texto separado por coma, punto y coma o barra) al valor del SET de MySQL.
     * Lanza ValidationException si alguna no existe.
     */
    public static function habilidadesComoSet(mixed $valor): string
    {
        if ($valor === null || $valor === '') {
            return '';
        }

        $lista = is_array($valor) ? $valor : (preg_split('/[,;|]+/', (string) $valor) ?: []);
        $limpias = [];

        foreach ($lista as $h) {
            $h = self::clave((string) $h);

            if ($h === '') {
                continue;
            }

            if (!isset(self::HABILIDADES[$h])) {
                throw new ValidationException(['habilidades' => ["La habilidad \"{$h}\" no existe. Usa: " . implode(', ', array_keys(self::HABILIDADES)) . '.']]);
            }

            $limpias[$h] = true;
        }

        // Orden estable (el del SET) para comparar y mostrar siempre igual.
        return implode(',', array_values(array_intersect(array_keys(self::HABILIDADES), array_keys($limpias))));
    }

    /** @return list<string> */
    public static function habilidadesLista(?string $set): array
    {
        return $set === null || $set === '' ? [] : explode(',', $set);
    }

    public static function etiquetaHabilidades(?string $set): string
    {
        $etiquetas = array_map(static fn (string $h): string => self::HABILIDADES[$h] ?? $h, self::habilidadesLista($set));

        return $etiquetas === [] ? '—' : implode(', ', $etiquetas);
    }

    /** "Cámara de Comercio" -> "camara_de_comercio" (para comparar nombres de habilidades escritos a mano). */
    private static function clave(string $texto): string
    {
        $t = mb_strtolower(trim($texto));
        $t = strtr($t, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n']);
        $t = (string) preg_replace('/[\s\-]+/', '_', $t);

        return match ($t) {
            'call', 'callcenter', 'call_center' => 'call_center',
            default => $t,
        };
    }

    /**
     * Direccion normalizada para contar viviendas distintas: minusculas, sin tildes ni signos, espacios simples,
     * "numero", "no." y "#" iguales. Maximo 120 caracteres.
     */
    public static function claveDireccion(string $direccion): string
    {
        $t = mb_strtolower(trim($direccion));
        $t = strtr($t, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n']);
        $t = (string) preg_replace('/\b(numero|no|nro)\b\.?/u', '#', $t);
        $t = (string) preg_replace('/[^a-z0-9#]+/u', ' ', $t);
        $t = trim((string) preg_replace('/\s+/', ' ', $t));

        return mb_substr($t, 0, 120);
    }

    /** Normaliza '' a null y recorta textos. */
    public static function limpiar(mixed $valor): mixed
    {
        if (is_string($valor)) {
            $valor = trim($valor);

            return $valor === '' ? null : $valor;
        }

        return $valor;
    }

    /** Verdadero si el municipio existe (la geografia es compartida por todas las campanas). */
    public static function municipioExiste(int $municipioId): bool
    {
        return Database::connection()->selectOne('SELECT 1 AS ok FROM `municipios` WHERE `id` = ? LIMIT 1', [$municipioId]) !== null;
    }

    public static function puestoExiste(int $puestoId): bool
    {
        return Database::connection()->selectOne('SELECT 1 AS ok FROM `puestos_votacion` WHERE `id` = ? LIMIT 1', [$puestoId]) !== null;
    }

    /** El usuario existe, esta activo y pertenece a la campana. */
    public static function usuarioDeCampana(int $campanaId, int $userId): bool
    {
        return Database::connection()->selectOne(
            'SELECT 1 AS ok FROM `campana_user` WHERE `campana_id` = ? AND `user_id` = ? AND `is_active` = 1 LIMIT 1',
            [$campanaId, $userId]
        ) !== null;
    }

    public static function escaparLike(string $texto): string
    {
        return '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $texto) . '%';
    }

    /** Fecha Y-m-d real (rechaza 2026-02-31). */
    public static function fechaValida(?string $fecha): bool
    {
        if ($fecha === null || preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $fecha, $m) !== 1) {
            return false;
        }

        return checkdate((int) $m[2], (int) $m[3], (int) $m[1]);
    }

    /** "Si", "sí", "1", "x", "true", "autoriza" -> true. */
    public static function esAfirmativo(mixed $valor): bool
    {
        $t = mb_strtolower(trim((string) $valor));
        $t = strtr($t, ['í' => 'i']);

        return in_array($t, ['si', 's', '1', 'x', 'true', 'verdadero', 'autoriza', 'ok', 'yes'], true);
    }

    /**
     * Condicion SQL de membresia vigente (dos marcadores ? con la fecha de hoy). `hasta` es la fecha de salida: desde ese
     * dia la persona ya no es miembro; `desde` es el primer dia.
     */
    public static function miembroVigenteSql(string $alias = 'em'): string
    {
        return "({$alias}.`desde` IS NULL OR {$alias}.`desde` <= ?) AND ({$alias}.`hasta` IS NULL OR {$alias}.`hasta` > ?)";
    }

    /** Regla de validacion de fecha Y-m-d. */
    public const REGLA_FECHA = 'regex:/^\d{4}-\d{2}-\d{2}$/';
}
