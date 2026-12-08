<?php

declare(strict_types=1);

/**
 * Escenario compartido de las suites de logistica (LogisticaTest y MovilizacionTest). No es una suite:
 * se incluye despues de arrancar la aplicacion de pruebas.
 *
 * Crea dos campanas (A y B), un usuario por rol en A (mas un admin de B), geografia minima
 * (2 municipios, 1 zona, 3 puestos) y devuelve los ids y las cabeceras de la API.
 */

use App\Core\Auth;
use App\Core\Database;
use App\Core\Hash;
use App\Models\Campana;
use App\Models\CargoElectoral;
use App\Models\Departamento;
use App\Models\Municipio;
use App\Models\PuestoVotacion;
use App\Models\Role;
use App\Models\User;
use App\Models\ZonaElectoral;

/** Borra los datos de las suites (FK desactivadas). La bitacora inmutable se vacia con TRUNCATE (no dispara triggers). */
function logisticaLimpiar(): void
{
    $db = Database::connection();
    $db->exec('SET FOREIGN_KEY_CHECKS = 0');

    foreach ([
        'llamadas', 'campanas_llamadas', 'guiones_llamada', 'bajas_comunicacion',
        'recurso_movimientos', 'recursos', 'entregas_refrigerio', 'reembolsos_movilizacion', 'cargas_combustible',
        'viajes_transporte', 'ruta_paradas', 'rutas_transporte', 'puntos_encuentro', 'conductores', 'vehiculos',
        'reportes', 'precount_aggregates', 'precount_validations', 'precount_metadata',
        'precount_lecturas_ia', 'precount_evidence', 'precount_votes', 'precount_records',
        'mesa_cargo_status', 'jobs', 'mensajes', 'campanas_comunicacion', 'templates_comunicacion',
        'eventos_asistencia', 'eventos', 'donaciones', 'donantes', 'gastos', 'topes_legales',
        'segmento_votante', 'segmentos', 'contactos', 'votantes',
        'testigo_asignaciones', 'campana_user', 'campanas', 'cargos_electorales',
        'personal_access_tokens', 'users', 'mesas', 'puestos_votacion', 'zonas_electorales', 'municipios', 'departamentos',
    ] as $tabla) {
        $db->affectingStatement("DELETE FROM {$tabla}");
    }

    $db->exec('TRUNCATE TABLE `votante_voto_marcas`');
    $db->exec('TRUNCATE TABLE `auditoria`');
    $db->exec('SET FOREIGN_KEY_CHECKS = 1');
}

/**
 * @return array{
 *   campanaA: int, campanaB: int, cabeceras: array<string, array<string, string>>, usuarios: array<string, User>,
 *   adminB: User, cabeceraB: array<string, string>,
 *   m1: int, m2: int, zona: int, p1: int, p2: int, p3: int, depto: int
 * }
 */
