<?php

declare(strict_types=1);

namespace App\Services\Brigadas;

use App\Core\Database;
use App\Core\Dates;
use App\Core\ValidationException;
use App\Models\Equipo;
use App\Models\EquipoMiembro;
use App\Models\Voluntario;
use App\Services\Auditoria;
use PDOException;

/**
 * Equipos de trabajo y sus miembros. Un voluntario puede estar en varios equipos. La salida de un miembro se
 * registra con `hasta` (fecha de salida): no se borra la historia. Todo se filtra por la campana.
 */
final class EquipoService
{
    /** @return array<string, string> */
    public function reglas(): array
    {
        return [
            'nombre' => 'required|string|max:150',
            'tipo' => 'required|in:' . implode(',', array_keys(BrigadasSupport::TIPOS_EQUIPO)),
            'coordinador_voluntario_id' => 'nullable|integer',
            'coordinador_user_id' => 'nullable|integer',
            'municipio_id' => 'nullable|integer',
            'zona' => 'nullable|string|max:100',
            'barrio' => 'nullable|string|max:100',
            'notas' => 'nullable|string|max:2000',
        ];
    }

    /**
     * @param array<string, mixed> $filtros q, estado, tipo
     * @return array{data: list<array<string, mixed>>, meta: array<string, int>}
     */
    public function listar(int $campanaId, array $filtros, int $pagina = 1, int $porPagina = 20): array
    {
        $query = Equipo::query()->where('campana_id', '=', $campanaId);

        $estado = (string) ($filtros['estado'] ?? '');

        if (in_array($estado, ['activo', 'inactivo'], true)) {
            $query->where('estado', '=', $estado);
        }

        $tipo = (string) ($filtros['tipo'] ?? '');

        if (isset(BrigadasSupport::TIPOS_EQUIPO[$tipo])) {
            $query->where('tipo', '=', $tipo);
        }

        $q = trim((string) ($filtros['q'] ?? ''));

        if ($q !== '') {
            $like = BrigadasSupport::escaparLike($q);
            $query->where(static function ($sub) use ($like): void {
                $sub->where('nombre', 'like', $like)->orWhere('barrio', 'like', $like)->orWhere('zona', 'like', $like);
            });
        }

        $r = $query->orderBy('nombre')->paginate($porPagina, $pagina);
        $ids = array_map(static fn (Equipo $e): int => (int) $e->getKey(), $r['data']);
        $miembros = $this->contarMiembros($ids);
        $territorios = $this->contarTerritorios($ids);

        $filas = [];

        foreach ($r['data'] as $e) {
            $id = (int) $e->getKey();
            $filas[] = ['equipo' => $e, 'miembros' => $miembros[$id] ?? 0, 'territorios' => $territorios[$id] ?? 0];
        }

        return ['data' => $filas, 'meta' => $r['meta']];
    }

    public function obtener(int $campanaId, int $id): ?Equipo
    {
        $e = Equipo::query()->where('id', '=', $id)->where('campana_id', '=', $campanaId)->first();

        return $e instanceof Equipo ? $e : null;
    }

    /**
     * Equipos activos para selectores.
     *
     * @return list<array{valor: string, texto: string}>
     */
    public function opciones(int $campanaId, ?int $incluirId = null): array
    {
        $filas = Database::connection()->select(
            'SELECT `id`, `nombre` FROM `equipos` WHERE `campana_id` = ? AND (`estado` = ? OR `id` = ?) ORDER BY `nombre` LIMIT 500',
            [$campanaId, 'activo', $incluirId ?? 0]
        );

        return array_map(static fn (array $f): array => ['valor' => (string) $f['id'], 'texto' => (string) $f['nombre']], $filas);
    }

    /** @param array<string, mixed> $datos */
    public function crear(int $campanaId, array $datos, ?int $actorId = null): Equipo
    {
        $datos = $this->normalizar($datos);
        $this->validarNegocio($campanaId, $datos, null);

        try {
            $e = Equipo::create($this->columnas($datos) + ['campana_id' => $campanaId, 'estado' => 'activo']);
        } catch (PDOException $ex) {
            throw $this->comoValidacion($ex);
        }

        Auditoria::registrar('equipos.crear', 'equipo', (int) $e->getKey(), ['campana_id' => $campanaId]);

        return $e;
    }

    /**
     * @param array<string, mixed> $datos
     * @return Equipo|null null si no existe en esta campana
     */
    public function actualizar(int $campanaId, int $id, array $datos, ?int $actorId = null): ?Equipo
    {
        $e = $this->obtener($campanaId, $id);

        if ($e === null) {
            return null;
        }

        $datos = $this->normalizar($datos);
        $this->validarNegocio($campanaId, $datos, $id);

        try {
            $e->update($this->columnas($datos));
        } catch (PDOException $ex) {
            throw $this->comoValidacion($ex);
        }

        Auditoria::registrar('equipos.actualizar', 'equipo', $id, ['campana_id' => $campanaId]);

        return $e;
    }

