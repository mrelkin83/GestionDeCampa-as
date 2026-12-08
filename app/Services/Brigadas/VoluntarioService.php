<?php

declare(strict_types=1);

namespace App\Services\Brigadas;

use App\Core\Database;
use App\Core\Dates;
use App\Core\Model;
use App\Core\ValidationException;
use App\Models\Conductor;
use App\Models\Votante;
use App\Models\Voluntario;
use App\Services\Auditoria;
use App\Services\Logistica\ConductorService;
use App\Support\ExportSeguro;
use PDOException;

/**
 * Voluntarios de la campana: alta, edicion, baja logica, busqueda, exportacion y las dos conversiones de un clic
 * (votante -> voluntario y voluntario -> conductor de logistica).
 *
 * Todo se filtra por la campana: un id de otra campana es "no encontrado" (el controlador responde 404).
 * El consentimiento del voluntario (fecha y medio) es obligatorio para guardarlo. Las bajas son logicas.
 */
final class VoluntarioService
{
    /** @return array<string, string> */
    public function reglas(bool $creando): array
    {
        $reglas = [
            'nombre' => 'required|string|max:150',
            'documento' => 'nullable|string|max:20',
            'telefono' => 'nullable|string|max:20',
            'correo' => 'nullable|email|max:150',
            'barrio' => 'nullable|string|max:100',
            'municipio_id' => 'nullable|integer',
            'user_id' => 'nullable|integer',
            'votante_id' => 'nullable|integer',
            'habilidades' => 'nullable|array',
            'disponibilidad' => 'nullable|string|max:255',
            'notas' => 'nullable|string|max:2000',
        ];

        if ($creando) {
            // Sin esta autorizacion registrada no se guarda a nadie.
            $reglas += [
                'autoriza_datos' => 'required|boolean',
                'consentimiento_medio' => 'required|in:' . implode(',', BrigadasSupport::medios()),
                'consentimiento_fecha' => 'nullable|' . BrigadasSupport::REGLA_FECHA,
            ];
        }

        return $reglas;
    }

    // -----------------------------------------------------------------
    // Consulta
    // -----------------------------------------------------------------

    /**
     * @param array<string, mixed> $filtros q, estado, habilidad, municipio_id, equipo_id
     * @return array{data: list<Model>, meta: array<string, int>}
     */
    public function listar(int $campanaId, array $filtros, int $pagina = 1, int $porPagina = 20): array
    {
        /** @var array{data: list<Model>, meta: array<string, int>} $r */
        $r = $this->consulta($campanaId, $filtros)->orderBy('nombre')->orderBy('id')->paginate($porPagina, $pagina);

        return $r;
    }

    /** @param array<string, mixed> $filtros */
    private function consulta(int $campanaId, array $filtros): \App\Core\QueryBuilder
    {
        $query = Voluntario::query()->where('campana_id', '=', $campanaId);

        $estado = (string) ($filtros['estado'] ?? '');

        if (in_array($estado, ['activo', 'inactivo'], true)) {
            $query->where('estado', '=', $estado);
        }

        $habilidad = (string) ($filtros['habilidad'] ?? '');

        if (isset(BrigadasSupport::HABILIDADES[$habilidad])) {
            $query->whereRaw('FIND_IN_SET(?, `habilidades`) > 0', [$habilidad]);
        }

        $municipio = (int) ($filtros['municipio_id'] ?? 0);

        if ($municipio > 0) {
            $query->where('municipio_id', '=', $municipio);
        }

        $equipo = (int) ($filtros['equipo_id'] ?? 0);

        if ($equipo > 0) {
            $query->whereRaw(
                'EXISTS (SELECT 1 FROM `equipo_miembros` em WHERE em.`voluntario_id` = `voluntarios`.`id` AND em.`equipo_id` = ? AND '
                . BrigadasSupport::miembroVigenteSql() . ')',
                [$equipo, Dates::today(), Dates::today()]
            );
        }

        $q = trim((string) ($filtros['q'] ?? ''));

        if ($q !== '') {
            $like = BrigadasSupport::escaparLike($q);

            $query->where(static function ($sub) use ($like): void {
                foreach (['nombre', 'documento', 'telefono', 'correo', 'barrio'] as $i => $columna) {
                    $i === 0 ? $sub->where($columna, 'like', $like) : $sub->orWhere($columna, 'like', $like);
                }
            });
        }

        return $query;
    }

    public function obtener(int $campanaId, int $id): ?Voluntario
    {
        $v = Voluntario::query()->where('id', '=', $id)->where('campana_id', '=', $campanaId)->first();

        return $v instanceof Voluntario ? $v : null;
    }

