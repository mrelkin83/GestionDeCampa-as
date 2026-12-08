<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Dates;
use App\Core\HttpException;
use App\Core\Validator;
use App\Core\ValidationException;
use App\Models\Candidato;
use App\Models\Election;
use App\Models\ElectionPosition;
use App\Models\Lista;
use App\Services\Divipol\PerfilesDivipol;

/**
 * Configuracion de elecciones, cargos y candidatos: lo que el preconteo y el
 * lector de E-14 leen (elections, election_positions, candidates).
 *
 * Lo comparten la API (EleccionController) y la interfaz web
 * (EleccionWebController), de modo que las reglas son unas solas:
 *
 *   - Una sola eleccion activa a la vez. `activa` es la bandera que usan el
 *     catalogo del preconteo (GET /preconteo/elecciones) y el tablero del Dia D;
 *     activar una desactiva las demas en la misma transaccion.
 *   - El numero de tarjeton es unico por cargo ('01' y '1' son el mismo). Se
 *     comprueba con el cargo bloqueado (FOR UPDATE) para que dos altas
 *     simultaneas no repitan el numero.
 *   - No se borra lo que ya tiene actas o votos: una eleccion o un cargo con
 *     actas y un candidato con votos responden 409. Al candidato se le
 *     desactiva (`activo` = false) y deja de salir en los catalogos.
 *   - El voto en blanco NO es un candidato: en el E-14 es un total del acta
 *     (votos_blanco), asi que se rechaza crearlo como candidato.
 *
 * Corporaciones (Fase T): un cargo puede ser uninominal o corporacion
 * (`tipo_eleccion`, o deducido de `tipo`), con `curules` y, para la JAL, la
 * comuna (`zona_electoral_id`). Una corporacion tiene LISTAS (tabla listas); cada
 * lista tiene una fila `candidates.tipo = 'agrupacion'` ("Votos solo por la
 * agrupacion (logo)") y sus candidatos (`lista_id`, `orden_inscripcion`). El
 * numero de candidato se repite entre listas: es unico por (cargo, lista).
 * Un cargo sin listas sigue como antes (una lista = un candidato).
 */
final class EleccionService
{
    public const TIPOS_ELECCION = ['territorial', 'legislativa', 'presidencial', 'consulta'];

    public const NIVELES = ['municipal', 'departamental', 'nacional'];

    // =================================================================
    // Elecciones
    // =================================================================

    /** @return list<array<string, mixed>> */
    public function listarElecciones(): array
    {
        /** @var list<Election> $elecciones */
        $elecciones = Election::query()->orderBy('elections.fecha', 'desc')->orderBy('elections.id', 'desc')->get();

        return array_map(fn (Election $e): array => $this->datosEleccion($e), $elecciones);
    }

    /** @param array<string, mixed> $datos */
    public function crearEleccion(array $datos): Election
    {
        $datos = $this->normalizar($datos, ['nombre', 'tipo', 'fecha']);
        $limpios = Validator::make($datos, [
            'nombre' => 'required|string|max:200',
            'tipo' => 'required|in:' . implode(',', self::TIPOS_ELECCION),
            'fecha' => 'required|date',
            'activa' => 'nullable|boolean',
        ])->validate();

        return Database::connection()->transaction(function () use ($limpios): Election {
            $activa = $this->esVerdadero($limpios['activa'] ?? false);

            if ($activa) {
                $this->desactivarTodas();
            }

            return Election::create([
                'year' => (int) substr((string) $limpios['fecha'], 0, 4),
                'tipo' => $limpios['tipo'],
                'fecha' => $limpios['fecha'],
                'nombre' => $limpios['nombre'],
                'activa' => $activa,
            ]);
        });
    }

