<?php

declare(strict_types=1);

namespace App\Services\Divipol;

use App\Core\Config;
use App\Core\Database;
use App\Core\Dates;
use App\Models\PuestoVotacion;
use App\Models\ZonaElectoral;

/**
 * Importacion de puestos y mesas por NOMBRE, sin codigos de la Registraduria.
 *
 * Lo usa DivipolImportService (comparte con el su estado: contadores, caches
 * de departamentos y municipios, modo simulacion, mesas pendientes) para dos
 * perfiles:
 *
 *   - divipole_2023 (`puestos_sin_codigo`): departamento y municipio se
 *     resuelven por nombre; el puesto se empareja por municipio + nombre
 *     normalizado. Si no existe se crea con un codigo SINTETICO estable,
 *     DANE del municipio (5) + 'S' + 3 caracteres en base 36 sacados de un
 *     hash del nombre normalizado (si el sufijo ya esta ocupado se prueba el
 *     siguiente). Marca metadata {codigo_sintetico: true, fuente}. No crea
 *     mesas: avisa "puesto sin mesas". Un puesto que ya existe (con codigo
 *     real o sintetico) solo recibe los datos que le faltan.
 *   - mesas_por_puesto: localiza un puesto que YA existe (por codigo, o por
 *     municipio + nombre) y le crea las mesas 1..N y su potencial.
 *
 * Los errores de fila se lanzan antes de escribir nada de esa fila.
 *
 * La reconciliacion del codigo sintetico con el real la hace
 * DivipolImportService::asegurarPuesto, con los helpers de aqui.
 */
trait ImportaPorNombre
{
    /** @var array<int, array<string, array<string, mixed>>> municipio_id => nombre normalizado => puesto */
    private array $puestosPorMunicipio = [];

    /** @var array<int, array<string, true>> municipio_id => codigos de puesto ocupados */
    private array $codigosPorMunicipio = [];

    /** @var array<int, array<string, true>> municipio_id => nombres normalizados repetidos en la base */
    private array $nombresRepetidos = [];

    /** @var array<int, array<string, array<string, mixed>>> municipio_id => nombre normalizado => puesto sintetico */
    private array $sinteticosPorMunicipio = [];

    /** @var array<int, array<string, true>> municipio_id => nombres de puesto ya vistos en el archivo */
    private array $vistosPorMunicipio = [];

    /** @var array<int, true> puestos de mesas_por_puesto ya vistos en el archivo */
    private array $puestosConMesasVistos = [];

    /** @var array<string, list<int>>|null nombre normalizado => ids de municipio (todo el pais) */
    private ?array $municipiosPorNombreGlobal = null;

    private function reiniciarPorNombre(): void
    {
        $this->puestosPorMunicipio = [];
        $this->codigosPorMunicipio = [];
        $this->nombresRepetidos = [];
        $this->sinteticosPorMunicipio = [];
        $this->vistosPorMunicipio = [];
        $this->puestosConMesasVistos = [];
        $this->municipiosPorNombreGlobal = null;
    }

    /** @param array<int, list<string>> $bloque numero de fila => celdas */
    private function procesarBloquePorNombre(array $bloque): void
    {
        $tipo = $this->perfiles->tipo($this->perfilId);

        foreach ($bloque as $numero => $celdas) {
            ++$this->filasLeidas;

            try {
                $registro = $this->perfiles->extraer($this->perfilId, $this->mapa, $celdas);
                $this->avisarCoordenadas($numero, $registro);

                if ($tipo === 'puestos_sin_codigo') {
                    $this->importarPuestoSinCodigo($numero, $registro);
                } else {
                    $this->importarMesasDePuesto($numero, $registro);
                }
            } catch (FilaInvalidaException $e) {
                $this->registrarError($numero, $e->entidad, $e->getMessage());
            } catch (FilaOmitidaException $e) {
                ++$this->filasOmitidas;
                $this->registrarAdvertencia($numero, 'puestos', $e->tipo, $e->getMessage());
            }
        }

        $this->volcarMesasPendientes();
    }

