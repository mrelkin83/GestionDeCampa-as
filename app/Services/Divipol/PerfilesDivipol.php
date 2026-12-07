<?php

declare(strict_types=1);

namespace App\Services\Divipol;

use App\Core\Config;

/**
 * Perfiles de archivo DIVIPOL (config/divipol.php): reconoce las columnas,
 * detecta el perfil por los encabezados y convierte una fila del archivo en
 * un registro normalizado con sus codigos partidos en dd / mmm / zz / pp.
 *
 * No toca la base de datos: resolver esos codigos contra departamentos y
 * municipios es trabajo del servicio de importacion.
 */
final class PerfilesDivipol
{
    /** @var array<string, array<string, mixed>> */
    private array $perfiles;

    /** @param array<string, array<string, mixed>>|null $perfiles solo para pruebas */
    public function __construct(?array $perfiles = null)
    {
        $this->perfiles = $perfiles ?? (array) Config::get('divipol.perfiles', []);
    }

    /** @return array<string, array{etiqueta: string, descripcion: string, sistema: string, exterior: bool}> */
    public function listar(): array
    {
        $lista = [];

        foreach ($this->perfiles as $id => $perfil) {
            $lista[$id] = [
                'etiqueta' => (string) ($perfil['etiqueta'] ?? $id),
                'descripcion' => (string) ($perfil['descripcion'] ?? ''),
                'sistema' => (string) ($perfil['sistema'] ?? 'dane'),
                'exterior' => (bool) ($perfil['exterior'] ?? false),
            ];
        }

        return $lista;
    }

    public function existe(string $id): bool
    {
        return isset($this->perfiles[$id]);
    }

    public function sistema(string $id): string
    {
        return (string) ($this->perfiles[$id]['sistema'] ?? 'dane');
    }

    public function esExterior(string $id): bool
    {
        return (bool) ($this->perfiles[$id]['exterior'] ?? false);
    }

    /**
     * Forma de procesar el perfil: 'estandar' (puestos con codigos),
     * 'puestos_sin_codigo' (divipole_2023: emparejar por nombre) o
     * 'mesas_por_puesto' (completar mesas de puestos existentes).
     */
    public function tipo(string $id): string
    {
        return (string) ($this->perfiles[$id]['tipo'] ?? 'estandar');
    }

    /** Valor del campo `fuente` del perfil (va a la metadata de los puestos que crea). */
    public function fuente(string $id): string
    {
        return (string) ($this->perfiles[$id]['fuente'] ?? $id);
    }

    // -----------------------------------------------------------------
    // Normalizacion
    // -----------------------------------------------------------------

    /** Quita tildes y dieresis; la enie pasa a n. */
    public static function sinTildes(string $texto): string
    {
        return strtr($texto, [
            'á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n',
            'Á' => 'A', 'É' => 'E', 'Í' => 'I', 'Ó' => 'O', 'Ú' => 'U', 'Ü' => 'U', 'Ñ' => 'N',
            'à' => 'a', 'è' => 'e', 'ì' => 'i', 'ò' => 'o', 'ù' => 'u',
            'â' => 'a', 'ê' => 'e', 'î' => 'i', 'ô' => 'o', 'û' => 'u',
        ]);
    }

    /** Clave de un encabezado: minusculas, sin tildes ni espacios ni signos. */
    public static function claveColumna(string $encabezado): string
    {
        return (string) preg_replace('/[^a-z0-9]+/', '', strtolower(self::sinTildes($encabezado)));
    }

    /** Nombre normalizado para comparar: MAYUSCULAS, sin tildes ni puntuacion, espacios simples. */
    public static function normalizarNombre(string $nombre): string
    {
        $limpio = strtoupper(self::sinTildes($nombre));
        $limpio = (string) preg_replace('/[^A-Z0-9]+/', ' ', $limpio);

        return trim($limpio);
    }

    /** Texto de una celda: sin espacios (incluidos los no separables) en los extremos. */
    public static function texto(mixed $valor): string
    {
        if ($valor === null) {
            return '';
        }

        return (string) preg_replace('/^[\s\x{00A0}]+|[\s\x{00A0}]+$/u', '', (string) $valor);
    }

    // -----------------------------------------------------------------
    // Columnas y deteccion
    // -----------------------------------------------------------------