    /** @param array<string, mixed> $datos */
    public function actualizarEleccion(Election $eleccion, array $datos): Election
    {
        $datos = $this->normalizar($datos, ['nombre', 'tipo', 'fecha']);
        $limpios = Validator::make($datos, [
            'nombre' => 'sometimes|required|string|max:200',
            'tipo' => 'sometimes|required|in:' . implode(',', self::TIPOS_ELECCION),
            'fecha' => 'sometimes|required|date',
            'activa' => 'sometimes|nullable|boolean',
        ])->validate();

        return Database::connection()->transaction(function () use ($eleccion, $limpios): Election {
            $cambios = array_intersect_key($limpios, array_flip(['nombre', 'tipo', 'fecha']));

            if (isset($cambios['fecha'])) {
                $cambios['year'] = (int) substr((string) $cambios['fecha'], 0, 4);
            }

            if (array_key_exists('activa', $limpios)) {
                $activa = $this->esVerdadero($limpios['activa']);

                if ($activa) {
                    $this->desactivarTodas((int) $eleccion->getKey());
                }

                $cambios['activa'] = $activa;
            }

            $eleccion->update($cambios);

            return $eleccion;
        });
    }

    /** Marca la eleccion como la activa y desactiva las demas. */
    public function activarEleccion(Election $eleccion): Election
    {
        return Database::connection()->transaction(function () use ($eleccion): Election {
            $this->desactivarTodas((int) $eleccion->getKey());
            $eleccion->update(['activa' => true]);
            Auditoria::registrar('eleccion.activar', 'election', (int) $eleccion->getKey(), ['nombre' => $eleccion->getAttribute('nombre')]);

            return $eleccion;
        });
    }

    public function desactivarEleccion(Election $eleccion): Election
    {
        $eleccion->update(['activa' => false]);

        return $eleccion;
    }

    /** @throws HttpException 409 si la eleccion tiene actas */
    public function borrarEleccion(Election $eleccion): void
    {
        $actas = $this->contar(
            'SELECT COUNT(*) AS n FROM `precount_records` r JOIN `election_positions` p ON p.`id` = r.`election_position_id` WHERE p.`election_id` = ?',
            [(int) $eleccion->getKey()]
        );

        if ($actas > 0) {
            throw new HttpException("La eleccion tiene {$actas} acta(s) registradas y no se puede borrar. Desactivela si ya no debe usarse.", 409);
        }

        $eleccion->delete();
    }

    // =================================================================
    // Cargos
    // =================================================================

    /** @return list<array<string, mixed>> */
    public function listarCargos(Election $eleccion): array
    {
        /** @var list<ElectionPosition> $cargos */
        $cargos = ElectionPosition::where('election_positions.election_id', '=', (int) $eleccion->getKey())
            ->orderBy('election_positions.nivel')
            ->orderBy('election_positions.nombre')
            ->get();

        return array_map(fn (ElectionPosition $c): array => $this->datosCargo($c), $cargos);
    }

    /** @param array<string, mixed> $datos */
    public function crearCargo(Election $eleccion, array $datos): ElectionPosition
    {
        $limpios = $this->validarCargo($datos, false);
        $this->exigirNombreDeCargoLibre((int) $eleccion->getKey(), (string) $limpios['nombre'], null);
        $limpios += $this->territorioDelCargo($datos, (string) $limpios['tipo'], null, true);

        return ElectionPosition::create(['election_id' => (int) $eleccion->getKey()] + $limpios);
    }

    /** @param array<string, mixed> $datos */
    public function actualizarCargo(ElectionPosition $cargo, array $datos): ElectionPosition
    {
        $limpios = $this->validarCargo($datos, true);

        if (isset($limpios['nombre'])) {
            $this->exigirNombreDeCargoLibre((int) $cargo->getAttribute('election_id'), (string) $limpios['nombre'], (int) $cargo->getKey());
        }

        $cambiaTerritorio = array_key_exists('departamento_id', $datos) || array_key_exists('municipio_id', $datos)
            || array_key_exists('zona_electoral_id', $datos) || isset($limpios['tipo']);

        if ($cambiaTerritorio) {
            $limpios += $this->territorioDelCargo(
                $datos,
                (string) ($limpios['tipo'] ?? $cargo->getAttribute('tipo')),
                $cargo,
                isset($limpios['tipo']) || array_key_exists('zona_electoral_id', $datos)
            );
        }

        $cargo->update($limpios);

        return $cargo;
    }