    /**
     * Una coordenada fuera de Colombia no rechaza la fila: el extractor ya la dejo
     * en null y aqui se avisa. Lo usan los dos recorridos (por codigos y por nombre).
     *
     * @param array<string, mixed> $registro
     */
    private function avisarCoordenadas(int $fila, array $registro): void
    {
        if (!empty($registro['coordenadas_aviso'])) {
            $this->registrarAdvertencia($fila, 'puestos', 'coordenadas_invalidas', (string) $registro['coordenadas_aviso']);
        }
    }

    // =================================================================
    // Departamento y municipio por nombre
    // =================================================================

    /** @return array<string, mixed> fila del departamento */
    private function resolverDepartamentoPorNombre(string $nombre): array
    {
        $normalizado = PerfilesDivipol::normalizarNombre($nombre);
        $id = $this->deptoPorNombre[$normalizado] ?? null;

        if ($id === null) {
            $codigoDane = ((array) Config::get('divipol.alias_departamentos', []))[$normalizado] ?? null;
            $id = $codigoDane === null ? null : ($this->deptoPorCodigo[(string) $codigoDane] ?? null);
        }

        if ($id === null) {
            throw new FilaInvalidaException("No se encontro el departamento '{$nombre}' en la base.", 'municipios');
        }

        $this->contar('departamentos', 'sin_cambio', $id);

        return $this->deptos[$id];
    }

    /**
     * Municipio por nombre dentro de un departamento: primero el alias de
     * config/divipol.php, luego el nombre y sus variantes de escritura.
     *
     * @param array<string, mixed> $departamento
     * @return array<string, mixed> fila del municipio
     */
    private function resolverMunicipioPorNombre(array $departamento, string $nombre): array
    {
        $alias = ((array) Config::get('divipol.alias_municipios', []))[$departamento['codigo'] . '|' . PerfilesDivipol::normalizarNombre($nombre)] ?? null;

        if ($alias !== null) {
            $fila = $this->municipioPorCodigoDane((string) $alias);

            if ($fila !== null) {
                $this->contar('municipios', 'sin_cambio', (int) $fila['id']);

                return $fila;
            }
        }

        $indice = $this->municipiosDelDepartamento((int) $departamento['id']);

        foreach (PerfilesDivipol::variantesNombre($nombre) as $variante) {
            if (isset($indice[$variante])) {
                $this->contar('municipios', 'sin_cambio', $indice[$variante]);

                return $this->munis[$indice[$variante]];
            }
        }

        throw new FilaInvalidaException(
            "No se resolvio el municipio '{$nombre}' en {$departamento['nombre']}: no esta en la base con ese nombre. "
            . "Agreguelo a 'alias_municipios' de config/divipol.php si el DANE lo escribe distinto.",
            'municipios'
        );
    }

    /** @return array<string, mixed>|null */
    private function municipioPorCodigoDane(string $codigo): ?array
    {
        if (!array_key_exists($codigo, $this->munPorCodigo)) {
            $fila = Database::connection()->selectOne(
                'SELECT `id`, `codigo`, `codigo_registraduria`, `nombre`, `nombre_oficial`, `departamento_id` FROM `municipios` WHERE `codigo` = ?',
                [$codigo]
            );

            if ($fila === null) {
                $this->munPorCodigo[$codigo] = null;
            } else {
                $this->munPorCodigo[$codigo] = (int) $fila['id'];
                $this->munis[(int) $fila['id']] ??= $fila;
            }
        }

        $id = $this->munPorCodigo[$codigo];

        return $id === null ? null : $this->munis[$id];
    }