    /**
     * Voluntarios activos para los selectores (con $incluirId aunque este inactivo).
     *
     * @return list<array{valor: string, texto: string}>
     */
    public function opciones(int $campanaId, ?int $incluirId = null): array
    {
        $filas = Database::connection()->select(
            'SELECT `id`, `nombre`, `documento` FROM `voluntarios` WHERE `campana_id` = ? AND (`estado` = ? OR `id` = ?)'
            . ' ORDER BY `nombre` LIMIT 1000',
            [$campanaId, 'activo', $incluirId ?? 0]
        );

        return array_map(static fn (array $f): array => [
            'valor' => (string) $f['id'],
            'texto' => (string) $f['nombre'] . ($f['documento'] !== null ? ' (' . $f['documento'] . ')' : ''),
        ], $filas);
    }

    /**
     * Equipos activos (por nombre) de cada voluntario de la lista.
     *
     * @param list<int> $ids
     * @return array<int, list<string>>
     */
    public function equiposPorVoluntario(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $in = implode(',', array_fill(0, count($ids), '?'));
        $filas = Database::connection()->select(
            "SELECT em.`voluntario_id`, e.`nombre` FROM `equipo_miembros` em JOIN `equipos` e ON e.`id` = em.`equipo_id`"
            . " WHERE em.`voluntario_id` IN ({$in}) AND " . BrigadasSupport::miembroVigenteSql() . " ORDER BY e.`nombre`",
            array_merge($ids, [Dates::today(), Dates::today()])
        );
        $r = [];

        foreach ($filas as $f) {
            $r[(int) $f['voluntario_id']][] = (string) $f['nombre'];
        }

        return $r;
    }

    // -----------------------------------------------------------------
    // Escritura
    // -----------------------------------------------------------------

    /**
     * Crea un voluntario. $datos ya paso las reglas de formulario (incluye autoriza_datos y consentimiento_medio).
     *
     * @param array<string, mixed> $datos
     */
    public function crear(int $campanaId, array $datos, ?int $actorId = null): Voluntario
    {
        $datos = $this->normalizar($datos);
        $this->exigirConsentimiento($datos);
        $this->validarNegocio($campanaId, $datos, null);

        $fila = $this->soloColumnas($datos) + [
            'campana_id' => $campanaId,
            'estado' => 'activo',
            'consentimiento_fecha' => $this->fechaConsentimiento($datos['consentimiento_fecha'] ?? null),
            'consentimiento_medio' => (string) $datos['consentimiento_medio'],
        ];

        try {
            $v = Voluntario::create($fila);
        } catch (PDOException $e) {
            throw $this->comoValidacion($e);
        }

        Auditoria::registrar('voluntarios.crear', 'voluntario', (int) $v->getKey(), [
            'campana_id' => $campanaId,
            'medio_consentimiento' => $fila['consentimiento_medio'],
        ]);

        return $v;
    }

    /**
     * @param array<string, mixed> $datos
     * @return Voluntario|null null si no existe en esta campana
     */
    public function actualizar(int $campanaId, int $id, array $datos, ?int $actorId = null): ?Voluntario
    {
        $v = $this->obtener($campanaId, $id);

        if ($v === null) {
            return null;
        }

        $datos = $this->normalizar($datos);
        $this->validarNegocio($campanaId, $datos, $id);

        // Ni la campana, ni el estado, ni el consentimiento cambian por aqui.
        $fila = $this->soloColumnas($datos);

        try {
            $v->update($fila);
        } catch (PDOException $e) {
            throw $this->comoValidacion($e);
        }

        Auditoria::registrar('voluntarios.actualizar', 'voluntario', $id, ['campana_id' => $campanaId, 'campos' => array_keys($fila)]);

        return $v;
    }

    public function cambiarEstado(int $campanaId, int $id, string $estado): ?Voluntario
    {
        if (!in_array($estado, ['activo', 'inactivo'], true)) {
            throw new ValidationException(['estado' => ['El estado debe ser activo o inactivo.']]);
        }

        $v = $this->obtener($campanaId, $id);

        if ($v === null) {
            return null;
        }

        if ((string) $v->getAttribute('estado') !== $estado) {
            $v->update(['estado' => $estado]);
            Auditoria::registrar('voluntarios.' . ($estado === 'inactivo' ? 'desactivar' : 'activar'), 'voluntario', $id, ['campana_id' => $campanaId]);
        }

        return $v;
    }

