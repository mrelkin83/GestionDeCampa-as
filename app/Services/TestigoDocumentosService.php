<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Config;
use App\Core\Database;
use App\Core\ValidationException;
use App\Models\Campana;
use App\Models\TestigoPerfil;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use RuntimeException;

/**
 * Documentos del modulo de testigos (Fase C3 y C5):
 *
 *   - Credencial en PDF, una por pagina, por testigo o masiva por puesto,
 *     municipio o departamento (PdfService + views/pdf/credenciales.php).
 *   - Listado en Excel para la postulacion ante la Registraduria. NO hay
 *     plantilla oficial todavia: las columnas salen de
 *     config/testigos.php (`registraduria_columnas`) y se ajustan alli.
 *   - Cobertura en Excel.
 */
final class TestigoDocumentosService
{
    public function __construct(private readonly TestigoService $testigos = new TestigoService())
    {
    }

    // =================================================================
    // Credenciales (PDF)
    // =================================================================

    /**
     * Credenciales: una por testigo y puesto, con las mesas que cubre. Un
     * testigo sin asignaciones (solo con $testigoId) sale con el puesto vacio.
     *
     * @param array<string, mixed> $filtros testigo_id (perfil), puesto_id, municipio_id, departamento_id, tipo
     * @return list<array<string, mixed>>
     * @throws ValidationException 422 si superan el maximo por PDF o no hay ninguna
     */
    public function credenciales(int $campanaId, array $filtros): array
    {
        $db = Database::connection();
        $donde = ['a.`campana_id` = ?', 'a.`is_active` = 1'];
        $bind = [$campanaId];

        if (!empty($filtros['testigo_id'])) {
            $donde[] = 'tp.`id` = ?';
            $bind[] = (int) $filtros['testigo_id'];
        }

        if (!empty($filtros['puesto_id'])) {
            $donde[] = 'a.`puesto_votacion_id` = ?';
            $bind[] = (int) $filtros['puesto_id'];
        }

        if (!empty($filtros['municipio_id'])) {
            $donde[] = 'p.`municipio_id` = ?';
            $bind[] = (int) $filtros['municipio_id'];
        }

        if (!empty($filtros['departamento_id'])) {
            $donde[] = 'mu.`departamento_id` = ?';
            $bind[] = (int) $filtros['departamento_id'];
        }

        if (!empty($filtros['tipo']) && in_array($filtros['tipo'], ['principal', 'suplente', 'remanente'], true)) {
            $donde[] = 'a.`tipo` = ?';
            $bind[] = $filtros['tipo'];
        }

        if (empty($filtros['testigo_id']) && empty($filtros['puesto_id']) && empty($filtros['municipio_id']) && empty($filtros['departamento_id'])) {
            throw new ValidationException(['filtro' => ['Indica un testigo, un puesto, un municipio o un departamento.']]);
        }

        $maximo = (int) Config::get('testigos.credenciales_max', 500);

        $filas = $db->select(
            'SELECT tp.`id` AS testigo_id, tp.`cedula`, u.`first_name`, u.`last_name`, tp.`user_id`,'
            . ' p.`id` AS puesto_id, p.`codigo` AS puesto_codigo, p.`nombre` AS puesto, p.`direccion`,'
            . ' mu.`nombre` AS municipio, d.`nombre` AS departamento,'
            . ' MAX(a.`mesa_id` IS NULL) AS completo,'
            . " GROUP_CONCAT(DISTINCT m.`numero` ORDER BY m.`numero` SEPARATOR ', ') AS mesas,"
            . " GROUP_CONCAT(DISTINCT a.`tipo` ORDER BY a.`tipo` SEPARATOR ', ') AS tipos"
            . ' FROM `testigo_asignaciones` a'
            . ' INNER JOIN `campana_user` cu ON cu.`campana_id` = a.`campana_id` AND cu.`user_id` = a.`user_id` AND cu.`is_active` = 1'
            . ' INNER JOIN `testigo_perfiles` tp ON tp.`campana_id` = a.`campana_id` AND tp.`user_id` = a.`user_id`'
            . ' INNER JOIN `users` u ON u.`id` = a.`user_id`'
            . ' INNER JOIN `puestos_votacion` p ON p.`id` = a.`puesto_votacion_id`'
            . ' INNER JOIN `municipios` mu ON mu.`id` = p.`municipio_id`'
            . ' INNER JOIN `departamentos` d ON d.`id` = mu.`departamento_id`'
            . ' LEFT JOIN `mesas` m ON m.`id` = a.`mesa_id`'
            . ' WHERE ' . implode(' AND ', $donde)
            . ' GROUP BY tp.`id`, tp.`cedula`, u.`first_name`, u.`last_name`, tp.`user_id`, p.`id`, p.`codigo`,'
            . ' p.`nombre`, p.`direccion`, mu.`nombre`, d.`nombre`'
            . ' ORDER BY d.`nombre`, mu.`nombre`, p.`nombre`, u.`first_name`, u.`last_name`'
            . ' LIMIT ' . ($maximo + 1),
            $bind
        );

        if (count($filas) > $maximo) {
            throw new ValidationException(['filtro' => [
                "Hay mas de {$maximo} credenciales: filtre por un puesto o un municipio mas pequeno.",
            ]]);
        }

        $credenciales = array_map(static fn (array $f): array => [
            'testigo_id' => (int) $f['testigo_id'],
            'user_id' => (int) $f['user_id'],
            'nombre' => trim($f['first_name'] . ' ' . $f['last_name']),
            'cedula' => $f['cedula'],
            'puesto' => $f['puesto'],
            'puesto_codigo' => $f['puesto_codigo'],
            'direccion' => $f['direccion'],
            'municipio' => $f['municipio'],
            'departamento' => $f['departamento'],
            'mesa' => (int) $f['completo'] === 1 ? 'Todas las mesas del puesto' : (string) ($f['mesas'] ?? ''),
            'tipo' => $f['tipos'],
            'clave' => null,
        ], $filas);

        // Un testigo sin asignaciones tambien puede pedir su credencial (sin puesto).
        if ($credenciales === [] && !empty($filtros['testigo_id'])) {
            $perfil = TestigoPerfil::find((int) $filtros['testigo_id']);

            if ($perfil !== null && (int) $perfil->getAttribute('campana_id') === $campanaId) {
                $ficha = $this->testigos->ficha($perfil, false);
                $credenciales[] = [
                    'testigo_id' => (int) $perfil->getKey(),
                    'user_id' => (int) $perfil->getAttribute('user_id'),
                    'nombre' => $ficha['nombre_completo'],
                    'cedula' => $perfil->getAttribute('cedula'),
                    'puesto' => null,
                    'puesto_codigo' => null,
                    'direccion' => null,
                    'municipio' => null,
                    'departamento' => null,
                    'mesa' => '',
                    'tipo' => null,
                    'clave' => null,
                ];
            }
        }

        if ($credenciales === []) {
            throw new ValidationException(['filtro' => ['No hay testigos con asignacion activa para esos filtros.']]);
        }

        return $credenciales;
    }