    /**
     * Posicion de cada campo logico en el encabezado del archivo.
     *
     * @param list<string> $encabezado
     * @return array<string, int> campo logico => indice de columna
     */
    public function mapearColumnas(string $perfil, array $encabezado): array
    {
        $indice = [];

        foreach ($encabezado as $posicion => $nombre) {
            $clave = self::claveColumna((string) $nombre);

            if ($clave !== '' && !isset($indice[$clave])) {
                $indice[$clave] = $posicion;
            }
        }

        $mapa = [];

        foreach ((array) ($this->perfiles[$perfil]['columnas'] ?? []) as $campo => $alias) {
            foreach ((array) $alias as $nombre) {
                $clave = self::claveColumna((string) $nombre);

                if (isset($indice[$clave])) {
                    $mapa[(string) $campo] = $indice[$clave];

                    break;
                }
            }
        }

        return $mapa;
    }

    /**
     * Requisitos del perfil que el archivo no cumple, en palabras. Vacio si
     * el archivo sirve.
     *
     * @param array<string, int> $mapa
     * @return list<string>
     */
    public function faltantes(string $perfil, array $mapa): array
    {
        $faltan = [];

        foreach ((array) ($this->perfiles[$perfil]['requeridas'] ?? []) as $requisito) {
            $opciones = (array) $requisito;

            foreach ($opciones as $campo) {
                if (isset($mapa[$campo])) {
                    continue 2;
                }
            }

            $faltan[] = implode(' o ', array_map(fn (string $campo): string => $this->describirCampo($perfil, $campo), $opciones));
        }

        return $faltan;
    }

    /**
     * Elige el perfil por los encabezados (y por la primera fila si el
     * perfil lo pide). Devuelve null si ninguno encaja: nunca se adivina.
     *
     * @param list<string> $encabezado
     * @param list<string>|null $primeraFila
     */
    public function detectar(array $encabezado, ?array $primeraFila = null): ?string
    {
        foreach ($this->perfiles as $id => $perfil) {
            $mapa = $this->mapearColumnas((string) $id, $encabezado);

            foreach ((array) ($perfil['firma'] ?? []) as $requisito) {
                $cumple = false;

                foreach ((array) $requisito as $campo) {
                    $cumple = $cumple || isset($mapa[$campo]);
                }

                if (!$cumple) {
                    continue 2;
                }
            }

            foreach ((array) ($perfil['detectar'] ?? []) as $campo => $esperado) {
                if ($primeraFila === null || !isset($mapa[$campo])) {
                    continue 2;
                }

                $valor = self::texto($primeraFila[$mapa[$campo]] ?? '');

                if (ltrim($valor, '0') !== ltrim((string) $esperado, '0')) {
                    continue 2;
                }
            }

            return (string) $id;
        }

        return null;
    }

    private function describirCampo(string $perfil, string $campo): string
    {
        $alias = (array) ($this->perfiles[$perfil]['columnas'][$campo] ?? []);

        return $alias === [] ? $campo : sprintf('%s (%s)', $campo, implode(' / ', array_slice($alias, 0, 3)));
    }

    // -----------------------------------------------------------------
    // Extraccion de una fila
    // -----------------------------------------------------------------