    // -----------------------------------------------------------------
    // Conversiones de un clic
    // -----------------------------------------------------------------

    /**
     * Crea la ficha de voluntario de un votante o lider. Idempotente: si ya existe (por votante o por documento) la
     * devuelve sin duplicar. Hereda el consentimiento del votante; si el votante no autorizo el tratamiento de sus
     * datos lanza ValidationException (hay que pedir la autorizacion en el formulario).
     *
     * @return array{voluntario: Voluntario, creado: bool}|null null si el votante no es de esta campana
     */
    public function desdeVotante(int $campanaId, int $votanteId, ?int $actorId = null): ?array
    {
        $votante = Votante::query()->where('id', '=', $votanteId)->where('campana_id', '=', $campanaId)->first();

        if (!$votante instanceof Votante) {
            return null;
        }

        $existente = Voluntario::query()->where('campana_id', '=', $campanaId)->where('votante_id', '=', $votanteId)->first();

        if ($existente instanceof Voluntario) {
            return ['voluntario' => $existente, 'creado' => false];
        }

        $documento = (string) $votante->getAttribute('documento');
        $porDocumento = Voluntario::query()->where('campana_id', '=', $campanaId)->where('documento', '=', $documento)->first();

        if ($porDocumento instanceof Voluntario) {
            // Misma persona registrada antes a mano: se enlaza a la ficha en vez de duplicar.
            if ($porDocumento->getAttribute('votante_id') === null) {
                $porDocumento->update(['votante_id' => $votanteId]);
            }

            return ['voluntario' => $porDocumento, 'creado' => false];
        }

        $texto = static fn (mixed $d): ?string => $d === null ? null : ($d instanceof \DateTimeInterface ? $d->format('Y-m-d H:i:s') : (string) $d);
        $fecha = $texto($votante->getAttribute('consentimiento_fecha'));
        $revocada = $texto($votante->getAttribute('consentimiento_revocado_fecha'));
        $vigente = $fecha !== null && ($revocada === null || $revocada < $fecha);

        if (!$vigente) {
            throw new ValidationException(['autoriza_datos' => ['Esta persona no tiene registrada su autorizacion para el tratamiento de sus datos: completa el formulario y confirma la autorizacion.']]);
        }

        $esLider = (int) $votante->getAttribute('es_lider') === 1;

        try {
            $v = Voluntario::create([
                'campana_id' => $campanaId,
                'nombre' => mb_substr(trim((string) $votante->getAttribute('nombre_completo')), 0, 150),
                'documento' => $documento,
                'telefono' => $this->primero([$votante->getAttribute('celular'), $votante->getAttribute('telefono')], 20),
                'correo' => $this->primero([$votante->getAttribute('email')], 150),
                'barrio' => $this->primero([$votante->getAttribute('barrio')], 100),
                'municipio_id' => $votante->getAttribute('municipio_id'),
                'votante_id' => $votanteId,
                'habilidades' => $esLider ? 'brigadista' : 'otro',
                'estado' => 'activo',
                'consentimiento_fecha' => (string) $fecha,
                'consentimiento_medio' => (string) ($votante->getAttribute('consentimiento_medio') ?: 'otro'),
                'notas' => $esLider ? 'Creado desde el lider ' . (string) $votante->getAttribute('nombre_completo') . '.' : 'Creado desde la ficha del votante.',
            ]);
        } catch (PDOException $e) {
            throw $this->comoValidacion($e);
        }

        Auditoria::registrar('voluntarios.crear_desde_votante', 'voluntario', (int) $v->getKey(), [
            'campana_id' => $campanaId,
            'votante_id' => $votanteId,
        ]);

        return ['voluntario' => $v, 'creado' => true];
    }

