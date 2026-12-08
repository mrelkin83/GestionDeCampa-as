<?php

declare(strict_types=1);

namespace App\Services\Brigadas;

use App\Core\Database;
use App\Core\ValidationException;
use App\Models\Equipo;
use App\Models\TerritorioBrigada;
use App\Models\Voluntario;
use App\Services\Auditoria;

/**
 * Territorios de puerta a puerta: barrios, veredas o zonas que se recorren casa por casa, asignados a un equipo.
 * Todo se filtra por la campana. Un brigadista solo ve los territorios de sus equipos (o de los que es responsable).
 */
final class TerritorioService
{
    /** @return array<string, string> */
    public function reglas(): array
    {
        return [
            'nombre' => 'required|string|max:150',
            'municipio_id' => 'nullable|integer',
            'zona' => 'nullable|string|max:100',
            'barrio' => 'nullable|string|max:100',
            'puesto_votacion_id' => 'nullable|integer',
            'viviendas_estimadas' => 'nullable|integer|min:0|max:10000000',
            'equipo_id' => 'nullable|integer',
            'responsable_voluntario_id' => 'nullable|integer',
            'fecha_inicio' => 'nullable|' . BrigadasSupport::REGLA_FECHA,
            'fecha_fin' => 'nullable|' . BrigadasSupport::REGLA_FECHA,
            'estado' => 'nullable|in:' . implode(',', array_keys(BrigadasSupport::ESTADOS_TERRITORIO)),
            'notas' => 'nullable|string|max:2000',
        ];
    }

    /**
     * @param array<string, mixed> $filtros q, estado, equipo_id, municipio_id
     * @param list<int>|null $soloIds si viene, restringe a esos territorios (alcance del brigadista)
     * @return array{data: list<TerritorioBrigada>, meta: array<string, int>}
     */
    public function listar(int $campanaId, array $filtros, int $pagina = 1, int $porPagina = 20, ?array $soloIds = null): array
    {
        $query = TerritorioBrigada::query()->where('campana_id', '=', $campanaId);

        if ($soloIds !== null) {
            if ($soloIds === []) {
                $query->whereRaw('1 = 0');
            } else {
                $query->whereIn('id', $soloIds);
            }
        }

        $estado = (string) ($filtros['estado'] ?? '');

        if (isset(BrigadasSupport::ESTADOS_TERRITORIO[$estado])) {
            $query->where('estado', '=', $estado);
        }

        $equipo = (int) ($filtros['equipo_id'] ?? 0);

        if ($equipo > 0) {
            $query->where('equipo_id', '=', $equipo);
        }

        $municipio = (int) ($filtros['municipio_id'] ?? 0);

        if ($municipio > 0) {
            $query->where('municipio_id', '=', $municipio);
        }

        $q = trim((string) ($filtros['q'] ?? ''));

        if ($q !== '') {
            $like = BrigadasSupport::escaparLike($q);
            $query->where(static function ($sub) use ($like): void {
                $sub->where('nombre', 'like', $like)->orWhere('barrio', 'like', $like)->orWhere('zona', 'like', $like);
            });
        }

        /** @var array{data: list<TerritorioBrigada>, meta: array<string, int>} $r */
        $r = $query->orderBy('nombre')->orderBy('id')->paginate($porPagina, $pagina);

        return $r;
    }

    public function obtener(int $campanaId, int $id): ?TerritorioBrigada
    {
        $t = TerritorioBrigada::query()->where('id', '=', $id)->where('campana_id', '=', $campanaId)->first();

        return $t instanceof TerritorioBrigada ? $t : null;
    }