    /**
     * Municipio de una fila sin departamento: solo vale si el nombre es unico en el pais.
     *
     * @return array<string, mixed>
     */
    private function resolverMunicipioGlobal(string $nombre): array
    {
        if ($this->municipiosPorNombreGlobal === null) {
            $this->municipiosPorNombreGlobal = [];

            foreach (Database::connection()->select('SELECT `id`, `nombre`, `nombre_oficial` FROM `municipios`') as $fila) {
                foreach (['nombre', 'nombre_oficial'] as $columna) {
                    if ($fila[$columna] !== null && $fila[$columna] !== '') {
                        $clave = PerfilesDivipol::normalizarNombre((string) $fila[$columna]);
                        $this->municipiosPorNombreGlobal[$clave][(int) $fila['id']] = (int) $fila['id'];
                    }
                }
            }

            $this->municipiosPorNombreGlobal = array_map('array_values', $this->municipiosPorNombreGlobal);
        }

        $ids = [];

        foreach (PerfilesDivipol::variantesNombre($nombre) as $variante) {
            foreach ($this->municipiosPorNombreGlobal[$variante] ?? [] as $id) {
                $ids[$id] = $id;
            }

            if ($ids !== []) {
                break;
            }
        }

        if ($ids === []) {
            throw new FilaInvalidaException("No se encontro el municipio '{$nombre}' en la base.", 'municipios');
        }

        if (count($ids) > 1) {
            throw new FilaInvalidaException(
                "El municipio '{$nombre}' existe en varios departamentos: agregue la columna departamento o codigo_municipio.",
                'municipios'
            );
        }

        $id = (int) array_key_first($ids);

        if (!isset($this->munis[$id])) {
            $fila = Database::connection()->selectOne(
                'SELECT `id`, `codigo`, `codigo_registraduria`, `nombre`, `nombre_oficial`, `departamento_id` FROM `municipios` WHERE `id` = ?',
                [$id]
            );
            $this->munis[$id] = $fila;
        }

        $this->contar('municipios', 'sin_cambio', $id);

        return $this->munis[$id];
    }

    // =================================================================
    // Puestos de un municipio (cache por ejecucion)
    // =================================================================

    /** @return array<string, array<string, mixed>> nombre normalizado => puesto */
    private function puestosDelMunicipio(int $municipioId): array
    {
        if (isset($this->puestosPorMunicipio[$municipioId])) {
            return $this->puestosPorMunicipio[$municipioId];
        }

        $db = Database::connection();
        $conMesas = [];

        foreach ($db->select(
            'SELECT DISTINCT m.`puesto_votacion_id` FROM `mesas` m JOIN `puestos_votacion` p ON p.`id` = m.`puesto_votacion_id` WHERE p.`municipio_id` = ?',
            [$municipioId]
        ) as $fila) {
            $conMesas[(int) $fila['puesto_votacion_id']] = true;
        }

        $indice = [];
        $this->codigosPorMunicipio[$municipioId] = [];
        $this->nombresRepetidos[$municipioId] = [];

        foreach ($db->select(
            'SELECT `id`, `codigo`, `nombre`, `direccion`, `barrio`, `zona`, `latitud`, `longitud`, `zona_electoral_id`,'
            . ' `numero_mesas`, `votantes_habilitados`, `metadata` FROM `puestos_votacion` WHERE `municipio_id` = ? ORDER BY `id`',
            [$municipioId]
        ) as $fila) {
            $fila['tiene_mesas'] = isset($conMesas[(int) $fila['id']]);
            $clave = PerfilesDivipol::normalizarNombre((string) $fila['nombre']);
            $this->codigosPorMunicipio[$municipioId][(string) $fila['codigo']] = true;

            if (isset($indice[$clave])) {
                $this->nombresRepetidos[$municipioId][$clave] = true;

                continue;
            }

            $indice[$clave] = $fila;
        }

        return $this->puestosPorMunicipio[$municipioId] = $indice;
    }

    // =================================================================
    // divipole_2023: puestos sin codigo
    // =================================================================