    /**
     * Crea (o enlaza) el registro de conductor de logistica de este voluntario. No duplica por documento: si ya hay un
     * conductor de la campana con ese documento, lo reutiliza. Exige documento. Agrega la habilidad "conductor".
     *
     * @return array{conductor: Model, creado: bool}|null null si el voluntario no es de esta campana
     */
    public function vincularConductor(int $campanaId, int $voluntarioId, ?int $actorId = null): ?array
    {
        $v = $this->obtener($campanaId, $voluntarioId);

        if ($v === null) {
            return null;
        }

        $documento = (string) ($v->getAttribute('documento') ?? '');

        if ($documento === '') {
            throw new ValidationException(['documento' => ['Para vincular a un conductor el voluntario necesita documento: edita la ficha y agrégalo.']]);
        }

        $existente = Conductor::query()->where('campana_id', '=', $campanaId)->where('documento', '=', $documento)->first();
        $creado = false;

        if (!$existente instanceof Conductor) {
            $datos = ['nombre' => (string) $v->getAttribute('nombre'), 'documento' => $documento, 'telefono' => $v->getAttribute('telefono')];
            $userId = $v->getAttribute('user_id');

            if ($userId !== null && !Conductor::query()->where('campana_id', '=', $campanaId)->where('user_id', '=', (int) $userId)->exists()) {
                $datos['user_id'] = (int) $userId;
            }

            $existente = (new ConductorService())->crear($campanaId, $datos, $actorId);
            $creado = true;
        }

        $habilidades = BrigadasSupport::habilidadesLista((string) $v->getAttribute('habilidades'));

        if (!in_array('conductor', $habilidades, true)) {
            $habilidades[] = 'conductor';
            $v->update(['habilidades' => BrigadasSupport::habilidadesComoSet($habilidades)]);
        }

        Auditoria::registrar('voluntarios.vincular_conductor', 'voluntario', $voluntarioId, [
            'campana_id' => $campanaId,
            'conductor_id' => (int) $existente->getKey(),
            'creado' => $creado,
        ]);

        return ['conductor' => $existente, 'creado' => $creado];
    }

    /** Conductor de logistica con el mismo documento que el voluntario (el enlace es por documento), si existe. */
    public function conductorVinculado(int $campanaId, Voluntario $v): ?Model
    {
        $documento = (string) ($v->getAttribute('documento') ?? '');

        if ($documento === '') {
            return null;
        }

        $c = Conductor::query()->where('campana_id', '=', $campanaId)->where('documento', '=', $documento)->first();

        return $c instanceof Conductor ? $c : null;
    }

    // -----------------------------------------------------------------
    // Exportacion
    // -----------------------------------------------------------------

    /** @param array<string, mixed> $filtros */
    public function exportarCsv(int $campanaId, array $filtros, ?int $actorId = null): string
    {
        $voluntarios = $this->consulta($campanaId, $filtros)->orderBy('nombre')->orderBy('id')->limit(50000)->get();
        $municipios = [];

        foreach (Database::connection()->select('SELECT `id`, `nombre` FROM `municipios`') as $m) {
            $municipios[(int) $m['id']] = (string) $m['nombre'];
        }

        $ids = array_map(static fn (Model $v): int => (int) $v->getKey(), $voluntarios);
        $equipos = [];

        foreach (array_chunk($ids, 1000) as $bloque) {
            $equipos += $this->equiposPorVoluntario($bloque);
        }

        $salida = fopen('php://temp', 'r+');
        fwrite($salida, "\xEF\xBB\xBF");
        fputcsv($salida, ['Nombre', 'Documento', 'Telefono', 'Correo', 'Barrio o vereda', 'Municipio', 'Habilidades', 'Disponibilidad', 'Estado', 'Equipos', 'Consentimiento (fecha)', 'Consentimiento (medio)']);

        foreach ($voluntarios as $v) {
            $mid = $v->getAttribute('municipio_id');
            fputcsv($salida, ExportSeguro::fila([
                $v->getAttribute('nombre'),
                $v->getAttribute('documento'),
                $v->getAttribute('telefono'),
                $v->getAttribute('correo'),
                $v->getAttribute('barrio'),
                $mid !== null ? ($municipios[(int) $mid] ?? '') : '',
                BrigadasSupport::etiquetaHabilidades((string) $v->getAttribute('habilidades')),
                $v->getAttribute('disponibilidad'),
                $v->getAttribute('estado'),
                implode(' | ', $equipos[(int) $v->getKey()] ?? []),
                substr((string) $v->getAttribute('consentimiento_fecha'), 0, 10),
                $v->getAttribute('consentimiento_medio'),
            ]));
        }

        rewind($salida);
        $csv = (string) stream_get_contents($salida);
        fclose($salida);

        Auditoria::registrar('voluntarios.exportar', 'voluntario', null, ['campana_id' => $campanaId, 'filas' => count($voluntarios)]);

        return $csv;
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
        $datos = array_map(static fn (mixed $v): mixed => BrigadasSupport::limpiar($v), $datos);

        if (array_key_exists('habilidades', $datos)) {
            $datos['habilidades'] = BrigadasSupport::habilidadesComoSet($datos['habilidades']);
        }

        if (isset($datos['documento'])) {
            $datos['documento'] = (string) preg_replace('/[\s\.]+/', '', (string) $datos['documento']);

            if ($datos['documento'] === '') {
                $datos['documento'] = null;
            }
        }

        return $datos;
    }