    /**
     * Convierte una fila en un registro normalizado.
     *
     * @param array<string, int> $mapa
     * @param list<string> $fila
     * @return array{
     *     dd: string, mmm: string, zz: string, pp: string,
     *     dpto_nombre: string|null, mun_nombre: string|null, puesto_nombre: string,
     *     direccion: string|null, barrio: string|null, latitud: float|null, longitud: float|null,
     *     potencial: int|null, zona: string, mesas: int|null, mesa: string|null
     * }
     *
     * @throws FilaInvalidaException si la fila no se puede interpretar
     * @throws FilaOmitidaException si es un puesto del exterior
     */
    public function extraer(string $perfil, array $mapa, array $fila): array
    {
        $tipo = $this->tipo($perfil);

        if ($tipo === 'puestos_sin_codigo') {
            return $this->extraerSinCodigo($mapa, $fila);
        }

        if ($tipo === 'mesas_por_puesto') {
            return $this->extraerMesasPorPuesto($mapa, $fila);
        }

        $celda = static fn (string $campo): string => isset($mapa[$campo]) ? self::texto($fila[$mapa[$campo]] ?? '') : '';

        // --- Departamento y municipio: aceptan '31-VALLE DEL CAUCA' ---
        [$dd, $dptoNombre] = $this->codigoYNombre($celda('dpto_codigo'), $celda('dpto_nombre'));
        [$mun, $munNombre] = $this->codigoYNombre($celda('mun_codigo'), $celda('mun_nombre'));

        if ($dd !== null) {
            if (!ctype_digit($dd) || strlen($dd) > 2) {
                throw new FilaInvalidaException("Codigo de departamento invalido: '{$dd}'.", 'municipios');
            }

            $dd = str_pad($dd, 2, '0', STR_PAD_LEFT);
        }

        $mmm = null;

        if ($mun !== null) {
            if (!ctype_digit($mun) || strlen($mun) > 5) {
                throw new FilaInvalidaException("Codigo de municipio invalido: '{$mun}'.", 'municipios');
            }

            if (strlen($mun) > 3) {
                // Codigo completo dd + mmm.
                $mun = str_pad($mun, 5, '0', STR_PAD_LEFT);
                $ddMun = substr($mun, 0, 2);

                if ($dd !== null && $dd !== $ddMun) {
                    throw new FilaInvalidaException("El codigo de municipio {$mun} no corresponde al departamento {$dd}.", 'municipios');
                }

                $dd = $ddMun;
                $mmm = substr($mun, 2, 3);
            } else {
                $mmm = str_pad($mun, 3, '0', STR_PAD_LEFT);
            }
        }

        // --- Codigo del puesto ---
        $zz = null;
        $pp = null;
        $completo = strtoupper(str_replace(' ', '', $celda('puesto_codigo')));

        if ($completo !== '') {
            if (ctype_digit($completo) && strlen($completo) < 9) {
                $completo = str_pad($completo, 9, '0', STR_PAD_LEFT);
            }

            if (strlen($completo) !== 9 || !ctype_alnum($completo)) {
                throw new FilaInvalidaException("Codigo de puesto invalido: '{$completo}' (deben ser 9 caracteres: DD MMM ZZ PP).");
            }

            $ddPuesto = substr($completo, 0, 2);
            $mmmPuesto = substr($completo, 2, 3);

            if ($dd !== null && $dd !== $ddPuesto) {
                throw new FilaInvalidaException("El codigo de puesto {$completo} no coincide con el departamento de la fila ({$dd}).");
            }

            if ($mmm !== null && $mmm !== $mmmPuesto) {
                throw new FilaInvalidaException("El codigo de puesto {$completo} no coincide con el municipio de la fila ({$mmm}).");
            }

            $dd = $ddPuesto;
            $mmm = $mmmPuesto;
            $zz = substr($completo, 5, 2);
            $pp = substr($completo, 7, 2);
        } else {
            $zz = $this->codigoZona($celda('zona_codigo'));
            $pp = $this->codigoPuesto($celda('pp'));
        }

        if ($dd === null || $mmm === null || $zz === null || $pp === null) {
            throw new FilaInvalidaException('No se pudo determinar el codigo del puesto (faltan departamento, municipio, zona o puesto).');
        }

        // Consulados: dd 88 de la Registraduria (en DANE 88 es San Andres).
        if ($this->esExterior($perfil) || ($this->sistema($perfil) === 'registraduria' && $dd === '88')) {
            throw new FilaOmitidaException("Puesto del exterior (consulados, dd 88) omitido: {$dd}{$mmm}{$zz}{$pp}.", 'consulado_omitido');
        }

        // --- Datos del puesto ---
        $nombre = $celda('puesto_nombre');

        if ($nombre === '') {
            throw new FilaInvalidaException('El puesto no tiene nombre.');
        }

        $hombres = $this->entero($celda('hombres'));
        $mujeres = $this->entero($celda('mujeres'));
        $potencial = $this->entero($celda('potencial'));

        if ($potencial === null && ($hombres !== null || $mujeres !== null)) {
            $potencial = ($hombres ?? 0) + ($mujeres ?? 0);
        }

        $categoria = strtolower(self::sinTildes($celda('categoria')));
        $zona = str_contains($categoria, 'rural') ? 'rural' : (str_contains($categoria, 'urban') ? 'urbana' : ($zz === '99' ? 'rural' : 'urbana'));

        [$latitud, $longitud, $avisoCoordenadas] = $this->coordenadas($celda('latitud'), $celda('longitud'));

        $mesas = $this->entero($celda('mesas'));

        if ($mesas !== null && ($mesas < 0 || $mesas > 5000)) {
            throw new FilaInvalidaException("Numero de mesas fuera de rango: {$mesas}.", 'mesas');
        }

        $mesa = null;

        if ($celda('mesa') !== '') {
            if (preg_match('/(\d+)/', $celda('mesa'), $coincidencia) !== 1 || (int) $coincidencia[1] < 1) {
                throw new FilaInvalidaException("Numero de mesa invalido: '{$celda('mesa')}'.", 'mesas');
            }

            $mesa = self::numeroMesa((int) $coincidencia[1]);
        }

        return [
            'dd' => $dd,
            'mmm' => $mmm,
            'zz' => $zz,
            'pp' => $pp,
            'dpto_nombre' => $dptoNombre,
            'mun_nombre' => $munNombre,
            'puesto_nombre' => mb_substr($nombre, 0, 200),
            'direccion' => $celda('direccion') === '' ? null : mb_substr($celda('direccion'), 0, 255),
            'barrio' => $celda('barrio') === '' ? null : mb_substr($celda('barrio'), 0, 100),
            'latitud' => $latitud,
            'longitud' => $longitud,
            'coordenadas_aviso' => $this->avisoCoordenadas($avisoCoordenadas, $nombre),
            'potencial' => $potencial,
            'zona' => $zona,
            'mesas' => $mesas,
            'mesa' => $mesa,
        ];
    }

