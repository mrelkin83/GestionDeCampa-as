<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Config;
use App\Core\Database;
use App\Core\Dates;
use App\Core\Model;
use App\Core\ValidationException;
use App\Support\Geo;

/**
 * Registro de llegada del testigo a su puesto el dia D (Fase C4).
 *
 * El telefono manda (opcional) su posicion GPS. Se registra la llegada en
 * todas las asignaciones activas del testigo en ese puesto y, si hay GPS y el
 * puesto tiene coordenadas, la distancia. Pasado el radio permitido
 * (`testigos.llegada_radio_m`, 300 m) la llegada se guarda igual y se marca
 * "fuera de rango": el GPS de un telefono en un patio cerrado puede fallar
 * por mas de 300 m y no se le puede negar a un testigo que ya esta ahi.
 *
 * Es idempotente (la PWA reenvia desde su cola sin conexion): la primera hora
 * de llegada se conserva y solo se mejora el registro si el primero no tenia GPS.
 */
final class LlegadaService
{
    /** Cuanto en el pasado se acepta la hora que manda la cola sin conexion. */
    private const MAXIMO_ATRASO_HORAS = 48;

    /**
     * @param string|null $cuando hora en que se toco el boton (ISO 8601), si venia de la cola sin conexion
     * @return array<string, mixed>
     * @throws ValidationException 422 si no tiene asignaciones activas o no se sabe de que puesto habla
     */
    public function registrar(Model $usuario, ?float $latitud, ?float $longitud, ?int $puestoId = null, ?string $cuando = null): array
    {
        $db = Database::connection();
        $userId = (int) $usuario->getKey();
        $radio = (int) Config::get('testigos.llegada_radio_m', 300);

        $filtroPuesto = $puestoId !== null ? ' AND a.`puesto_votacion_id` = ?' : '';
        $asignaciones = $db->select(
            'SELECT a.`id`, a.`puesto_votacion_id`, a.`llegada_at`, a.`llegada_lat`'
            . ' FROM `testigo_asignaciones` a'
            . ' INNER JOIN `campana_user` cu ON cu.`campana_id` = a.`campana_id` AND cu.`user_id` = a.`user_id` AND cu.`is_active` = 1'
            . ' WHERE a.`user_id` = ? AND a.`is_active` = 1' . $filtroPuesto,
            $puestoId !== null ? [$userId, $puestoId] : [$userId]
        );

        if ($asignaciones === []) {
            throw new ValidationException(['puesto' => [
                $puestoId !== null
                    ? 'No tienes una asignacion activa en ese puesto.'
                    : 'No tienes asignaciones activas: pide a tu coordinador que te asigne un puesto.',
            ]]);
        }

        $puestos = [];

        foreach ($asignaciones as $a) {
            $puestos[(int) $a['puesto_votacion_id']] = true;
        }

        $ids = array_keys($puestos);
        $filasPuesto = $db->select(
            'SELECT `id`, `codigo`, `nombre`, `latitud`, `longitud` FROM `puestos_votacion` WHERE `id` IN ('
            . implode(', ', array_fill(0, count($ids), '?')) . ')',
            $ids
        );

        $puesto = $this->elegirPuesto($filasPuesto, $latitud, $longitud);

        $avisos = [];
        $distancia = null;
        $conGps = $latitud !== null && $longitud !== null;

        if (!$conGps) {
            $avisos[] = ['codigo' => 'sin_gps', 'mensaje' => 'Llegada registrada sin ubicacion: no se pudo verificar la distancia.'];
        } elseif ($puesto['latitud'] === null || $puesto['longitud'] === null) {
            $avisos[] = ['codigo' => 'puesto_sin_coordenadas', 'mensaje' => 'El puesto no tiene coordenadas registradas: no se pudo verificar la distancia.'];
        } else {
            $distancia = Geo::distanciaMetros($latitud, $longitud, (float) $puesto['latitud'], (float) $puesto['longitud']);
        }

        $fuera = $distancia !== null && $distancia > $radio;

        if ($fuera) {
            $avisos[] = [
                'codigo' => 'fuera_de_rango',
                'mensaje' => "Estas a {$distancia} m del puesto (maximo permitido: {$radio} m). La llegada quedo registrada y se avisa a coordinacion.",
            ];
        }

        $propias = array_values(array_filter(
            $asignaciones,
            static fn (array $a): bool => (int) $a['puesto_votacion_id'] === (int) $puesto['id']
        ));
        $yaRegistrada = $propias[0]['llegada_at'] !== null;
        $mejora = $yaRegistrada && $propias[0]['llegada_lat'] === null && $conGps;

        if (!$yaRegistrada || $mejora) {
            $db->affectingStatement(
                'UPDATE `testigo_asignaciones` SET `llegada_at` = COALESCE(`llegada_at`, ?), `llegada_lat` = ?,'
                . ' `llegada_lng` = ?, `llegada_distancia_m` = ?, `updated_at` = ?'
                . ' WHERE `user_id` = ? AND `puesto_votacion_id` = ? AND `is_active` = 1',
                [
                    $this->momento($cuando),
                    $conGps ? round($latitud, 7) : null,
                    $conGps ? round($longitud, 7) : null,
                    $distancia,
                    Dates::nowString(),
                    $userId,
                    (int) $puesto['id'],
                ]
            );
        }

        $registro = $db->selectOne(
            'SELECT MIN(`llegada_at`) AS llegada_at, MAX(`llegada_distancia_m`) AS distancia'
            . ' FROM `testigo_asignaciones` WHERE `user_id` = ? AND `puesto_votacion_id` = ? AND `is_active` = 1',
            [$userId, (int) $puesto['id']]
        ) ?? [];
        $distanciaFinal = ($registro['distancia'] ?? null) === null ? null : (int) $registro['distancia'];

        return [
            'puesto' => ['id' => (int) $puesto['id'], 'codigo' => $puesto['codigo'], 'nombre' => $puesto['nombre']],
            'llegada_at' => $registro['llegada_at'] ?? null,
            'distancia_m' => $distanciaFinal,
            'radio_m' => $radio,
            'fuera_de_rango' => $distanciaFinal !== null && $distanciaFinal > $radio,
            'ya_registrada' => $yaRegistrada && !$mejora,
            'asignaciones' => count($propias),
            'advertencias' => $avisos,
        ];
    }