    /** @throws HttpException 409 si el cargo tiene actas */
    public function borrarCargo(ElectionPosition $cargo): void
    {
        $actas = $this->contar('SELECT COUNT(*) AS n FROM `precount_records` WHERE `election_position_id` = ?', [(int) $cargo->getKey()]);

        if ($actas > 0) {
            throw new HttpException("El cargo tiene {$actas} acta(s) registradas y no se puede borrar.", 409);
        }

        $cargo->delete();
    }

    /**
     * Territorio y comuna del cargo. Si no llegan municipio ni departamento pero si la comuna, se toman de la
     * comuna. La JAL (y el edil) exigen comuna; una comuna debe ser del municipio del cargo.
     *
     * @param array<string, mixed> $datos
     * @return array<string, int|null>
     */
    private function territorioDelCargo(array $datos, string $tipo, ?ElectionPosition $actual, bool $exigir): array
    {
        $territorio = new CargoTerritorioService();
        $hayTerritorio = array_key_exists('departamento_id', $datos) || array_key_exists('municipio_id', $datos);
        $zonaIndicada = array_key_exists('zona_electoral_id', $datos);

        $entrada = $hayTerritorio || $actual === null ? $datos : [
            'departamento_id' => $actual->getAttribute('departamento_id'),
            'municipio_id' => $actual->getAttribute('municipio_id'),
        ];
        $zonaId = $zonaIndicada
            ? $this->enteroOpcional($datos['zona_electoral_id'] ?? null)
            : ($actual === null ? null : $this->enteroOpcional($actual->getAttribute('zona_electoral_id')));

        // La comuna aporta el municipio si el cargo no lo trae.
        if ($zonaId !== null && $this->enteroOpcional($entrada['municipio_id'] ?? null) === null) {
            $fila = Database::connection()->selectOne('SELECT `municipio_id` FROM `zonas_electorales` WHERE `id` = ?', [$zonaId]);

            if ($fila !== null) {
                $entrada['municipio_id'] = (int) $fila['municipio_id'];
            }
        }

        $resultado = $territorio->normalizar($entrada);
        $zonaId = $territorio->normalizarZona(['zona_electoral_id' => $zonaId], $resultado['municipio_id']);

        if ($exigir && $zonaId === null && CargoTerritorioService::exigeComuna($tipo)) {
            throw new ValidationException(['zona_electoral_id' => ['La JAL necesita su comuna o corregimiento.']]);
        }

        if ($zonaId !== null && $resultado['municipio_id'] === null) {
            throw new ValidationException(['zona_electoral_id' => ['La comuna necesita un municipio.']]);
        }

        return $resultado + ['zona_electoral_id' => $zonaId];
    }

    private function enteroOpcional(mixed $valor): ?int
    {
        return $valor === null || $valor === '' || $valor === false || !is_numeric($valor) || (int) $valor <= 0 ? null : (int) $valor;
    }

    // =================================================================
    // Listas (corporaciones)
    // =================================================================

    public const TIPOS_LISTA = ['preferente', 'cerrada'];

    public const NOMBRE_AGRUPACION = 'Votos solo por la agrupación (logo)';

    /** @return list<array<string, mixed>> */
    public function listarListas(ElectionPosition $cargo): array
    {
        $filas = Database::connection()->select(
            'SELECT l.`id`, l.`numero`, l.`nombre`, l.`tipo`, l.`es_coalicion`, l.`activo`,'
            . " (SELECT COUNT(*) FROM `candidates` c WHERE c.`lista_id` = l.`id` AND c.`tipo` = 'candidato') AS candidatos"
            . ' FROM `listas` l WHERE l.`election_position_id` = ? ORDER BY CAST(l.`numero` AS UNSIGNED), l.`numero`, l.`id`',
            [(int) $cargo->getKey()]
        );

        return array_map(static fn (array $f): array => [
            'id' => (int) $f['id'],
            'numero' => $f['numero'],
            'nombre' => $f['nombre'],
            'tipo' => $f['tipo'],
            'es_coalicion' => (bool) $f['es_coalicion'],
            'activo' => (bool) $f['activo'],
            'candidatos' => (int) $f['candidatos'],
        ], $filas);
    }