    /**
     * Columnas editables de la ficha (sin consentimiento ni campana ni estado).
     *
     * @param array<string, mixed> $datos
     * @return array<string, mixed>
     */
    private function soloColumnas(array $datos): array
    {
        return array_intersect_key($datos, array_flip([
            'nombre', 'documento', 'telefono', 'correo', 'barrio', 'municipio_id', 'user_id', 'votante_id',
            'habilidades', 'disponibilidad', 'notas',
        ]));
    }

    /** @param array<string, mixed> $datos */
    private function exigirConsentimiento(array $datos): void
    {
        $autoriza = filter_var($datos['autoriza_datos'] ?? false, FILTER_VALIDATE_BOOLEAN);

        if (!$autoriza) {
            throw new ValidationException(['autoriza_datos' => ['Hay que confirmar que la persona autorizó el tratamiento de sus datos para guardarla.']]);
        }

        if (!in_array((string) ($datos['consentimiento_medio'] ?? ''), BrigadasSupport::medios(), true)) {
            throw new ValidationException(['consentimiento_medio' => ['Indica el medio por el que la persona autorizó.']]);
        }
    }

    private function fechaConsentimiento(mixed $fecha): string
    {
        $hoy = Dates::today();

        if (is_string($fecha) && $fecha !== '') {
            if (!BrigadasSupport::fechaValida($fecha)) {
                throw new ValidationException(['consentimiento_fecha' => ['La fecha de la autorización no es válida.']]);
            }

            if ($fecha > $hoy) {
                throw new ValidationException(['consentimiento_fecha' => ['La fecha de la autorización no puede ser futura.']]);
            }

            if ($fecha !== $hoy) {
                return $fecha . ' 00:00:00';
            }
        }

        return Dates::nowString();
    }

    /**
     * Reglas de negocio: documento unico, pertenencia del usuario, municipio y votante a la campana.
     *
     * @param array<string, mixed> $datos
     */
    private function validarNegocio(int $campanaId, array $datos, ?int $ignorarId): void
    {
        $documento = $datos['documento'] ?? null;

        if (is_string($documento) && $documento !== '') {
            $q = Voluntario::query()->where('campana_id', '=', $campanaId)->where('documento', '=', $documento);

            if ($ignorarId !== null) {
                $q->where('id', '!=', $ignorarId);
            }

            if ($q->exists()) {
                throw new ValidationException(['documento' => ["Ya hay un voluntario con el documento {$documento} en esta campaña."]]);
            }
        }

        $userId = $datos['user_id'] ?? null;

        if ($userId !== null && $userId !== '') {
            if (!BrigadasSupport::usuarioDeCampana($campanaId, (int) $userId)) {
                throw new ValidationException(['user_id' => ['Ese usuario no pertenece a esta campaña.']]);
            }

            $q = Voluntario::query()->where('campana_id', '=', $campanaId)->where('user_id', '=', (int) $userId);

            if ($ignorarId !== null) {
                $q->where('id', '!=', $ignorarId);
            }

            if ($q->exists()) {
                throw new ValidationException(['user_id' => ['Ese usuario ya está vinculado a otro voluntario.']]);
            }
        }

        $municipioId = $datos['municipio_id'] ?? null;

        if ($municipioId !== null && $municipioId !== '' && !BrigadasSupport::municipioExiste((int) $municipioId)) {
            throw new ValidationException(['municipio_id' => ['El municipio no existe.']]);
        }

        $votanteId = $datos['votante_id'] ?? null;

        if ($votanteId !== null && $votanteId !== '') {
            if (!Votante::query()->where('id', '=', (int) $votanteId)->where('campana_id', '=', $campanaId)->exists()) {
                throw new ValidationException(['votante_id' => ['Ese votante no existe en esta campaña.']]);
            }
        }
    }

    /** @param list<mixed> $candidatos */
    private function primero(array $candidatos, int $largo): ?string
    {
        foreach ($candidatos as $c) {
            if (is_string($c) && trim($c) !== '') {
                return mb_substr(trim($c), 0, $largo);
            }
        }

        return null;
    }

    private function comoValidacion(PDOException $e): PDOException|ValidationException
    {
        if ((string) $e->getCode() === '23000') {
            return new ValidationException(['_' => ['Ya existe un voluntario con esos datos en la campaña (documento, usuario o ficha de votante repetidos).']]);
        }

        return $e;
    }
}