    /**
     * PDF de credenciales (A5 horizontal, una por pagina).
     *
     * Con $emitirCodigos cada testigo recibe un codigo de acceso NUEVO que se
     * imprime en su credencial (el anterior deja de servir y se cierran sus
     * sesiones): es la forma de repartir claves despues de una importacion masiva.
     *
     * @param list<array<string, mixed>> $credenciales
     */
    public function pdfCredenciales(int $campanaId, array $credenciales, bool $emitirCodigos = false): string
    {
        $campana = Campana::find($campanaId);

        if ($emitirCodigos) {
            $perfiles = [];

            foreach ($credenciales as $i => $c) {
                // Un testigo con varios puestos recibe un solo codigo, repetido en sus credenciales.
                if (!isset($perfiles[$c['testigo_id']])) {
                    $perfil = TestigoPerfil::find((int) $c['testigo_id']);
                    $perfiles[$c['testigo_id']] = $perfil === null ? null : $this->testigos->restablecerClave($perfil);
                }

                $credenciales[$i]['clave'] = $perfiles[$c['testigo_id']];
            }
        }

        return PdfService::desdeVista('pdf/credenciales', [
            'credenciales' => $credenciales,
            'campana' => $campana === null ? '' : (string) $campana->getAttribute('nombre'),
        ], 'a5', 'landscape');
    }