    /**
     * Nombres con los que se intenta resolver un municipio escrito a mano o
     * por la Registraduria: el original, sin el parentesis ('TIQUISIO (PTO.
     * RICO)'), cada parte separada por guion ('YONDO-CASABE') y, de cada uno,
     * con y sin articulo inicial ('CARMEN DE VIBORAL' -> 'EL CARMEN DE
     * VIBORAL'). Todos normalizados y sin repetir. Son variantes de escritura:
     * lo que no se resuelve asi va al alias de config/divipol.php o es un error.
     *
     * @return list<string>
     */
    public static function variantesNombre(string $nombre): array
    {
        $sinParentesis = trim((string) preg_replace('/\(.*$/u', '', $nombre));
        $origenes = [$nombre, $sinParentesis];

        foreach (preg_split('/\s*-\s*/u', $sinParentesis) ?: [] as $parte) {
            $origenes[] = $parte;
        }

        $variantes = [];

        foreach ($origenes as $origen) {
            $normal = self::normalizarNombre($origen);

            if ($normal === '') {
                continue;
            }

            $variantes[$normal] = true;

            foreach (['EL ', 'LA ', 'LOS ', 'LAS '] as $articulo) {
                $variantes[$articulo . $normal] = true;

                if (str_starts_with($normal, $articulo)) {
                    $variantes[substr($normal, strlen($articulo))] = true;
                }
            }
        }

        return array_map('strval', array_keys($variantes));
    }

    /**
     * Fila de un archivo de puestos sin codigos (divipole_2023).
     *
     * @param array<string, int> $mapa
     * @param list<string> $fila
     * @return array<string, mixed>
     */
    private function extraerSinCodigo(array $mapa, array $fila): array
    {
        $celda = static fn (string $campo): string => isset($mapa[$campo]) ? self::texto($fila[$mapa[$campo]] ?? '') : '';

        if ($celda('dpto_nombre') === '' || $celda('mun_nombre') === '') {
            throw new FilaInvalidaException('La fila no trae departamento o municipio.', 'municipios');
        }

        if ($celda('puesto_nombre') === '') {
            throw new FilaInvalidaException('El puesto no tiene nombre.');
        }

        // COMUNA: '01COMUNA 1 POPULAR' = prefijo de 2 digitos + nombre; puede venir vacia.
        $prefijo = null;
        $comuna = $celda('barrio');

        if (preg_match('/^(\d{2})\s*(.*)$/u', $comuna, $m) === 1) {
            $prefijo = $m[1];
            $comuna = self::texto($m[2]);
        }

        $clave = strtoupper(self::sinTildes($comuna));
        $tipoZona = null;
        $zona = null;

        if ($prefijo !== null) {
            $tipoZona = str_starts_with($clave, 'COR') || str_starts_with($clave, 'CTO') ? 'corregimiento' : 'comuna';
            $zona = $tipoZona === 'corregimiento' ? 'rural' : (str_starts_with($clave, 'COM') || str_starts_with($clave, 'LOC') ? 'urbana' : null);
        }

        [$latitud, $longitud, $avisoCoordenadas] = $this->coordenadas($celda('latitud'), $celda('longitud'));

        // ALCALDE, GOBERNACION, CONCEJO, ASAMBLEA y JAL: marcas 0/1 de las corporaciones
        // que se votan en el puesto. NO son numero de mesas. null si el archivo no las trae.
        $corporaciones = null;

        foreach (self::CORPORACIONES as $campo => $etiqueta) {
            if (isset($mapa[$campo])) {
                $corporaciones ??= [];

                if ($celda($campo) === '1') {
                    $corporaciones[] = $etiqueta;
                }
            }
        }

        return [
            'dd' => null, 'mmm' => null, 'zz' => null, 'pp' => null,
            'dpto_nombre' => $celda('dpto_nombre'),
            'mun_nombre' => $celda('mun_nombre'),
            'mun_codigo' => null,
            'puesto_codigo' => null,
            'puesto_nombre' => mb_substr($celda('puesto_nombre'), 0, 200),
            'direccion' => $celda('direccion') === '' ? null : mb_substr($celda('direccion'), 0, 255),
            'barrio' => $comuna === '' ? null : mb_substr($comuna, 0, 100),
            'zona_prefijo' => $prefijo,
            'zona_tipo' => $tipoZona,
            'zona' => $zona,
            'latitud' => $latitud,
            'longitud' => $longitud,
            'coordenadas_aviso' => $this->avisoCoordenadas($avisoCoordenadas, $celda('puesto_nombre')),
            'corporaciones' => $corporaciones,
            'potencial' => null,
            'mesas' => null,
            'mesa' => null,
        ];
    }