    /** @param array<string, mixed> $registro */
    private function importarPuestoSinCodigo(int $fila, array $registro): void
    {
        $departamento = $this->resolverDepartamentoPorNombre((string) $registro['dpto_nombre']);
        $municipio = $this->resolverMunicipioPorNombre($departamento, (string) $registro['mun_nombre']);
        $municipioId = (int) $municipio['id'];
        $clave = PerfilesDivipol::normalizarNombre((string) $registro['puesto_nombre']);

        if ($clave === '') {
            throw new FilaInvalidaException('El nombre del puesto no tiene letras ni numeros.');
        }

        if (isset($this->vistosPorMunicipio[$municipioId][$clave])) {
            $this->registrarAdvertencia(
                $fila,
                'puestos',
                'puesto_duplicado',
                "El puesto '{$registro['puesto_nombre']}' de {$municipio['nombre']} aparece mas de una vez en el archivo; se usa la primera fila."
            );

            return;
        }

        $this->vistosPorMunicipio[$municipioId][$clave] = true;
        $puestos = $this->puestosDelMunicipio($municipioId);
        $existente = $puestos[$clave] ?? null;

        if ($existente !== null) {
            $this->completarPuestoExistente($existente, $registro, $municipioId, $clave, $municipio);
            $this->avisarSinMesas($fila, $existente, (bool) $existente['tiene_mesas']);

            return;
        }

        $zonaId = $registro['zona_prefijo'] === null ? null : $this->asegurarZonaDeComuna((string) $municipio['codigo'], $municipioId, $registro);
        $codigo = $this->generarCodigoSintetico((string) $municipio['codigo'], $municipioId, $clave);
        $fuente = $this->perfiles->fuente($this->perfilId);
        $zonaIdReal = $zonaId !== null && $zonaId > 0 ? $zonaId : null;

        if ($this->real) {
            $id = (int) PuestoVotacion::create([
                'codigo' => $codigo,
                'municipio_id' => $municipioId,
                'zona_electoral_id' => $zonaIdReal,
                'nombre' => $registro['puesto_nombre'],
                'direccion' => $registro['direccion'] ?? '',
                'barrio' => $registro['barrio'],
                'zona' => $registro['zona'],
                'latitud' => $registro['latitud'],
                'longitud' => $registro['longitud'],
                'votantes_habilitados' => 0,
                'numero_mesas' => 0,
                'metadata' => ['codigo_sintetico' => true, 'fuente' => $fuente] + ($registro['corporaciones'] === null ? [] : ['corporaciones' => $registro['corporaciones']]),
            ])->getKey();
        } else {
            $id = --$this->idSimulado;
        }

        $nuevo = [
            'id' => $id,
            'codigo' => $codigo,
            'nombre' => $registro['puesto_nombre'],
            'direccion' => $registro['direccion'] ?? '',
            'barrio' => $registro['barrio'],
            'zona' => $registro['zona'],
            'latitud' => $registro['latitud'],
            'longitud' => $registro['longitud'],
            'zona_electoral_id' => $zonaIdReal,
            'numero_mesas' => 0,
            'votantes_habilitados' => 0,
            'tiene_mesas' => false,
        ];

        $this->puestosPorMunicipio[$municipioId][$clave] = $nuevo;
        $this->codigosPorMunicipio[$municipioId][$codigo] = true;
        $this->puestosRun[$codigo] = $id;
        $this->codigoPorPuesto[$id] = $codigo;
        $this->contar('puestos', 'creados', $id);
        $this->avisarSinMesas($fila, $nuevo, false);
    }