    /**
     * Crea una lista del cargo con su fila de agrupacion (votos solo por el logo). El numero de lista es unico
     * por cargo ('01' y '1' son el mismo).
     *
     * @param array<string, mixed> $datos numero, nombre, tipo (preferente|cerrada), es_coalicion
     */
    public function crearLista(ElectionPosition $cargo, array $datos): Lista
    {
        $limpios = $this->validarLista($datos);

        return Database::connection()->transaction(function () use ($cargo, $limpios): Lista {
            $this->bloquearCargo((int) $cargo->getKey());

            if ($this->buscarLista((int) $cargo->getKey(), (string) $limpios['numero']) !== null) {
                throw new ValidationException(['numero' => ['El numero de lista ' . $limpios['numero'] . ' ya existe en este cargo.']]);
            }

            return $this->insertarLista((int) $cargo->getKey(), $limpios);
        });
    }

    /**
     * Crea o actualiza la lista (por cargo y numero) y garantiza su fila de agrupacion. Idempotente. La usa la
     * importacion masiva. Devuelve [lista, creada].
     *
     * @param array<string, mixed> $datos numero, nombre, tipo, es_coalicion
     * @return array{0: Lista, 1: bool}
     */
    public function asegurarLista(int $cargoId, array $datos): array
    {
        $limpios = $this->validarLista($datos);
        $existente = $this->buscarLista($cargoId, (string) $limpios['numero']);

        if ($existente === null) {
            return [$this->insertarLista($cargoId, $limpios), true];
        }

        $existente->update(['nombre' => $limpios['nombre'], 'tipo' => $limpios['tipo'], 'es_coalicion' => $limpios['es_coalicion']]);
        $this->asegurarAgrupacion($existente);

        return [$existente, false];
    }

    public function buscarLista(int $cargoId, string $numero): ?Lista
    {
        $clave = self::claveNumero($numero);

        foreach (Database::connection()->select('SELECT `id`, `numero` FROM `listas` WHERE `election_position_id` = ?', [$cargoId]) as $fila) {
            if (self::claveNumero((string) $fila['numero']) === $clave) {
                return Lista::find((int) $fila['id']);
            }
        }

        return null;
    }

    /** @param array<string, mixed> $limpios */
    private function insertarLista(int $cargoId, array $limpios): Lista
    {
        $lista = Lista::create([
            'election_position_id' => $cargoId,
            'numero' => $limpios['numero'],
            'nombre' => $limpios['nombre'],
            'tipo' => $limpios['tipo'],
            'es_coalicion' => $limpios['es_coalicion'],
            'activo' => true,
        ]);
        $this->asegurarAgrupacion($lista);

        return $lista;
    }

    /** La fila 'agrupacion' de la lista (votos solo por el logo): una por lista. */
    private function asegurarAgrupacion(Lista $lista): void
    {
        $db = Database::connection();
        $id = (int) $lista->getKey();
        $existe = $db->selectOne("SELECT `id` FROM `candidates` WHERE `lista_id` = ? AND `tipo` = 'agrupacion' LIMIT 1", [$id]);

        if ($existe !== null) {
            $db->affectingStatement(
                'UPDATE `candidates` SET `partido_politico` = ?, `updated_at` = ? WHERE `id` = ?',
                [$lista->getAttribute('nombre'), Dates::nowString(), (int) $existe['id']]
            );

            return;
        }

        Candidato::create([
            'election_position_id' => (int) $lista->getAttribute('election_position_id'),
            'lista_id' => $id,
            'tipo' => 'agrupacion',
            'orden_inscripcion' => 0,
            'nombre' => self::NOMBRE_AGRUPACION,
            'partido_politico' => $lista->getAttribute('nombre'),
            'numero_tarjeton' => null,
            'activo' => true,
        ]);
    }

    /**
     * @param array<string, mixed> $datos
     * @return array<string, mixed>
     */
    private function validarLista(array $datos): array
    {
        $datos = $this->normalizar($datos, ['numero', 'nombre', 'tipo']);
        $datos['tipo'] ??= 'preferente';

        $limpios = Validator::make($datos, [
            'numero' => 'required|string|max:20',
            'nombre' => 'required|string|max:150',
            'tipo' => 'required|in:' . implode(',', self::TIPOS_LISTA),
        ])->validate();
        $limpios['es_coalicion'] = $this->esVerdadero($datos['es_coalicion'] ?? false);

        return $limpios;
    }

