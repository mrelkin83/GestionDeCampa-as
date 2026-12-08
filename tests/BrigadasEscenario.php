<?php

declare(strict_types=1);

/**
 * Escenario compartido de VoluntariosTest y BrigadasTest. No es una suite: se incluye despues de arrancar la aplicacion.
 *
 * Reutiliza el escenario de la logistica (2 campanas, un usuario por rol en A, geografia) y le agrega dos brigadistas
 * en A y la limpieza de las tablas de voluntarios, equipos, territorios y visitas.
 */

require_once __DIR__ . '/LogisticaEscenario.php';

use App\Core\Auth;
use App\Core\Database;
use App\Core\Hash;
use App\Models\Role;
use App\Models\User;

/** Borra los datos de las tablas de la entrega 3 (FK desactivadas). */
function brigadasLimpiar(): void
{
    $db = Database::connection();
    $db->exec('SET FOREIGN_KEY_CHECKS = 0');

    foreach (['visitas_puerta', 'territorios_brigada', 'equipo_miembros', 'equipos', 'voluntarios'] as $tabla) {
        $db->affectingStatement("DELETE FROM {$tabla}");
    }

    $db->exec('SET FOREIGN_KEY_CHECKS = 1');
}

/**
 * Otras suites reescriben los permisos de los roles y no los devuelven como estaban: se vuelve a aplicar la migracion 170
 * (idempotente) para que admin_campana, coordinador, analista y brigadista tengan los suyos, como en una instalacion real.
 */
function brigadasAsegurarPermisos(): void
{
    $pdo = Database::connection()->pdo();

    foreach (logisticaDividirSql((string) file_get_contents(dirname(__DIR__) . '/database/migrations/2026_12_08_170_voluntarios_brigadas.sql')) as $sentencia) {
        $pdo->query($sentencia)->closeCursor();
    }
}

/**
 * @return array<string, mixed> el escenario de la logistica mas:
 *   brigadistas: array{b1: User, b2: User}, cabeceras['brigadista1'|'brigadista2']
 */
function brigadasEscenario(): array
{
    brigadasLimpiar();
    $e = logisticaEscenario();
    brigadasLimpiar();
    brigadasAsegurarPermisos();

    $rol = Role::where('name', 'brigadista')->first();
    $e['brigadistas'] = [];

    foreach (['b1' => 'brigadista1', 'b2' => 'brigadista2'] as $clave => $nombre) {
        $u = User::create([
            'email' => $nombre . '@brigadas.test', 'password' => Hash::make('ClaveSegura123'),
            'first_name' => 'Brig', 'last_name' => $nombre, 'phone' => '3000000' . ($clave === 'b1' ? '91' : '92'),
            'document_type' => 'CC', 'document_number' => (string) (8200000000 + ($clave === 'b1' ? 1 : 2)),
            'role_id' => $rol->getKey(), 'is_active' => true,
        ]);
        $u->campanas()->attach($e['campanaA'], ['role_id' => $rol->getKey(), 'is_active' => 1]);
        $e['brigadistas'][$clave] = User::with('role')->find($u->getKey());
        $e['cabeceras'][$nombre] = [
            'Accept' => 'application/json', 'Content-Type' => 'application/json',
            'Authorization' => 'Bearer ' . Auth::createToken($u, 'prueba'),
        ];
    }

    return $e;
}