    /**
     * Puesto al que se refiere la llegada: el unico del testigo o, si tiene
     * varios, el mas cercano a su posicion.
     *
     * @param list<array<string, mixed>> $puestos
     * @return array<string, mixed>
     * @throws ValidationException si hay varios y no hay forma de elegir
     */
    private function elegirPuesto(array $puestos, ?float $latitud, ?float $longitud): array
    {
        if (count($puestos) === 1) {
            return $puestos[0];
        }

        if ($latitud !== null && $longitud !== null) {
            $mejor = null;
            $mejorDistancia = PHP_INT_MAX;

            foreach ($puestos as $p) {
                if ($p['latitud'] === null || $p['longitud'] === null) {
                    continue;
                }

                $d = Geo::distanciaMetros($latitud, $longitud, (float) $p['latitud'], (float) $p['longitud']);

                if ($d < $mejorDistancia) {
                    $mejor = $p;
                    $mejorDistancia = $d;
                }
            }

            if ($mejor !== null) {
                return $mejor;
            }
        }

        throw new ValidationException(['puesto_id' => ['Tienes asignaciones en varios puestos: indica el puesto_id.']]);
    }

    /** Hora de la llegada: la que manda la cola sin conexion si es razonable; si no, ahora. */
    private function momento(?string $cuando): string
    {
        $ahora = Dates::now();

        if ($cuando !== null && $cuando !== '') {
            $fecha = Dates::parse($cuando);

            if ($fecha !== null
                && $fecha->getTimestamp() <= $ahora->getTimestamp() + 300
                && $fecha->getTimestamp() >= $ahora->getTimestamp() - self::MAXIMO_ATRASO_HORAS * 3600) {
                return Dates::toSql($fecha->setTimezone(Dates::timezone()));
            }
        }

        return Dates::nowString();
    }
}