    // =================================================================
    // Candidatos
    // =================================================================

    /**
     * @return list<array<string, mixed>>
     */
    public function listarCandidatos(ElectionPosition $cargo, bool $soloActivos = false): array
    {
        $db = Database::connection();
        $filas = $db->select(
            'SELECT c.`id`, c.`election_position_id`, c.`lista_id`, c.`tipo`, c.`orden_inscripcion`, c.`nombre`, c.`partido_politico`, c.`numero_tarjeton`, c.`foto_url`, c.`activo`,'
            . ' (SELECT COUNT(*) FROM `precount_votes` v WHERE v.`candidate_id` = c.`id`) AS votos_registrados'
            . ' FROM `candidates` c WHERE c.`election_position_id` = ?' . ($soloActivos ? ' AND c.`activo` = 1' : '')
            . ' ORDER BY c.`lista_id`, c.`tipo`, CAST(c.`numero_tarjeton` AS UNSIGNED), c.`numero_tarjeton`, c.`id`',
            [(int) $cargo->getKey()]
        );

        return array_map(static fn (array $f): array => [
            'id' => (int) $f['id'],
            'election_position_id' => (int) $f['election_position_id'],
            'lista_id' => $f['lista_id'] === null ? null : (int) $f['lista_id'],
            'tipo' => $f['tipo'],
            'orden_inscripcion' => $f['orden_inscripcion'] === null ? null : (int) $f['orden_inscripcion'],
            'nombre' => $f['nombre'],
            'partido_politico' => $f['partido_politico'],
            'numero_tarjeton' => $f['numero_tarjeton'],
            'foto_url' => $f['foto_url'],
            'activo' => (bool) $f['activo'],
            'tiene_votos' => (int) $f['votos_registrados'] > 0,
        ], $filas);
    }

    /** @param array<string, mixed> $datos */
    public function crearCandidato(ElectionPosition $cargo, array $datos): Candidato
    {
        $limpios = $this->validarCandidato($datos, false);

        return Database::connection()->transaction(function () use ($cargo, $limpios): Candidato {
            $this->bloquearCargo((int) $cargo->getKey());
            $listaId = $this->listaDelCargo((int) $cargo->getKey(), $limpios['lista_id'] ?? null);
            $this->exigirNumeroLibre((int) $cargo->getKey(), (string) $limpios['numero_tarjeton'], null, $listaId);
            $limpios['lista_id'] = $listaId;

            if ($listaId !== null && empty($limpios['partido_politico'])) {
                $limpios['partido_politico'] = (string) Database::connection()->selectOne('SELECT `nombre` FROM `listas` WHERE `id` = ?', [$listaId])['nombre'];
            }

            return Candidato::create(['election_position_id' => (int) $cargo->getKey(), 'tipo' => 'candidato'] + $limpios + ['activo' => true]);
        });
    }

    /** @param array<string, mixed> $datos */
    public function actualizarCandidato(Candidato $candidato, array $datos): Candidato
    {
        $limpios = $this->validarCandidato($datos, true);

        return Database::connection()->transaction(function () use ($candidato, $limpios): Candidato {
            $cargoId = (int) $candidato->getAttribute('election_position_id');
            $this->bloquearCargo($cargoId);

            if (($candidato->getAttribute('tipo') ?? 'candidato') === 'agrupacion') {
                throw new ValidationException(['nombre' => ['La fila de la agrupacion (votos solo por el logo) no se edita: se administra con la lista.']]);
            }

            if (array_key_exists('lista_id', $limpios)) {
                $limpios['lista_id'] = $this->listaDelCargo($cargoId, $limpios['lista_id']);
            }

            if (isset($limpios['numero_tarjeton'])) {
                $this->exigirNumeroLibre(
                    $cargoId,
                    (string) $limpios['numero_tarjeton'],
                    (int) $candidato->getKey(),
                    array_key_exists('lista_id', $limpios) ? $limpios['lista_id'] : ($candidato->getAttribute('lista_id') === null ? null : (int) $candidato->getAttribute('lista_id'))
                );
            }

            $candidato->update($limpios);

            return $candidato;
        });
    }