    /**
     * Un puesto que ya esta en la base solo recibe lo que le falta (direccion,
     * comuna, zona, coordenadas): no se pisan datos que pudo cargar el archivo
     * oficial.
     *
     * @param array<string, mixed> $existente
     * @param array<string, mixed> $registro
     * @param array<string, mixed> $municipio
     */
    private function completarPuestoExistente(array $existente, array $registro, int $municipioId, string $clave, array $municipio): void
    {
        $id = (int) $existente['id'];
        $cambios = [];

        foreach (['direccion', 'barrio', 'zona'] as $columna) {
            if (($existente[$columna] === null || $existente[$columna] === '') && $registro[$columna] !== null && $registro[$columna] !== '') {
                $cambios[$columna] = $registro[$columna];
            }
        }

        foreach (['latitud', 'longitud'] as $columna) {
            if ($existente[$columna] === null && $registro[$columna] !== null) {
                $cambios[$columna] = $registro[$columna];
            }
        }

        if ($existente['zona_electoral_id'] === null && $registro['zona_prefijo'] !== null) {
            $zonaId = $this->asegurarZonaDeComuna((string) $municipio['codigo'], $municipioId, $registro);

            if ($zonaId > 0) {
                $cambios['zona_electoral_id'] = $zonaId;
            }
        }

        // Corporaciones que se votan en el puesto: se fusionan en metadata sin tocar sus otras claves.
        if ($registro['corporaciones'] !== null) {
            $metadata = json_decode((string) ($existente['metadata'] ?? ''), true);
            $metadata = is_array($metadata) ? $metadata : [];

            if (($metadata['corporaciones'] ?? null) !== $registro['corporaciones']) {
                $metadata['corporaciones'] = $registro['corporaciones'];
                $cambios['metadata'] = $metadata;
            }
        }

        $this->puestosRun[(string) $existente['codigo']] = $id;
        $this->codigoPorPuesto[$id] = (string) $existente['codigo'];

        if ($cambios === []) {
            $this->contar('puestos', 'sin_cambio', $id);

            return;
        }

        if ($this->real) {
            PuestoVotacion::find($id)?->update($cambios);
        }

        if (isset($cambios['metadata'])) {
            $cambios['metadata'] = json_encode($cambios['metadata'], JSON_UNESCAPED_UNICODE);
        }

        $this->puestosPorMunicipio[$municipioId][$clave] = $cambios + $existente;
        $this->contar('puestos', 'actualizados', $id);
    }

    /** @param array<string, mixed> $puesto */
    private function avisarSinMesas(int $fila, array $puesto, bool $tieneMesas): void
    {
        if (!$tieneMesas) {
            $this->registrarAdvertencia(
                $fila,
                'mesas',
                'puesto_sin_mesas',
                "El puesto {$puesto['codigo']} no tiene mesas: cargue el numero de mesas con el perfil mesas_por_puesto o con el archivo oficial."
            );
        }
    }

    /**
     * Zona de una comuna / localidad / corregimiento: codigo DANE del municipio
     * + 'C' + prefijo de dos digitos (8 caracteres). La 'C' la distingue de las
     * zonas de la Registraduria (7 caracteres), que no son lo mismo que las comunas.
     *
     * @param array<string, mixed> $registro
     */
    private function asegurarZonaDeComuna(string $codigoMunicipio, int $municipioId, array $registro): int
    {
        $codigo = $codigoMunicipio . 'C' . $registro['zona_prefijo'];

        if (isset($this->zonasRun[$codigo])) {
            return $this->zonasRun[$codigo];
        }

        $existente = Database::connection()->selectOne('SELECT `id` FROM `zonas_electorales` WHERE `codigo` = ?', [$codigo]);

        if ($existente !== null) {
            $this->zonasRun[$codigo] = (int) $existente['id'];
            $this->contar('zonas', 'sin_cambio', $this->zonasRun[$codigo]);

            return $this->zonasRun[$codigo];
        }

        $nombre = $registro['barrio'] !== null && $registro['barrio'] !== '' ? (string) $registro['barrio'] : 'Zona ' . $registro['zona_prefijo'];

        if ($this->real) {
            $id = (int) ZonaElectoral::create([
                'codigo' => $codigo,
                'municipio_id' => $municipioId,
                'tipo' => (string) ($registro['zona_tipo'] ?? 'comuna'),
                'nombre' => mb_substr($nombre, 0, 100),
                'numero' => (int) $registro['zona_prefijo'],
            ])->getKey();
        } else {
            $id = --$this->idSimulado;
        }

        $this->zonasRun[$codigo] = $id;
        $this->contar('zonas', 'creados', $id);

        return $id;
    }

