<?php

declare(strict_types=1);

namespace App\Services\Brigadas;

use App\Core\Database;
use App\Core\Dates;
use App\Core\ValidationException;
use App\Core\Validator;
use App\Models\Voluntario;
use App\Services\Auditoria;

/**
 * Importacion de voluntarios desde un CSV, con simulacion previa (no escribe nada) y aplicacion.
 *
 * Columnas (la primera fila es el encabezado; el orden es libre y se ignoran las que no se conocen):
 *   nombre*, consentimiento* (si/no), documento, telefono, correo, barrio, municipio (nombre o codigo DANE),
 *   habilidades (separadas por | , o ;), disponibilidad, consentimiento_fecha (Y-m-d), consentimiento_medio.
 * Una fila SIN "consentimiento = si" no se importa (el consentimiento es obligatorio para guardar a una persona).
 * Los voluntarios que ya existen por documento no se tocan ni se duplican. Maximo 5.000 filas por archivo.
 */
final class VoluntarioImportService
{
    public const MAX_FILAS = 5000;

    public const MAX_ERRORES_VISIBLES = 30;

    /** Encabezado de la plantilla descargable. */
    public const PLANTILLA = ['nombre', 'documento', 'telefono', 'correo', 'barrio', 'municipio', 'habilidades', 'disponibilidad', 'consentimiento', 'consentimiento_fecha', 'consentimiento_medio'];

    /** @var array<string, list<string>> sinonimos de encabezado */
    private const SINONIMOS = [
        'nombre' => ['nombre', 'nombres', 'nombre_completo'],
        'documento' => ['documento', 'cedula', 'cc', 'identificacion'],
        'telefono' => ['telefono', 'celular', 'movil', 'whatsapp'],
        'correo' => ['correo', 'email', 'correo_electronico'],
        'barrio' => ['barrio', 'vereda', 'barrio_vereda', 'barrio_o_vereda'],
        'municipio' => ['municipio', 'ciudad'],
        'habilidades' => ['habilidades', 'roles', 'rol'],
        'disponibilidad' => ['disponibilidad', 'horario'],
        'consentimiento' => ['consentimiento', 'autoriza', 'autorizacion', 'consentimiento_datos'],
        'consentimiento_fecha' => ['consentimiento_fecha', 'fecha_consentimiento', 'fecha_autorizacion'],
        'consentimiento_medio' => ['consentimiento_medio', 'medio_consentimiento', 'medio'],
    ];

    public static function plantillaCsv(): string
    {
        return "\xEF\xBB\xBF" . implode(',', self::PLANTILLA) . "\n"
            . 'Ana Pérez,1234567890,3001234567,ana@example.com,Villa Nueva,Arauca,brigadista|digital,Fines de semana,si,,verbal_registrado' . "\n";
    }