    public function cambiarEstadoCandidato(Candidato $candidato, bool $activo): Candidato
    {
        $candidato->update(['activo' => $activo]);

        return $candidato;
    }

    /** @throws HttpException 409 si el candidato tiene votos registrados */
    public function borrarCandidato(Candidato $candidato): void
    {
        if ($this->candidatoTieneVotos((int) $candidato->getKey())) {
            throw new HttpException('El candidato tiene votos registrados y no se puede borrar: desactivelo.', 409);
        }

        $candidato->delete();
    }

    public function candidatoTieneVotos(int $candidatoId): bool
    {
        return $this->contar('SELECT COUNT(*) AS n FROM `precount_votes` WHERE `candidate_id` = ?', [$candidatoId]) > 0
            || $this->contar('SELECT COUNT(*) AS n FROM `precount_aggregates` WHERE `candidate_id` = ?', [$candidatoId]) > 0;
    }

    // =================================================================
    // Numeros del tarjeton (tambien los usa la importacion masiva)
    // =================================================================

    /** '01' y '1' son el mismo numero; los alfanumericos se comparan en mayusculas. */
    public static function claveNumero(string $numero): string
    {
        $numero = trim($numero);

        if (ctype_digit($numero)) {
            $sinCeros = ltrim($numero, '0');

            return $sinCeros === '' ? '0' : $sinCeros;
        }

        return strtoupper($numero);
    }

    /** El voto en blanco es un total del acta, no un candidato. */
    public static function esVotoEnBlanco(string $nombre): bool
    {
        return in_array(PerfilesDivipol::normalizarNombre($nombre), ['BLANCO', 'EN BLANCO', 'VOTO EN BLANCO', 'VOTOS EN BLANCO', 'VOTO BLANCO'], true);
    }

    // =================================================================
    // Internos
    // =================================================================

    /**
     * @param array<string, mixed> $datos
     * @return array<string, mixed>
     */
    private function validarCargo(array $datos, bool $parcial): array
    {
        $datos = $this->normalizar($datos, ['tipo', 'nombre', 'nivel', 'curules', 'tipo_eleccion']);
        $obligatorio = $parcial ? 'sometimes|required|' : 'required|';

        return Validator::make($datos, [
            'tipo' => $obligatorio . 'string|max:50|regex:/^[a-z0-9_]+$/',
            'nombre' => $obligatorio . 'string|max:150',
            'nivel' => $obligatorio . 'in:' . implode(',', self::NIVELES),
            'curules' => 'sometimes|nullable|integer|min:1|max:200',
            'tipo_eleccion' => 'sometimes|nullable|in:uninominal,corporacion',
        ], [
            'curules.min' => 'Las curules van de 1 a 200.',
            'curules.max' => 'Las curules van de 1 a 200.',
            'tipo.regex' => 'El tipo va en minusculas, sin espacios ni tildes (alcaldia, concejo, gobernacion...).',
        ])->validate();
    }

    /**
     * @param array<string, mixed> $datos
     * @return array<string, mixed>
     */
    private function validarCandidato(array $datos, bool $parcial): array
    {
        $datos = $this->normalizar($datos, ['nombre', 'partido_politico', 'numero_tarjeton', 'foto_url', 'lista_id', 'orden_inscripcion']);
        $obligatorio = $parcial ? 'sometimes|required|' : 'required|';

        $limpios = Validator::make($datos, [
            'nombre' => $obligatorio . 'string|max:200',
            'numero_tarjeton' => $obligatorio . 'string|max:20',
            'partido_politico' => 'nullable|string|max:150',
            'foto_url' => 'nullable|string|max:255',
            'activo' => 'sometimes|nullable|boolean',
            'lista_id' => 'sometimes|nullable|integer',
            'orden_inscripcion' => 'sometimes|nullable|integer|min:1|max:999',
        ])->validate();

        if (isset($limpios['nombre']) && self::esVotoEnBlanco((string) $limpios['nombre'])) {
            throw new ValidationException(['nombre' => [
                'El voto en blanco no es un candidato: se registra como total del acta (votos en blanco).',
            ]]);
        }

        if (array_key_exists('activo', $limpios)) {
            $limpios['activo'] = $this->esVerdadero($limpios['activo']);
        }

        return $limpios;
    }