    /**
     * Codigo sintetico estable: municipio (5) + 'S' + 3 caracteres base 36 del
     * hash del nombre normalizado. Si esta ocupado se prueba el siguiente.
     */
    private function generarCodigoSintetico(string $codigoMunicipio, int $municipioId, string $nombreNormalizado): string
    {
        $espacio = 46656; // 36^3
        $base = crc32($nombreNormalizado) % $espacio;

        for ($i = 0; $i < $espacio; ++$i) {
            $sufijo = str_pad(strtoupper(base_convert((string) (($base + $i) % $espacio), 10, 36)), 3, '0', STR_PAD_LEFT);
            $codigo = $codigoMunicipio . 'S' . $sufijo;

            if (!isset($this->codigosPorMunicipio[$municipioId][$codigo])) {
                return $codigo;
            }
        }

        throw new FilaInvalidaException("No quedan codigos sinteticos libres en el municipio {$codigoMunicipio}.", 'puestos');
    }

    // =================================================================
    // Reconciliacion: sintetico -> codigo real
    // =================================================================

    /**
     * Si el municipio tiene un puesto con codigo sintetico y el mismo nombre
     * normalizado, le pone el codigo real (conserva el id, las mesas y las
     * asignaciones) y lo devuelve como puesto existente. En simulacion solo lo
     * localiza. Null si no hay coincidencia.
     *
     * @return array<string, mixed>|null
     */
    private function reconciliarSintetico(string $codigoReal, int $municipioId, string $nombre): ?array
    {
        if ($municipioId <= 0) {
            return null;
        }

        if (!isset($this->sinteticosPorMunicipio[$municipioId])) {
            $this->sinteticosPorMunicipio[$municipioId] = [];

            foreach (Database::connection()->select(
                'SELECT `id`, `codigo`, `municipio_id`, `zona_electoral_id`, `nombre`, `direccion`, `barrio`, `numero_mesas`,'
                . ' `votantes_habilitados`, `zona`, `latitud`, `longitud`, `metadata` FROM `puestos_votacion`'
                . " WHERE `municipio_id` = ? AND JSON_UNQUOTE(JSON_EXTRACT(`metadata`, '$.codigo_sintetico')) = 'true' ORDER BY `id`",
                [$municipioId]
            ) as $fila) {
                $this->sinteticosPorMunicipio[$municipioId][PerfilesDivipol::normalizarNombre((string) $fila['nombre'])] ??= $fila;
            }
        }

        $clave = PerfilesDivipol::normalizarNombre($nombre);
        $sintetico = $this->sinteticosPorMunicipio[$municipioId][$clave] ?? null;

        if ($sintetico === null) {
            return null;
        }

        unset($this->sinteticosPorMunicipio[$municipioId][$clave]);

        $id = (int) $sintetico['id'];
        $anterior = (string) $sintetico['codigo'];
        $metadata = json_decode((string) ($sintetico['metadata'] ?? ''), true);
        $metadata = is_array($metadata) ? $metadata : [];
        $metadata['codigo_sintetico'] = false;
        $metadata['codigo_sintetico_anterior'] = $anterior;

        $db = Database::connection();

        if ($this->real) {
            $db->affectingStatement(
                'UPDATE `puestos_votacion` SET `codigo` = ?, `metadata` = ?, `updated_at` = ? WHERE `id` = ?',
                [$codigoReal, json_encode($metadata, JSON_UNESCAPED_UNICODE), Dates::nowString(), $id]
            );
        }

        $sintetico['codigo'] = $codigoReal;
        $sintetico['metadata'] = json_encode($metadata, JSON_UNESCAPED_UNICODE);

        // Las mesas que ya tiene el puesto cuentan como existentes: no se duplican.
        foreach ($db->select('SELECT `numero` FROM `mesas` WHERE `puesto_votacion_id` = ?', [$id]) as $mesa) {
            $this->mesasExistentes[$id][$this->claveMesa((string) $mesa['numero'])] = true;
        }

        $this->registrarAdvertencia(
            null,
            'puestos',
            'puesto_reconciliado',
            "El puesto '{$sintetico['nombre']}' paso del codigo sintetico {$anterior} al codigo real {$codigoReal}."
        );

        return $sintetico;
    }

    // =================================================================
    // mesas_por_puesto
    // =================================================================