    /**
     * @return array{modo: string, leidas: int, validas: int, nuevas: int, existentes: int, repetidas: int, invalidas: int, creadas: int,
     *               errores: list<array{linea: int, mensaje: string}>, sin_consentimiento: int}
     */
    public function procesar(int $campanaId, string $contenido, bool $aplicar, ?int $actorId = null): array
    {
        $contenido = (string) preg_replace('/^\xEF\xBB\xBF/', '', $contenido);

        if (trim($contenido) === '') {
            throw new ValidationException(['archivo' => ['El archivo está vacío.']]);
        }

        $primera = (string) strtok($contenido, "\n");
        $delim = $this->delimitador($primera);

        $flujo = fopen('php://temp', 'r+');
        fwrite($flujo, $contenido);
        rewind($flujo);

        $cabecera = fgetcsv($flujo, 0, $delim, '"', '');

        if (!is_array($cabecera)) {
            throw new ValidationException(['archivo' => ['No se pudo leer el encabezado del archivo.']]);
        }

        $mapa = $this->mapearColumnas($cabecera);

        foreach (['nombre', 'consentimiento'] as $obligatoria) {
            if (!isset($mapa[$obligatoria])) {
                throw new ValidationException(['archivo' => ["Falta la columna \"{$obligatoria}\" en el encabezado. Descarga la plantilla para ver las columnas."]]);
            }
        }

        $municipios = $this->catalogoMunicipios();
        $r = ['modo' => $aplicar ? 'aplicado' : 'simulacion', 'leidas' => 0, 'validas' => 0, 'nuevas' => 0, 'existentes' => 0,
            'repetidas' => 0, 'invalidas' => 0, 'creadas' => 0, 'errores' => [], 'sin_consentimiento' => 0];

        /** @var list<array<string, mixed>> $filas */
        $filas = [];
        $vistos = [];
        $linea = 1;

        while (($campos = fgetcsv($flujo, 0, $delim, '"', '')) !== false) {
            ++$linea;

            if ($campos === [null] || implode('', array_map(static fn (?string $c): string => trim((string) $c), $campos)) === '') {
                continue;
            }

            if (++$r['leidas'] > self::MAX_FILAS) {
                throw new ValidationException(['archivo' => ['El archivo tiene más de ' . self::MAX_FILAS . ' filas: divídelo en partes.']]);
            }

            $fila = [];

            foreach ($mapa as $columna => $indice) {
                $fila[$columna] = isset($campos[$indice]) ? BrigadasSupport::limpiar((string) $campos[$indice]) : null;
            }

            $resultado = $this->validarFila($fila, $municipios);

            if (is_string($resultado)) {
                ++$r['invalidas'];

                if ($resultado === 'sin_consentimiento') {
                    ++$r['sin_consentimiento'];
                    $resultado = 'No tiene consentimiento (columna "consentimiento" distinta de "si"): no se importa.';
                }

                if (count($r['errores']) < self::MAX_ERRORES_VISIBLES) {
                    $r['errores'][] = ['linea' => $linea, 'mensaje' => $resultado];
                }

                continue;
            }

            $clave = $resultado['documento'] !== null ? 'd:' . $resultado['documento'] : 'n:' . mb_strtolower((string) $resultado['nombre']) . '|' . (string) $resultado['telefono'];

            if (isset($vistos[$clave])) {
                ++$r['repetidas'];

                continue;
            }

            $vistos[$clave] = true;
            $filas[] = $resultado;
        }

        fclose($flujo);

        $r['validas'] = count($filas);

        // Los que ya existen (por documento) no se tocan.
        $existentes = $this->documentosExistentes($campanaId, array_values(array_filter(array_column($filas, 'documento'))));
        $nuevas = [];

        foreach ($filas as $f) {
            if ($f['documento'] !== null && isset($existentes[$f['documento']])) {
                ++$r['existentes'];

                continue;
            }

            $nuevas[] = $f;
        }

        $r['nuevas'] = count($nuevas);

        if ($aplicar && $nuevas !== []) {
            $r['creadas'] = (int) Database::connection()->transaction(function () use ($campanaId, $nuevas): int {
                $n = 0;

                foreach ($nuevas as $f) {
                    Voluntario::create($f + ['campana_id' => $campanaId, 'estado' => 'activo']);
                    ++$n;
                }

                return $n;
            });
        }

        Auditoria::registrar('voluntarios.importar', 'voluntario', null, [
            'campana_id' => $campanaId,
            'modo' => $r['modo'],
            'leidas' => $r['leidas'],
            'creadas' => $r['creadas'],
            'invalidas' => $r['invalidas'],
        ]);

        return $r;
    }

    // -----------------------------------------------------------------

    private function delimitador(string $linea): string
    {
        $cuentas = [';' => substr_count($linea, ';'), ',' => substr_count($linea, ','), "\t" => substr_count($linea, "\t")];
        arsort($cuentas);
        $mejor = array_key_first($cuentas);

        return $cuentas[$mejor] > 0 ? (string) $mejor : ',';
    }