    /**
     * Recorta los textos y convierte en texto lo escalar (un numero de
     * tarjeton llega como 5 desde JSON); lo vacio queda en null.
     *
     * @param array<string, mixed> $datos
     * @param list<string> $textos
     * @return array<string, mixed>
     */
    private function normalizar(array $datos, array $textos): array
    {
        foreach ($textos as $campo) {
            if (array_key_exists($campo, $datos) && is_scalar($datos[$campo]) && !is_bool($datos[$campo])) {
                $valor = trim((string) $datos[$campo]);
                $datos[$campo] = $valor === '' ? null : $valor;
            }
        }

        return $datos;
    }

    private function esVerdadero(mixed $valor): bool
    {
        return in_array($valor, [true, 1, '1', 'true'], true);
    }

    private function desactivarTodas(?int $exceptoId = null): void
    {
        Database::connection()->affectingStatement(
            'UPDATE `elections` SET `activa` = 0, `updated_at` = ? WHERE `activa` = 1' . ($exceptoId === null ? '' : ' AND `id` <> ?'),
            $exceptoId === null ? [Dates::nowString()] : [Dates::nowString(), $exceptoId]
        );
    }

    /** Serializa las altas y cambios de numero de un mismo cargo. */
    private function bloquearCargo(int $cargoId): void
    {
        Database::connection()->selectOne('SELECT `id` FROM `election_positions` WHERE `id` = ? FOR UPDATE', [$cargoId]);
    }

    /** @throws ValidationException 422 si otro candidato del cargo ya usa el numero */
    private function exigirNumeroLibre(int $cargoId, string $numero, ?int $exceptoId, ?int $listaId = null): void
    {
        $clave = self::claveNumero($numero);

        // El numero es unico por (cargo, lista): en una corporacion se repite entre listas.
        foreach (Database::connection()->select(
            "SELECT `id`, `numero_tarjeton`, `nombre` FROM `candidates` WHERE `election_position_id` = ? AND `tipo` = 'candidato' AND `lista_id` <=> ?",
            [$cargoId, $listaId]
        ) as $fila) {
            if (($exceptoId === null || (int) $fila['id'] !== $exceptoId)
                && $fila['numero_tarjeton'] !== null
                && self::claveNumero((string) $fila['numero_tarjeton']) === $clave
            ) {
                throw new ValidationException(['numero_tarjeton' => [
                    "El numero {$numero} ya lo tiene {$fila['nombre']} en este cargo.",
                ]]);
            }
        }
    }

    /** @throws ValidationException 422 si la lista no es del cargo */
    private function listaDelCargo(int $cargoId, mixed $listaId): ?int
    {
        $id = $this->enteroOpcional($listaId);

        if ($id === null) {
            return null;
        }

        if (Database::connection()->selectOne('SELECT 1 AS ok FROM `listas` WHERE `id` = ? AND `election_position_id` = ?', [$id, $cargoId]) === null) {
            throw new ValidationException(['lista_id' => ['La lista no existe en este cargo.']]);
        }

        return $id;
    }

    /** @throws ValidationException 422 si la eleccion ya tiene un cargo con ese nombre */
    private function exigirNombreDeCargoLibre(int $eleccionId, string $nombre, ?int $exceptoId): void
    {
        $clave = PerfilesDivipol::normalizarNombre($nombre);

        foreach (Database::connection()->select('SELECT `id`, `nombre` FROM `election_positions` WHERE `election_id` = ?', [$eleccionId]) as $fila) {
            if (($exceptoId === null || (int) $fila['id'] !== $exceptoId) && PerfilesDivipol::normalizarNombre((string) $fila['nombre']) === $clave) {
                throw new ValidationException(['nombre' => ['La eleccion ya tiene un cargo con ese nombre.']]);
            }
        }
    }

    /** @param list<mixed> $parametros */
    private function contar(string $sql, array $parametros): int
    {
        return (int) (Database::connection()->selectOne($sql, $parametros)['n'] ?? 0);
    }