    /**
     * Fila del CSV minimo de mesas por puesto.
     *
     * @param array<string, int> $mapa
     * @param list<string> $fila
     * @return array<string, mixed>
     */
    private function extraerMesasPorPuesto(array $mapa, array $fila): array
    {
        $celda = static fn (string $campo): string => isset($mapa[$campo]) ? self::texto($fila[$mapa[$campo]] ?? '') : '';

        $codigo = strtoupper(str_replace(' ', '', $celda('puesto_codigo')));

        if ($codigo !== '') {
            if (ctype_digit($codigo) && strlen($codigo) < 9) {
                $codigo = str_pad($codigo, 9, '0', STR_PAD_LEFT);
            }

            if (strlen($codigo) !== 9 || !ctype_alnum($codigo)) {
                throw new FilaInvalidaException("Codigo de puesto invalido: '{$codigo}' (deben ser 9 caracteres).");
            }
        }

        $municipio = $celda('mun_codigo');

        if ($municipio !== '' && (!ctype_digit($municipio) || strlen($municipio) > 5)) {
            throw new FilaInvalidaException("Codigo de municipio invalido: '{$municipio}'.", 'municipios');
        }

        if ($codigo === '' && (($municipio === '' && $celda('mun_nombre') === '') || $celda('puesto_nombre') === '')) {
            throw new FilaInvalidaException('La fila necesita codigo_puesto, o municipio y nombre_puesto.');
        }

        $mesas = $this->entero($celda('mesas'));

        if ($mesas === null || $mesas < 1 || $mesas > 5000) {
            throw new FilaInvalidaException("numero_mesas debe ser un entero entre 1 y 5000 (llego '{$celda('mesas')}').", 'mesas');
        }

        return [
            'dd' => null, 'mmm' => null, 'zz' => null, 'pp' => null,
            'dpto_nombre' => $celda('dpto_nombre') === '' ? null : $celda('dpto_nombre'),
            'mun_nombre' => $celda('mun_nombre') === '' ? null : $celda('mun_nombre'),
            'mun_codigo' => $municipio === '' ? null : str_pad($municipio, 5, '0', STR_PAD_LEFT),
            'puesto_codigo' => $codigo === '' ? null : $codigo,
            'puesto_nombre' => $celda('puesto_nombre') === '' ? null : mb_substr($celda('puesto_nombre'), 0, 200),
            'direccion' => null, 'barrio' => null, 'zona_prefijo' => null, 'zona_tipo' => null, 'zona' => null,
            'latitud' => null, 'longitud' => null, 'coordenadas_aviso' => null, 'corporaciones' => null,
            'potencial' => $this->entero($celda('potencial')),
            'mesas' => $mesas,
            'mesa' => null,
        ];
    }

    /** Numero de mesa como lo guardan las mesas de la base: '001', '012', '120'. */
    public static function numeroMesa(int $numero): string
    {
        return str_pad((string) $numero, 3, '0', STR_PAD_LEFT);
    }