    /**
     * @param array<int, string|null> $cabecera
     * @return array<string, int> columna canonica => indice
     */
    private function mapearColumnas(array $cabecera): array
    {
        $mapa = [];

        foreach ($cabecera as $i => $titulo) {
            $t = mb_strtolower(trim((string) $titulo));
            $t = strtr($t, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n']);
            $t = trim((string) preg_replace('/[^a-z0-9]+/', '_', $t), '_');

            foreach (self::SINONIMOS as $canonica => $lista) {
                if (in_array($t, $lista, true) && !isset($mapa[$canonica])) {
                    $mapa[$canonica] = (int) $i;
                }
            }
        }

        return $mapa;
    }

    /**
     * @param array<string, mixed> $fila
     * @param array{por_codigo: array<string, int>, por_nombre: array<string, int>} $municipios
     * @return array<string, mixed>|string datos listos para guardar, o el motivo del rechazo
     */
    private function validarFila(array $fila, array $municipios): array|string
    {
        if (!BrigadasSupport::esAfirmativo($fila['consentimiento'] ?? null)) {
            return 'sin_consentimiento';
        }

        $datos = [
            'nombre' => $fila['nombre'] ?? null,
            'documento' => isset($fila['documento']) ? (string) preg_replace('/[\s\.]+/', '', (string) $fila['documento']) : null,
            'telefono' => $fila['telefono'] ?? null,
            'correo' => $fila['correo'] ?? null,
            'barrio' => $fila['barrio'] ?? null,
            'disponibilidad' => $fila['disponibilidad'] ?? null,
        ];

        if ($datos['documento'] === '') {
            $datos['documento'] = null;
        }

        try {
            Validator::make($datos, [
                'nombre' => 'required|string|max:150',
                'documento' => 'nullable|string|max:20',
                'telefono' => 'nullable|string|max:20',
                'correo' => 'nullable|email|max:150',
                'barrio' => 'nullable|string|max:100',
                'disponibilidad' => 'nullable|string|max:255',
            ])->validate();

            $datos['habilidades'] = BrigadasSupport::habilidadesComoSet($fila['habilidades'] ?? null);
        } catch (ValidationException $e) {
            $mensajes = [];

            foreach ($e->errors() as $lista) {
                foreach ($lista as $m) {
                    $mensajes[] = $m;
                }
            }

            return implode(' ', $mensajes);
        }

        $datos['municipio_id'] = null;
        $mun = $fila['municipio'] ?? null;

        if (is_string($mun) && $mun !== '') {
            $clave = $this->claveTexto($mun);
            $id = $municipios['por_codigo'][preg_replace('/\D/', '', $mun) ?: '-'] ?? $municipios['por_nombre'][$clave] ?? null;

            if ($id === null) {
                return "Municipio no reconocido: \"{$mun}\".";
            }

            $datos['municipio_id'] = $id;
        }

        $medio = $fila['consentimiento_medio'] ?? null;

        if ($medio === null) {
            $medio = 'importacion';
        } elseif (!in_array($medio, BrigadasSupport::medios(), true)) {
            return 'Medio de consentimiento no válido: "' . $medio . '". Usa: ' . implode(', ', BrigadasSupport::medios()) . '.';
        }

        $fecha = $fila['consentimiento_fecha'] ?? null;
        $hoy = Dates::today();

        if ($fecha !== null) {
            if (!BrigadasSupport::fechaValida((string) $fecha)) {
                return 'La fecha del consentimiento debe ser AAAA-MM-DD.';
            }

            if ((string) $fecha > $hoy) {
                return 'La fecha del consentimiento no puede ser futura.';
            }
        }

        $datos['consentimiento_medio'] = (string) $medio;
        $datos['consentimiento_fecha'] = $fecha === null || $fecha === $hoy ? Dates::nowString() : $fecha . ' 00:00:00';

        return $datos;
    }

    private function claveTexto(string $t): string
    {
        $t = mb_strtolower(trim($t));
        $t = strtr($t, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n']);

        return trim((string) preg_replace('/\s+/', ' ', $t));
    }

    /** @return array{por_codigo: array<string, int>, por_nombre: array<string, int>} */
    private function catalogoMunicipios(): array
    {
        $porCodigo = [];
        $porNombre = [];

        foreach (Database::connection()->select('SELECT `id`, `codigo`, `nombre` FROM `municipios`') as $m) {
            $porCodigo[(string) $m['codigo']] = (int) $m['id'];
            $porNombre[$this->claveTexto((string) $m['nombre'])] ??= (int) $m['id'];
        }

        return ['por_codigo' => $porCodigo, 'por_nombre' => $porNombre];
    }

    /**
     * @param list<string> $documentos
     * @return array<string, true>
     */
    private function documentosExistentes(int $campanaId, array $documentos): array
    {
        $r = [];

        foreach (array_chunk($documentos, 500) as $bloque) {
            $in = implode(',', array_fill(0, count($bloque), '?'));

            foreach (Database::connection()->select(
                "SELECT `documento` FROM `voluntarios` WHERE `campana_id` = ? AND `documento` IN ({$in})",
                array_merge([$campanaId], $bloque)
            ) as $f) {
                $r[(string) $f['documento']] = true;
            }
        }

        return $r;
    }
}