    public function cambiarEstado(int $campanaId, int $id, string $estado): ?Equipo
    {
        if (!in_array($estado, ['activo', 'inactivo'], true)) {
            throw new ValidationException(['estado' => ['El estado debe ser activo o inactivo.']]);
        }

        $e = $this->obtener($campanaId, $id);

        if ($e === null) {
            return null;
        }

        if ((string) $e->getAttribute('estado') !== $estado) {
            $e->update(['estado' => $estado]);
            Auditoria::registrar('equipos.' . ($estado === 'inactivo' ? 'desactivar' : 'activar'), 'equipo', $id, ['campana_id' => $campanaId]);
        }

        return $e;
    }

    // -----------------------------------------------------------------
    // Miembros
    // -----------------------------------------------------------------

    /**
     * Miembros de un equipo (vigentes primero).
     *
     * @return list<array<string, mixed>>
     */
    public function miembros(int $equipoId): array
    {
        $hoy = Dates::today();
        $filas = Database::connection()->select(
            'SELECT em.`id` AS miembro_id, em.`rol_en_equipo`, em.`desde`, em.`hasta`, v.`id` AS voluntario_id, v.`nombre`,'
            . ' v.`habilidades`, v.`estado` AS voluntario_estado, v.`user_id`,'
            . ' ((em.`desde` IS NULL OR em.`desde` <= ?) AND (em.`hasta` IS NULL OR em.`hasta` > ?)) AS vigente'
            . ' FROM `equipo_miembros` em JOIN `voluntarios` v ON v.`id` = em.`voluntario_id`'
            . ' WHERE em.`equipo_id` = ? ORDER BY vigente DESC, v.`nombre` ASC, em.`id` ASC',
            [$hoy, $hoy, $equipoId]
        );

        foreach ($filas as &$f) {
            $f['vigente'] = (int) $f['vigente'] === 1;
        }

        return $filas;
    }

    /**
     * Agrega un voluntario al equipo. Si ya estuvo (y salio), se reactiva en vez de duplicar.
     *
     * @return array{miembro: EquipoMiembro, reactivado: bool}|null null si equipo o voluntario no son de la campana
     */
    public function agregarMiembro(int $campanaId, int $equipoId, int $voluntarioId, ?string $rol, ?string $desde = null): ?array
    {
        $equipo = $this->obtener($campanaId, $equipoId);
        $voluntario = Voluntario::query()->where('id', '=', $voluntarioId)->where('campana_id', '=', $campanaId)->first();

        if ($equipo === null || !$voluntario instanceof Voluntario) {
            return null;
        }

        if ((string) $voluntario->getAttribute('estado') !== 'activo') {
            throw new ValidationException(['voluntario_id' => ['Ese voluntario está inactivo: actívalo antes de ponerlo en un equipo.']]);
        }

        if ($desde !== null && $desde !== '' && !BrigadasSupport::fechaValida($desde)) {
            throw new ValidationException(['desde' => ['La fecha de ingreso no es válida.']]);
        }

        $rol = BrigadasSupport::limpiar($rol);
        $hoy = Dates::today();
        $existente = EquipoMiembro::query()->where('equipo_id', '=', $equipoId)->where('voluntario_id', '=', $voluntarioId)->first();

        if ($existente instanceof EquipoMiembro) {
            $hasta = $existente->getAttribute('hasta');
            $vigente = $hasta === null || substr((string) $hasta, 0, 10) > $hoy;

            if ($vigente) {
                throw new ValidationException(['voluntario_id' => ['Ese voluntario ya es miembro de este equipo.']]);
            }

            $existente->update(['hasta' => null, 'desde' => ($desde !== null && $desde !== '') ? $desde : $hoy, 'rol_en_equipo' => $rol]);
            Auditoria::registrar('equipos.miembro_reactivar', 'equipo', $equipoId, ['campana_id' => $campanaId, 'voluntario_id' => $voluntarioId]);

            return ['miembro' => $existente, 'reactivado' => true];
        }

        $m = EquipoMiembro::create([
            'equipo_id' => $equipoId,
            'voluntario_id' => $voluntarioId,
            'rol_en_equipo' => $rol,
            'desde' => ($desde !== null && $desde !== '') ? $desde : $hoy,
            'hasta' => null,
        ]);

        Auditoria::registrar('equipos.miembro_agregar', 'equipo', $equipoId, ['campana_id' => $campanaId, 'voluntario_id' => $voluntarioId]);

        return ['miembro' => $m, 'reactivado' => false];
    }

    /** Registra la salida de un miembro (hasta = hoy). Devuelve false si el miembro no es de este equipo y campana. */
    public function quitarMiembro(int $campanaId, int $equipoId, int $miembroId): bool
    {
        if ($this->obtener($campanaId, $equipoId) === null) {
            return false;
        }

        $m = EquipoMiembro::query()->where('id', '=', $miembroId)->where('equipo_id', '=', $equipoId)->first();

        if (!$m instanceof EquipoMiembro) {
            return false;
        }

        $hoy = Dates::today();
        $hasta = $m->getAttribute('hasta');

        if ($hasta === null || substr((string) $hasta, 0, 10) > $hoy) {
            $m->update(['hasta' => $hoy]);
            Auditoria::registrar('equipos.miembro_quitar', 'equipo', $equipoId, ['campana_id' => $campanaId, 'voluntario_id' => (int) $m->getAttribute('voluntario_id')]);
        }

        return true;
    }