    // =================================================================
    // Excel
    // =================================================================

    /**
     * Listado de testigos con su asignacion, para postularlos ante la Registraduria.
     * Una fila por asignacion activa (mesa concreta, o puesto completo con la
     * mesa en blanco). Columnas y titulos: config/testigos.php.
     *
     * @param array<string, mixed> $filtros departamento_id, municipio_id, puesto_id, tipo, estado (del perfil)
     */
    public function listadoRegistraduria(int $campanaId, array $filtros = []): string
    {
        $donde = ['a.`campana_id` = ?', 'a.`is_active` = 1'];
        $bind = [$campanaId];

        foreach (['departamento_id' => 'mu.`departamento_id`', 'municipio_id' => 'p.`municipio_id`', 'puesto_id' => 'p.`id`'] as $filtro => $columna) {
            if (!empty($filtros[$filtro])) {
                $donde[] = $columna . ' = ?';
                $bind[] = (int) $filtros[$filtro];
            }
        }

        if (!empty($filtros['tipo']) && in_array($filtros['tipo'], ['principal', 'suplente', 'remanente'], true)) {
            $donde[] = 'a.`tipo` = ?';
            $bind[] = $filtros['tipo'];
        }

        if (!empty($filtros['estado']) && in_array($filtros['estado'], TestigoPerfil::ESTADOS, true)) {
            $donde[] = 'tp.`estado` = ?';
            $bind[] = $filtros['estado'];
        }

        $campana = Campana::find($campanaId);
        $nombreCampana = $campana === null ? '' : (string) $campana->getAttribute('nombre');

        $filas = Database::connection()->select(
            'SELECT tp.`cedula`, u.`first_name`, u.`last_name`, tp.`telefono`, tp.`correo`, tp.`estado`,'
            . ' d.`nombre` AS departamento, mu.`nombre` AS municipio, p.`codigo` AS puesto_codigo, p.`nombre` AS puesto,'
            . ' p.`direccion`, m.`numero` AS mesa, a.`tipo`'
            . ' FROM `testigo_asignaciones` a'
            . ' INNER JOIN `campana_user` cu ON cu.`campana_id` = a.`campana_id` AND cu.`user_id` = a.`user_id` AND cu.`is_active` = 1'
            . ' INNER JOIN `testigo_perfiles` tp ON tp.`campana_id` = a.`campana_id` AND tp.`user_id` = a.`user_id`'
            . ' INNER JOIN `users` u ON u.`id` = a.`user_id`'
            . ' INNER JOIN `puestos_votacion` p ON p.`id` = a.`puesto_votacion_id`'
            . ' INNER JOIN `municipios` mu ON mu.`id` = p.`municipio_id`'
            . ' INNER JOIN `departamentos` d ON d.`id` = mu.`departamento_id`'
            . ' LEFT JOIN `mesas` m ON m.`id` = a.`mesa_id`'
            . ' WHERE ' . implode(' AND ', $donde)
            . ' ORDER BY d.`nombre`, mu.`nombre`, p.`nombre`, m.`numero`, u.`first_name`, u.`last_name`',
            $bind
        );

        $columnas = (array) Config::get('testigos.registraduria_columnas', []);
        $libro = new Spreadsheet();
        $hoja = $libro->getActiveSheet();
        $hoja->setTitle('Testigos');

        foreach ($columnas as $indice => $columna) {
            $hoja->setCellValue([$indice + 1, 1], (string) ($columna['titulo'] ?? $columna['campo']));
        }

        $hoja->getStyle([1, 1, max(1, count($columnas)), 1])->getFont()->setBold(true);
        $linea = 2;

        foreach ($filas as $f) {
            $valores = [
                'cedula' => $f['cedula'],
                'nombres' => $f['first_name'],
                'apellidos' => $f['last_name'],
                'telefono' => $f['telefono'],
                'correo' => $f['correo'],
                'departamento' => $f['departamento'],
                'municipio' => $f['municipio'],
                'puesto_codigo' => $f['puesto_codigo'],
                'puesto' => $f['puesto'],
                'direccion' => $f['direccion'],
                'mesa' => $f['mesa'] ?? '',
                'tipo' => $f['tipo'],
                'estado' => $f['estado'],
                'campana' => $nombreCampana,
            ];

            foreach ($columnas as $indice => $columna) {
                // Siempre texto: Excel se come los ceros a la izquierda de la mesa y del codigo del puesto.
                $hoja->setCellValueExplicit([$indice + 1, $linea], (string) ($valores[$columna['campo']] ?? ''), DataType::TYPE_STRING);
            }

            ++$linea;
        }

        foreach (array_keys($columnas) as $indice) {
            $hoja->getColumnDimensionByColumn($indice + 1)->setAutoSize(true);
        }

        return $this->aBinario($libro);
    }