    /** @param array<string, mixed> $datos */
    public function crear(int $campanaId, array $datos, ?int $actorId = null): TerritorioBrigada
    {
        $datos = $this->normalizar($datos);
        $this->validarNegocio($campanaId, $datos);

        $cols = $this->columnas($datos);
        $cols['estado'] = $datos['estado'] ?? 'pendiente';
        $cols['viviendas_estimadas'] = (int) ($datos['viviendas_estimadas'] ?? 0);
        $t = TerritorioBrigada::create($cols + ['campana_id' => $campanaId]);

        Auditoria::registrar('brigadas.territorio_crear', 'territorio_brigada', (int) $t->getKey(), ['campana_id' => $campanaId]);

        return $t;
    }

    /**
     * @param array<string, mixed> $datos
     * @return TerritorioBrigada|null null si no existe en esta campana
     */
    public function actualizar(int $campanaId, int $id, array $datos, ?int $actorId = null): ?TerritorioBrigada
    {
        $t = $this->obtener($campanaId, $id);

        if ($t === null) {
            return null;
        }

        $datos = $this->normalizar($datos);
        $this->validarNegocio($campanaId, $datos);

        $cambios = $this->columnas($datos);

        // Columnas obligatorias de la base: un campo vacio del formulario no las deja en NULL.
        foreach (['estado', 'viviendas_estimadas'] as $obligatoria) {
            if (array_key_exists($obligatoria, $cambios) && $cambios[$obligatoria] === null) {
                unset($cambios[$obligatoria]);
            }
        }

        if (isset($cambios['viviendas_estimadas'])) {
            $cambios['viviendas_estimadas'] = (int) $cambios['viviendas_estimadas'];
        }

        $t->update($cambios);
        Auditoria::registrar('brigadas.territorio_actualizar', 'territorio_brigada', $id, ['campana_id' => $campanaId, 'campos' => array_keys($cambios)]);

        return $t;
    }

    public function cambiarEstado(int $campanaId, int $id, string $estado): ?TerritorioBrigada
    {
        if (!isset(BrigadasSupport::ESTADOS_TERRITORIO[$estado])) {
            throw new ValidationException(['estado' => ['El estado debe ser pendiente, en curso o terminado.']]);
        }

        $t = $this->obtener($campanaId, $id);

        if ($t === null) {
            return null;
        }

        if ((string) $t->getAttribute('estado') !== $estado) {
            $t->update(['estado' => $estado]);
            Auditoria::registrar('brigadas.territorio_estado', 'territorio_brigada', $id, ['campana_id' => $campanaId, 'estado' => $estado]);
        }

        return $t;
    }

    // -----------------------------------------------------------------
    // Alcance
    // -----------------------------------------------------------------

    /**
     * Ids de los territorios que un usuario SIN permiso de gestion puede ver y en los que puede registrar: los de los
     * equipos activos de los que es miembro vigente, y los que tiene como responsable.
     *
     * @return list<int>
     */
    public function idsDelUsuario(int $campanaId, int $userId): array
    {
        $ids = [];
        $equipos = (new EquipoService())->idsDeEquiposDelUsuario($campanaId, $userId);

        if ($equipos !== []) {
            $in = implode(',', array_fill(0, count($equipos), '?'));
            $filas = Database::connection()->select(
                "SELECT `id` FROM `territorios_brigada` WHERE `campana_id` = ? AND `equipo_id` IN ({$in})",
                array_merge([$campanaId], $equipos)
            );

            foreach ($filas as $f) {
                $ids[(int) $f['id']] = true;
            }
        }

        $vol = (new EquipoService())->voluntarioDelUsuario($campanaId, $userId);

        if ($vol instanceof Voluntario) {
            $filas = Database::connection()->select(
                'SELECT `id` FROM `territorios_brigada` WHERE `campana_id` = ? AND `responsable_voluntario_id` = ?',
                [$campanaId, (int) $vol->getKey()]
            );

            foreach ($filas as $f) {
                $ids[(int) $f['id']] = true;
            }
        }

        return array_keys($ids);
    }