    /**
     * Ids de los equipos ACTIVOS en los que el usuario es miembro vigente (por su ficha de voluntario activa).
     * Es la base del alcance del brigadista: solo ve y registra en territorios de estos equipos.
     *
     * @return list<int>
     */
    public function idsDeEquiposDelUsuario(int $campanaId, int $userId): array
    {
        $hoy = Dates::today();
        $filas = Database::connection()->select(
            'SELECT DISTINCT em.`equipo_id` FROM `voluntarios` v'
            . ' JOIN `equipo_miembros` em ON em.`voluntario_id` = v.`id`'
            . ' JOIN `equipos` e ON e.`id` = em.`equipo_id`'
            . ' WHERE v.`campana_id` = ? AND v.`user_id` = ? AND v.`estado` = \'activo\' AND e.`campana_id` = ? AND e.`estado` = \'activo\''
            . ' AND ' . BrigadasSupport::miembroVigenteSql(),
            [$campanaId, $userId, $campanaId, $hoy, $hoy]
        );

        return array_map(static fn (array $f): int => (int) $f['equipo_id'], $filas);
    }

    /** Ficha de voluntario activa ligada al usuario en esta campana (para registrar quien hizo la visita). */
    public function voluntarioDelUsuario(int $campanaId, int $userId): ?Voluntario
    {
        $v = Voluntario::query()
            ->where('campana_id', '=', $campanaId)
            ->where('user_id', '=', $userId)
            ->where('estado', '=', 'activo')
            ->first();

        return $v instanceof Voluntario ? $v : null;
    }

    // -----------------------------------------------------------------
    // Internos
    // -----------------------------------------------------------------

    /**
     * @param list<int> $ids
     * @return array<int, int>
     */
    private function contarMiembros(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $in = implode(',', array_fill(0, count($ids), '?'));
        $filas = Database::connection()->select(
            "SELECT em.`equipo_id`, COUNT(*) AS n FROM `equipo_miembros` em WHERE em.`equipo_id` IN ({$in}) AND "
            . BrigadasSupport::miembroVigenteSql() . ' GROUP BY em.`equipo_id`',
            array_merge($ids, [Dates::today(), Dates::today()])
        );

        $r = [];

        foreach ($filas as $f) {
            $r[(int) $f['equipo_id']] = (int) $f['n'];
        }

        return $r;
    }

    /**
     * @param list<int> $ids
     * @return array<int, int>
     */
    private function contarTerritorios(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $in = implode(',', array_fill(0, count($ids), '?'));
        $filas = Database::connection()->select(
            "SELECT `equipo_id`, COUNT(*) AS n FROM `territorios_brigada` WHERE `equipo_id` IN ({$in}) GROUP BY `equipo_id`",
            $ids
        );
        $r = [];

        foreach ($filas as $f) {
            $r[(int) $f['equipo_id']] = (int) $f['n'];
        }

        return $r;
    }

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
            'nombre', 'tipo', 'coordinador_voluntario_id', 'coordinador_user_id', 'municipio_id', 'zona', 'barrio', 'notas',
        ]));
    }

    /** @param array<string, mixed> $datos */
    private function validarNegocio(int $campanaId, array $datos, ?int $ignorarId): void
    {
        $q = Equipo::query()->where('campana_id', '=', $campanaId)->where('nombre', '=', (string) ($datos['nombre'] ?? ''));

        if ($ignorarId !== null) {
            $q->where('id', '!=', $ignorarId);
        }

        if ($q->exists()) {
            throw new ValidationException(['nombre' => ['Ya hay un equipo con ese nombre en esta campaña.']]);
        }

        $vol = $datos['coordinador_voluntario_id'] ?? null;

        if ($vol !== null && $vol !== '' && !Voluntario::query()->where('id', '=', (int) $vol)->where('campana_id', '=', $campanaId)->exists()) {
            throw new ValidationException(['coordinador_voluntario_id' => ['Ese voluntario no existe en esta campaña.']]);
        }

        $user = $datos['coordinador_user_id'] ?? null;

        if ($user !== null && $user !== '' && !BrigadasSupport::usuarioDeCampana($campanaId, (int) $user)) {
            throw new ValidationException(['coordinador_user_id' => ['Ese usuario no pertenece a esta campaña.']]);
        }

        $mun = $datos['municipio_id'] ?? null;

        if ($mun !== null && $mun !== '' && !BrigadasSupport::municipioExiste((int) $mun)) {
            throw new ValidationException(['municipio_id' => ['El municipio no existe.']]);
        }
    }

    private function comoValidacion(PDOException $e): PDOException|ValidationException
    {
        if ((string) $e->getCode() === '23000') {
            return new ValidationException(['_' => ['Ya existe un equipo con esos datos en la campaña.']]);
        }

        return $e;
    }
}