    /**
     * Cobertura (la misma estructura que devuelve CoberturaService::cobertura) en Excel.
     *
     * @param array{nivel: string, totales: array<string, int|float>, filas: list<array<string, mixed>>} $cobertura
     */
    public function coberturaExcel(array $cobertura): string
    {
        $nivel = $cobertura['nivel'];
        $libro = new Spreadsheet();
        $hoja = $libro->getActiveSheet();
        $hoja->setTitle('Cobertura');

        $titulos = ['Nombre'];
        $campos = ['nombre'];

        if ($nivel === 'puesto') {
            array_unshift($titulos, 'Codigo');
            array_unshift($campos, 'codigo');
        }

        if ($nivel !== 'departamento') {
            array_push($titulos, 'Municipio');
            array_push($campos, 'municipio');
        }

        if ($nivel === 'puesto' || $nivel === 'municipio') {
            array_push($titulos, 'Departamento');
            array_push($campos, 'departamento');
        }

        // En el nivel municipio el nombre ya es el municipio.
        if ($nivel === 'municipio') {
            $titulos = ['Municipio', 'Departamento'];
            $campos = ['nombre', 'departamento'];
        }

        array_push(
            $titulos,
            'Puestos',
            'Mesas',
            'Con testigo principal',
            'Directas',
            'Por puesto completo',
            'Sin cobertura',
            '% cobertura'
        );
        array_push($campos, 'puestos', 'total_mesas', 'cubiertas', 'directas', 'por_puesto', 'sin_cobertura', 'porcentaje');

        foreach ($titulos as $i => $titulo) {
            $hoja->setCellValue([$i + 1, 1], $titulo);
        }

        $hoja->getStyle([1, 1, count($titulos), 1])->getFont()->setBold(true);
        $linea = 2;

        foreach ($cobertura['filas'] as $f) {
            foreach ($campos as $i => $campo) {
                $valor = $f[$campo] ?? '';

                if ($campo === 'codigo' || (is_string($valor) && \App\Support\ExportSeguro::empiezaComoFormula($valor))) {
                    $hoja->setCellValueExplicit([$i + 1, $linea], (string) $valor, DataType::TYPE_STRING);
                } else {
                    $hoja->setCellValue([$i + 1, $linea], $valor);
                }
            }

            ++$linea;
        }

        $t = $cobertura['totales'];
        $hoja->setCellValue([1, $linea], 'TOTAL');

        foreach ($campos as $i => $campo) {
            $mapa = ['puestos' => 'puestos', 'total_mesas' => 'total_mesas', 'cubiertas' => 'cubiertas', 'directas' => 'directas',
                'por_puesto' => 'por_puesto', 'sin_cobertura' => 'sin_cobertura', 'porcentaje' => 'porcentaje'];

            if (isset($mapa[$campo])) {
                $hoja->setCellValue([$i + 1, $linea], $t[$mapa[$campo]] ?? 0);
            }
        }

        $hoja->getStyle([1, $linea, count($titulos), $linea])->getFont()->setBold(true);

        foreach (array_keys($titulos) as $i) {
            $hoja->getColumnDimensionByColumn($i + 1)->setAutoSize(true);
        }

        return $this->aBinario($libro);
    }

    private function aBinario(Spreadsheet $libro): string
    {
        $temporal = tempnam(sys_get_temp_dir(), 'tst');

        if ($temporal === false) {
            throw new RuntimeException('No se pudo crear el archivo temporal del Excel.');
        }

        try {
            (new Xlsx($libro))->save($temporal);

            return (string) file_get_contents($temporal);
        } finally {
            @unlink($temporal);
            $libro->disconnectWorksheets();
        }
    }
}