    /**
     * Separa codigo y nombre de dos celdas que pueden ser '31-VALLE DEL
     * CAUCA', solo el codigo, o solo el nombre.
     *
     * @return array{0: string|null, 1: string|null}
     */
    private function codigoYNombre(string $celdaCodigo, string $celdaNombre): array
    {
        $codigo = null;
        $nombre = null;

        foreach ([$celdaCodigo, $celdaNombre] as $valor) {
            if ($valor === '') {
                continue;
            }

            if (preg_match('/^(\d{1,5})\s*[-\x{2013}\x{2014}]\s*(.+)$/u', $valor, $m) === 1) {
                $codigo ??= $m[1];
                $nombre ??= self::texto($m[2]);
            } elseif (ctype_digit($valor)) {
                $codigo ??= $valor;
            } else {
                $nombre ??= $valor;
            }
        }

        return [$codigo, $nombre];
    }

    /** '01', '1' y 'ZONA 01' dan '01'. */
    private function codigoZona(string $valor): ?string
    {
        if ($valor === '') {
            return null;
        }

        if (preg_match('/(\d+)/', $valor, $m) === 1) {
            $digitos = ltrim($m[1], '0');
            $digitos = $digitos === '' ? '0' : $digitos;

            return strlen($digitos) <= 2 ? str_pad($digitos, 2, '0', STR_PAD_LEFT) : null;
        }

        $valor = strtoupper($valor);

        return preg_match('/^[A-Z0-9]{1,2}$/', $valor) === 1 ? str_pad($valor, 2, '0', STR_PAD_LEFT) : null;
    }

    /** '1' da '01'; 'A1' se conserva: el puesto puede ser alfanumerico. */
    private function codigoPuesto(string $valor): ?string
    {
        $valor = strtoupper((string) preg_replace('/^PUESTO\s*/i', '', $valor));

        if ($valor === '') {
            return null;
        }

        if (ctype_digit($valor)) {
            $valor = ltrim($valor, '0');
            $valor = $valor === '' ? '0' : $valor;
        }

        return preg_match('/^[A-Z0-9]{1,2}$/', $valor) === 1 ? str_pad($valor, 2, '0', STR_PAD_LEFT) : null;
    }

    /** Entero de una celda con o sin separador de miles; null si esta vacia o no es un numero. */
    private function entero(string $valor): ?int
    {
        if ($valor === '' || preg_match('/^[\d.,\s]+$/', $valor) !== 1) {
            return null;
        }

        // '1.234' y '1,234' son miles; un decimal ('12.0') se trunca.
        if (preg_match('/^\d+[.,]0+$/', $valor) === 1) {
            return (int) $valor;
        }

        return (int) preg_replace('/\D/', '', $valor);
    }

    /** Marcas 0/1 de corporaciones del dataset divipole_2023: campo logico => etiqueta que se guarda. */
    private const CORPORACIONES = [
        'corp_alcalde' => 'ALCALDE',
        'corp_gobernacion' => 'GOBERNACION',
        'corp_concejo' => 'CONCEJO',
        'corp_asamblea' => 'ASAMBLEA',
        'corp_jal' => 'JAL',
    ];

    /** Rango valido de las coordenadas de un puesto en Colombia (San Andres: lon -82 a -81). */
    private const LAT_MIN = -4.3;

    private const LAT_MAX = 13.6;

    private const LNG_MIN = -82.0;

    private const LNG_MAX = -66.0;

    private function avisoCoordenadas(?string $valores, string $puesto): ?string
    {
        return $valores === null ? null : "Coordenadas fuera de Colombia ({$valores}) en el puesto '" . mb_substr($puesto, 0, 80) . "': se guarda sin coordenadas.";
    }

    /**
     * Latitud y longitud de una fila. Vacias o no numericas dan null sin aviso.
     * Numericas pero fuera de Colombia (datos corruptos como 6196530000000000, o
     * 0,0) dan null en las dos y un aviso con los valores recibidos: la fila no
     * se rechaza y no se intenta adivinar el valor correcto.
     *
     * @return array{0: float|null, 1: float|null, 2: string|null} latitud, longitud, aviso
     */
    private function coordenadas(string $latitud, string $longitud): array
    {
        $lat = str_replace(',', '.', $latitud);
        $lng = str_replace(',', '.', $longitud);

        if (!is_numeric($lat) || !is_numeric($lng)) {
            return [null, null, null];
        }

        $latNum = round((float) $lat, 7);
        $lngNum = round((float) $lng, 7);

        if ($latNum < self::LAT_MIN || $latNum > self::LAT_MAX || $lngNum < self::LNG_MIN || $lngNum > self::LNG_MAX) {
            return [null, null, 'lat ' . mb_substr($latitud, 0, 30) . ', lng ' . mb_substr($longitud, 0, 30)];
        }

        return [$latNum, $lngNum, null];
    }
}