    /** @param array<string, mixed> $registro */
    private function importarMesasDePuesto(int $fila, array $registro): void
    {
        $puesto = $this->localizarPuesto($registro);
        $id = (int) $puesto['id'];
        $codigo = (string) $puesto['codigo'];

        if (isset($this->puestosConMesasVistos[$id])) {
            $this->registrarAdvertencia($fila, 'puestos', 'puesto_duplicado', "El puesto {$codigo} aparece mas de una vez en el archivo; se usa la primera fila.");

            return;
        }

        $this->puestosConMesasVistos[$id] = true;

        if (!isset($this->mesasExistentes[$id])) {
            $this->mesasExistentes[$id] = [];

            foreach (Database::connection()->select('SELECT `numero` FROM `mesas` WHERE `puesto_votacion_id` = ?', [$id]) as $mesa) {
                $this->mesasExistentes[$id][$this->claveMesa((string) $mesa['numero'])] = true;
            }
        }

        $cambios = [];

        if ((int) $puesto['numero_mesas'] !== (int) $registro['mesas']) {
            $cambios['numero_mesas'] = (int) $registro['mesas'];
        }

        if ($registro['potencial'] !== null && (int) $puesto['votantes_habilitados'] !== (int) $registro['potencial']) {
            $cambios['votantes_habilitados'] = (int) $registro['potencial'];
        }

        if ($cambios !== []) {
            if ($this->real) {
                PuestoVotacion::find($id)?->update($cambios);
            }

            $this->contar('puestos', 'actualizados', $id);
        } else {
            $this->contar('puestos', 'sin_cambio', $id);
        }

        $this->puestosRun[$codigo] = $id;
        $this->codigoPorPuesto[$id] = $codigo;
        $this->importarMesas($fila, $codigo, $id, $registro);
    }

    /**
     * Puesto existente al que se refiere una fila de mesas_por_puesto.
     *
     * @param array<string, mixed> $registro
     * @return array<string, mixed>
     */
    private function localizarPuesto(array $registro): array
    {
        $db = Database::connection();

        if ($registro['puesto_codigo'] !== null) {
            $fila = $db->selectOne(
                'SELECT `id`, `codigo`, `numero_mesas`, `votantes_habilitados` FROM `puestos_votacion` WHERE `codigo` = ?',
                [$registro['puesto_codigo']]
            );

            if ($fila === null) {
                throw new FilaInvalidaException("El puesto {$registro['puesto_codigo']} no existe: importelo antes (perfil divipole_2023 o el archivo oficial).", 'puestos');
            }

            return $fila;
        }

        if ($registro['mun_codigo'] !== null) {
            $municipio = $this->municipioPorCodigoDane((string) $registro['mun_codigo']);

            if ($municipio === null) {
                throw new FilaInvalidaException("El municipio {$registro['mun_codigo']} no existe en la base.", 'municipios');
            }
        } elseif ($registro['dpto_nombre'] !== null) {
            $municipio = $this->resolverMunicipioPorNombre(
                $this->resolverDepartamentoPorNombre((string) $registro['dpto_nombre']),
                (string) $registro['mun_nombre']
            );
        } else {
            $municipio = $this->resolverMunicipioGlobal((string) $registro['mun_nombre']);
        }

        $municipioId = (int) $municipio['id'];
        $clave = PerfilesDivipol::normalizarNombre((string) $registro['puesto_nombre']);
        $puestos = $this->puestosDelMunicipio($municipioId);

        if (!isset($puestos[$clave])) {
            throw new FilaInvalidaException(
                "No se encontro el puesto '{$registro['puesto_nombre']}' en {$municipio['nombre']}: importe antes los puestos (perfil divipole_2023) o use codigo_puesto.",
                'puestos'
            );
        }

        if (isset($this->nombresRepetidos[$municipioId][$clave])) {
            throw new FilaInvalidaException(
                "Hay varios puestos llamados '{$registro['puesto_nombre']}' en {$municipio['nombre']}: use codigo_puesto.",
                'puestos'
            );
        }

        return $puestos[$clave];
    }
}