    /** @return array<string, mixed> */
    public function datosEleccion(Election $e): array
    {
        $id = (int) $e->getKey();

        return [
            'id' => $id,
            'year' => $e->getAttribute('year'),
            'tipo' => $e->getAttribute('tipo'),
            'fecha' => $e->getAttribute('fecha') instanceof \DateTimeInterface ? $e->getAttribute('fecha')->format('Y-m-d') : (string) $e->getAttribute('fecha'),
            'nombre' => $e->getAttribute('nombre'),
            'activa' => (bool) $e->getAttribute('activa'),
            'cargos' => $this->contar('SELECT COUNT(*) AS n FROM `election_positions` WHERE `election_id` = ?', [$id]),
            'candidatos' => $this->contar(
                'SELECT COUNT(*) AS n FROM `candidates` c JOIN `election_positions` p ON p.`id` = c.`election_position_id` WHERE p.`election_id` = ?',
                [$id]
            ),
            'actas' => $this->contar(
                'SELECT COUNT(*) AS n FROM `precount_records` r JOIN `election_positions` p ON p.`id` = r.`election_position_id` WHERE p.`election_id` = ?',
                [$id]
            ),
        ];
    }

    /** @return array<string, mixed> */
    public function datosCargo(ElectionPosition $c): array
    {
        $id = (int) $c->getKey();

        return [
            'id' => $id,
            'election_id' => (int) $c->getAttribute('election_id'),
            'tipo' => $c->getAttribute('tipo'),
            'nombre' => $c->getAttribute('nombre'),
            'nivel' => $c->getAttribute('nivel'),
            'departamento_id' => $c->getAttribute('departamento_id') === null ? null : (int) $c->getAttribute('departamento_id'),
            'municipio_id' => $c->getAttribute('municipio_id') === null ? null : (int) $c->getAttribute('municipio_id'),
            'zona_electoral_id' => $c->getAttribute('zona_electoral_id') === null ? null : (int) $c->getAttribute('zona_electoral_id'),
            'curules' => $c->getAttribute('curules') === null ? null : (int) $c->getAttribute('curules'),
            'tipo_eleccion' => $c->getAttribute('tipo_eleccion'),
            'tipo_eleccion_efectivo' => CargoTerritorioService::tipoEleccion((string) $c->getAttribute('tipo'), $c->getAttribute('tipo_eleccion')),
            'listas' => $this->contar('SELECT COUNT(*) AS n FROM `listas` WHERE `election_position_id` = ?', [$id]),
            'territorio' => (new CargoTerritorioService())->etiqueta(
                $c->getAttribute('departamento_id') === null ? null : (int) $c->getAttribute('departamento_id'),
                $c->getAttribute('municipio_id') === null ? null : (int) $c->getAttribute('municipio_id')
            ),
            'candidatos' => $this->contar("SELECT COUNT(*) AS n FROM `candidates` WHERE `election_position_id` = ? AND `tipo` = 'candidato'", [$id]),
            'actas' => $this->contar('SELECT COUNT(*) AS n FROM `precount_records` WHERE `election_position_id` = ?', [$id]),
        ];
    }

    /** @return array<string, mixed> */
    public function datosCandidato(Candidato $c): array
    {
        return [
            'id' => (int) $c->getKey(),
            'election_position_id' => (int) $c->getAttribute('election_position_id'),
            'nombre' => $c->getAttribute('nombre'),
            'partido_politico' => $c->getAttribute('partido_politico'),
            'numero_tarjeton' => $c->getAttribute('numero_tarjeton'),
            'lista_id' => $c->getAttribute('lista_id') === null ? null : (int) $c->getAttribute('lista_id'),
            'tipo' => $c->getAttribute('tipo') ?? 'candidato',
            'orden_inscripcion' => $c->getAttribute('orden_inscripcion') === null ? null : (int) $c->getAttribute('orden_inscripcion'),
            'foto_url' => $c->getAttribute('foto_url'),
            'activo' => (bool) $c->getAttribute('activo'),
            'tiene_votos' => $this->candidatoTieneVotos((int) $c->getKey()),
        ];
    }
}