    /**
     * Territorios que el usuario puede trabajar (no terminados), con el nombre de su equipo, para Mi brigada.
     *
     * @return list<array<string, mixed>>
     */
    public function paraBrigadista(int $campanaId, int $userId, bool $todos): array
    {
        $sql = 'SELECT t.`id`, t.`nombre`, t.`barrio`, t.`zona`, t.`viviendas_estimadas`, t.`estado`, t.`fecha_inicio`, t.`fecha_fin`,'
            . ' e.`nombre` AS equipo, m.`nombre` AS municipio'
            . ' FROM `territorios_brigada` t LEFT JOIN `equipos` e ON e.`id` = t.`equipo_id` LEFT JOIN `municipios` m ON m.`id` = t.`municipio_id`'
            . ' WHERE t.`campana_id` = ? AND t.`estado` <> \'terminado\'';
        $bind = [$campanaId];

        if (!$todos) {
            $ids = $this->idsDelUsuario($campanaId, $userId);

            if ($ids === []) {
                return [];
            }

            $sql .= ' AND t.`id` IN (' . implode(',', array_fill(0, count($ids), '?')) . ')';
            $bind = array_merge($bind, $ids);
        }

        return Database::connection()->select($sql . ' ORDER BY t.`nombre` ASC, t.`id` ASC LIMIT 200', $bind);
    }

    // -----------------------------------------------------------------
    // Internos
    // -----------------------------------------------------------------

    /**
     * @param array<string, mixed> $datos
     * @return array<string, mixed>
     */
    private function normalizar(array $datos): array
    {
        return array_map(static fn (mixed $v): mixed => BrigadasSupport::limpiar($v), $datos);
    }

    /**
     * @param array<string, mixed> $datos
     * @return array<string, mixed>
     */
    private function columnas(array $datos): array
    {
        return array_intersect_key($datos, array_flip([
            'nombre', 'municipio_id', 'zona', 'barrio', 'puesto_votacion_id', 'viviendas_estimadas', 'equipo_id',
            'responsable_voluntario_id', 'fecha_inicio', 'fecha_fin', 'estado', 'notas',
        ]));
    }

    /** @param array<string, mixed> $datos */
    private function validarNegocio(int $campanaId, array $datos): void
    {
        $mun = $datos['municipio_id'] ?? null;

        if ($mun !== null && $mun !== '' && !BrigadasSupport::municipioExiste((int) $mun)) {
            throw new ValidationException(['municipio_id' => ['El municipio no existe.']]);
        }

        $puesto = $datos['puesto_votacion_id'] ?? null;

        if ($puesto !== null && $puesto !== '' && !BrigadasSupport::puestoExiste((int) $puesto)) {
            throw new ValidationException(['puesto_votacion_id' => ['El puesto de votación no existe.']]);
        }

        $equipo = $datos['equipo_id'] ?? null;

        if ($equipo !== null && $equipo !== '' && !Equipo::query()->where('id', '=', (int) $equipo)->where('campana_id', '=', $campanaId)->exists()) {
            throw new ValidationException(['equipo_id' => ['Ese equipo no existe en esta campaña.']]);
        }

        $resp = $datos['responsable_voluntario_id'] ?? null;

        if ($resp !== null && $resp !== '' && !Voluntario::query()->where('id', '=', (int) $resp)->where('campana_id', '=', $campanaId)->exists()) {
            throw new ValidationException(['responsable_voluntario_id' => ['Ese voluntario no existe en esta campaña.']]);
        }

        foreach (['fecha_inicio', 'fecha_fin'] as $campo) {
            $f = $datos[$campo] ?? null;

            if (is_string($f) && !BrigadasSupport::fechaValida($f)) {
                throw new ValidationException([$campo => ['La fecha no es válida.']]);
            }
        }

        $ini = $datos['fecha_inicio'] ?? null;
        $fin = $datos['fecha_fin'] ?? null;

        if (is_string($ini) && is_string($fin) && $fin < $ini) {
            throw new ValidationException(['fecha_fin' => ['La fecha final no puede ser anterior a la inicial.']]);
        }
    }
}