function logisticaEscenario(): array
{
    logisticaLimpiar();

    $depto = Departamento::create(['codigo' => '81', 'nombre' => 'Arauca', 'region' => 'Orinoquia']);
    $m1 = Municipio::create([
        'codigo' => '81001', 'codigo_departamento' => '81', 'codigo_municipio' => '001',
        'nombre' => 'Arauca', 'departamento_id' => $depto->getKey(), 'tipo' => 'municipio',
    ]);
    $m2 = Municipio::create([
        'codigo' => '81736', 'codigo_departamento' => '81', 'codigo_municipio' => '736',
        'nombre' => 'Saravena', 'departamento_id' => $depto->getKey(), 'tipo' => 'municipio',
    ]);
    $zona = ZonaElectoral::create([
        'codigo' => '81001-01', 'municipio_id' => $m1->getKey(), 'tipo' => 'zona', 'nombre' => 'Zona Centro', 'numero' => 1,
    ]);

    $puesto = static fn (string $codigo, string $nombre, Municipio $m, ?ZonaElectoral $z): PuestoVotacion => PuestoVotacion::create([
        'codigo' => $codigo, 'municipio_id' => $m->getKey(), 'zona_electoral_id' => $z?->getKey(),
        'nombre' => $nombre, 'direccion' => 'Calle 1 # 2-3', 'numero_mesas' => 10, 'votantes_habilitados' => 2000,
    ]);
    $p1 = $puesto('81001-0001', 'Colegio Nacional', $m1, $zona);
    $p2 = $puesto('81001-0002', 'Escuela Santander', $m1, $zona);
    $p3 = $puesto('81736-0001', 'Colegio Saravena', $m2, null);

    $cargo = CargoElectoral::create(['nombre' => 'Alcalde', 'tipo_eleccion' => 'territorial', 'nivel' => 'municipal']);
    $campana = static fn (string $nombre, string $slug): Campana => Campana::create([
        'nombre' => $nombre, 'slug' => $slug, 'cargo_electoral_id' => $cargo->getKey(),
        'fecha_eleccion' => '2027-10-25', 'tipo_eleccion' => 'primera_vuelta',
        'candidato_nombre' => 'Candidato ' . $nombre, 'estado' => 'activa',
    ]);
    $campanaA = $campana('Campana A', 'logistica-a');
    $campanaB = $campana('Campana B', 'logistica-b');

    $usuarios = [];
    $cabeceras = [];
    $n = 0;

    foreach (['super_admin', 'admin_campana', 'coordinador', 'operador_call_center', 'analista', 'testigo', 'juridico'] as $nombre) {
        $rol = Role::where('name', $nombre)->first();
        $u = User::create([
            'email' => $nombre . '@logistica.test', 'password' => Hash::make('ClaveSegura123'),
            'first_name' => 'U', 'last_name' => $nombre, 'phone' => '30000000' . (10 + $n),
            'document_type' => 'CC', 'document_number' => (string) (8100000000 + (++$n)),
            'role_id' => $rol->getKey(), 'is_active' => true,
        ]);
        $u->campanas()->attach($campanaA->getKey(), ['role_id' => $rol->getKey(), 'is_active' => 1]);
        $usuarios[$nombre] = User::with('role')->find($u->getKey());
        $cabeceras[$nombre] = [
            'Accept' => 'application/json', 'Content-Type' => 'application/json',
            'Authorization' => 'Bearer ' . Auth::createToken($u, 'prueba'),
        ];
    }

    $rolAdmin = Role::where('name', 'admin_campana')->first();
    $adminB = User::create([
        'email' => 'adminb@logistica.test', 'password' => Hash::make('ClaveSegura123'),
        'first_name' => 'Admin', 'last_name' => 'B', 'document_type' => 'CC', 'document_number' => '8199999999',
        'role_id' => $rolAdmin->getKey(), 'is_active' => true,
    ]);
    $adminB->campanas()->attach($campanaB->getKey(), ['role_id' => $rolAdmin->getKey(), 'is_active' => 1]);

    return [
        'campanaA' => (int) $campanaA->getKey(),
        'campanaB' => (int) $campanaB->getKey(),
        'cabeceras' => $cabeceras,
        'usuarios' => $usuarios,
        'adminB' => $adminB,
        'cabeceraB' => [
            'Accept' => 'application/json', 'Content-Type' => 'application/json',
            'Authorization' => 'Bearer ' . Auth::createToken($adminB, 'prueba'),
        ],
        'm1' => (int) $m1->getKey(), 'm2' => (int) $m2->getKey(), 'zona' => (int) $zona->getKey(),
        'p1' => (int) $p1->getKey(), 'p2' => (int) $p2->getKey(), 'p3' => (int) $p3->getKey(),
        'depto' => (int) $depto->getKey(),
    ];
}

/**
 * Divide un archivo SQL en sentencias respetando comillas y comentarios (misma logica que
 * scripts/preparar-bd-pruebas.php).
 *
 * @return list<string>
 */
function logisticaDividirSql(string $sql): array
{
    $sentencias = [];
    $actual = '';
    $largo = strlen($sql);
    $comilla = null;

    for ($i = 0; $i < $largo; ++$i) {
        $c = $sql[$i];

        if ($comilla !== null) {
            $actual .= $c;

            if ($c === '\\' && $comilla !== '`' && $i + 1 < $largo) {
                $actual .= $sql[++$i];
            } elseif ($c === $comilla) {
                $comilla = null;
            }

            continue;
        }

        if ($c === '/' && ($sql[$i + 1] ?? '') === '*') {
            $fin = strpos($sql, '*/', $i + 2);
            $i = $fin === false ? $largo : $fin + 1;
            $actual .= ' ';

            continue;
        }

        if (($c === '-' && ($sql[$i + 1] ?? '') === '-') || $c === '#') {
            $fin = strpos($sql, "\n", $i);
            $i = $fin === false ? $largo : $fin;
            $actual .= "\n";

            continue;
        }

        if ($c === '\'' || $c === '"' || $c === '`') {
            $comilla = $c;
            $actual .= $c;

            continue;
        }

        if ($c === ';') {
            if (trim($actual) !== '') {
                $sentencias[] = trim($actual);
            }

            $actual = '';

            continue;
        }

        $actual .= $c;
    }

    if (trim($actual) !== '') {
        $sentencias[] = trim($actual);
    }

    return $sentencias;
}
