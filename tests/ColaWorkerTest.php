<?php

declare(strict_types=1);

/**
 * Prueba de la cola y del proceso trabajador: reclamo de trabajos,
 * reintentos, descarte, entrega por proveedor y actualizacion de las
 * cifras del envio.
 *
 * Los proveedores se sustituyen por dobles: aqui se prueba el mecanismo,
 * no la red de Twilio ni de Meta.
 */

$base = dirname(__DIR__);

require __DIR__ . '/bootstrap.php';
require $base . '/app/Core/Autoloader.php';

(new App\Core\Autoloader())
    ->addNamespace('App', $base . '/app')
    ->addFile($base . '/app/Support/helpers.php')
    ->register();

use App\Core\App;
use App\Core\Config;
use App\Core\Database;
use App\Core\Hash;
use App\Core\Queue;
use App\Core\Worker;
use App\Models\Campana;
use App\Models\CampanaComunicacion;
use App\Models\CargoElectoral;
use App\Models\Mensaje;
use App\Models\Role;
use App\Models\User;
use App\Models\Votante;
use App\Services\ComunicacionService;
use App\Services\MensajeriaService;
use App\Services\ProveedorMensajeria;
use App\Services\ResultadoEnvio;
use App\Services\SesService;
use App\Services\TwilioService;
use App\Services\WhatsAppService;

$app = App::boot($base);
$db = Database::connection();

$pasa = 0;
$falla = 0;

function comprobar(string $titulo, bool $ok, string $detalle = ''): void
{
    global $pasa, $falla;

    if ($ok) {
        ++$pasa;
        echo "  OK    {$titulo}\n";
    } else {
        ++$falla;
        echo "  FALLA {$titulo}" . ($detalle === '' ? '' : " -> {$detalle}") . "\n";
    }
}

/** Proveedor de prueba: responde lo que se le diga y cuenta las llamadas. */
final class ProveedorDoble implements ProveedorMensajeria
{
    /** @var list<array{destinatario: string, contenido: string, asunto: string|null}> */
    public array $enviados = [];

    public function __construct(
        private readonly string $nombre,
        private readonly bool $correcto = true,
        private readonly bool $disponible = true,
        private readonly string $error = 'numero invalido',
        private readonly float $costo = 0.0075
    ) {
    }

    public function nombre(): string
    {
        return $this->nombre;
    }

    public function disponible(): bool
    {
        return $this->disponible;
    }

    public function enviar(string $destinatario, string $contenido, ?string $asunto = null): ResultadoEnvio
    {
        $this->enviados[] = ['destinatario' => $destinatario, 'contenido' => $contenido, 'asunto' => $asunto];

        return $this->correcto
            ? ResultadoEnvio::exito($this->nombre . '-' . count($this->enviados), $this->costo, ['prueba' => true])
            : ResultadoEnvio::fallo($this->error);
    }
}

// ---------------------------------------------------------------------
// Datos
// ---------------------------------------------------------------------

$db->exec('SET FOREIGN_KEY_CHECKS = 0');
foreach ([
    'reportes',
    'precount_aggregates', 'precount_validations', 'precount_metadata',
    'precount_lecturas_ia', 'precount_evidence', 'precount_votes', 'precount_records',
    'mesa_cargo_status', 'candidates', 'election_positions', 'elections',
    'jobs', 'mensajes', 'campanas_comunicacion', 'templates_comunicacion',
    'donaciones', 'donantes', 'gastos', 'topes_legales',
    'eventos_asistencia', 'eventos',
    'segmento_votante', 'segmentos', 'contactos', 'votantes',
    'testigo_importaciones', 'testigo_perfiles', 'testigo_asignaciones', 'campana_user', 'campanas', 'cargos_electorales',
    'divipol_importaciones', 'personal_access_tokens', 'users',
    'mesas', 'puestos_votacion', 'zonas_electorales', 'municipios', 'departamentos',
] as $tabla) {
    $db->affectingStatement("DELETE FROM {$tabla}");
}
$db->exec('SET FOREIGN_KEY_CHECKS = 1');

$cargo = CargoElectoral::create(['nombre' => 'Alcalde', 'tipo_eleccion' => 'territorial', 'nivel' => 'municipal']);

$campana = Campana::create([
    'nombre' => 'Campana A', 'slug' => 'campana-a',
    'cargo_electoral_id' => $cargo->getKey(), 'fecha_eleccion' => '2027-10-25',
    'tipo_eleccion' => 'primera_vuelta', 'candidato_nombre' => 'Candidato', 'estado' => 'activa',
]);

$rolAdmin = Role::where('name', 'admin_campana')->first();
$usuario = User::create([
    'email' => 'a@plataforma.test', 'password' => Hash::make('ClaveSegura123'),
    'first_name' => 'Nombre', 'last_name' => 'Apellido',
    'document_type' => 'CC', 'document_number' => '1111111111',
    'role_id' => $rolAdmin->getKey(), 'is_active' => true,
]);

$votante = Votante::create([
    'campana_id' => $campana->getKey(), 'documento' => '1001001001', 'tipo_documento' => 'CC',
    'primer_nombre' => 'Ana', 'primer_apellido' => 'Perez',
    'email' => 'ana@ejemplo.test', 'telefono' => '3001112233', 'estado' => 'activo',
    'acepta_comunicaciones' => 1,
]);

$envio = CampanaComunicacion::create([
    'campana_id' => $campana->getKey(), 'created_by_id' => $usuario->getKey(),
    'nombre' => 'Invitacion', 'canal' => 'sms', 'contenido' => 'Hola',
    'estado' => 'enviando', 'total_destinatarios' => 2,
]);

function crearMensaje(CampanaComunicacion $envio, Votante $votante, string $canal, string $destinatario): Mensaje
{
    return Mensaje::create([
        'campana_comunicacion_id' => $envio->getKey(),
        'votante_id' => $votante->getKey(),
        'canal' => $canal,
        'destinatario' => $destinatario,
        'contenido' => 'Hola Ana',
        'estado' => 'pendiente',
    ]);
}

echo "=== 1. La cola ===\n";

$id = Queue::push('prueba:nada', ['x' => 1], 'pruebas');
comprobar('encolar devuelve el id del trabajo', $id > 0, (string) $id);
comprobar('el trabajo queda pendiente', Queue::pending('pruebas') === 1);

$fila = $db->selectOne('SELECT `queue`, `payload`, `attempts`, `reserved_at` FROM `jobs` WHERE `id` = ?', [$id]);
$carga = json_decode((string) $fila['payload'], true);

comprobar('guarda la cola indicada', (string) $fila['queue'] === 'pruebas');
comprobar('la carga util es JSON legible con tipo y datos', ($carga['tipo'] ?? null) === 'prueba:nada' && ($carga['datos']['x'] ?? null) === 1, (string) $fila['payload']);
comprobar('nace sin intentos y sin reserva', (int) $fila['attempts'] === 0 && $fila['reserved_at'] === null);

$insertados = Queue::pushMany('prueba:lote', [['n' => 1], ['n' => 2], ['n' => 3]], 'pruebas');
comprobar('el encolado por lotes inserta en una sentencia', $insertados === 3, (string) $insertados);
comprobar('ahora hay 4 pendientes', Queue::pending('pruebas') === 4);

$conRitmo = Queue::pushMany('prueba:ritmo', array_fill(0, 25, ['n' => 1]), 'ritmo', 10);
$disponibles = $db->select('SELECT DISTINCT `available_at` FROM `jobs` WHERE `queue` = ? ORDER BY `available_at`', ['ritmo']);
comprobar('el encolado escalonado reparte en el tiempo', $conRitmo === 25 && count($disponibles) === 3, json_encode(count($disponibles)));

$db->affectingStatement('DELETE FROM `jobs`');

echo "=== 2. Reclamo, reintento y descarte ===\n";

Queue::push('tipo:que:no:existe', [], 'pruebas');
$worker = new Worker();

$hechos = $worker->trabajar('pruebas', 10);
comprobar('el trabajador procesa el trabajo', $hechos === 1, (string) $hechos);

$trabajo = $db->selectOne('SELECT `attempts`, `reserved_at`, `available_at` FROM `jobs` WHERE `queue` = ?', ['pruebas']);
comprobar('un tipo desconocido no se pierde: vuelve a la cola', $trabajo !== null);
comprobar('cuenta el intento', (int) ($trabajo['attempts'] ?? 0) === 1, json_encode($trabajo['attempts'] ?? null));
comprobar('queda liberado para reintentar', $trabajo['reserved_at'] === null);
comprobar(
    'y con un retraso antes del siguiente intento',
    (int) $trabajo['available_at'] > time(),
    json_encode([(int) $trabajo['available_at'], time()])
);

$nada = $worker->trabajar('pruebas', 10);
comprobar('un trabajo con retraso no se vuelve a tomar aun', $nada === 0, (string) $nada);

// Se adelanta el reloj del trabajo para gastar los intentos.
for ($i = 2; $i <= 3; $i++) {
    $db->affectingStatement('UPDATE `jobs` SET `available_at` = ? WHERE `queue` = ?', [time() - 1, 'pruebas']);
    $worker->trabajar('pruebas', 10);
}

comprobar(
    'al agotar los 3 intentos el trabajo se descarta',
    Queue::pending('pruebas') === 0,
    (string) Queue::pending('pruebas')
);

$ilegible = $db->insert(
    'INSERT INTO `jobs` (`queue`, `payload`, `attempts`, `available_at`, `created_at`) VALUES (?, ?, 0, ?, ?)',
    ['pruebas', 'esto no es json', time(), time()]
);
$worker->trabajar('pruebas', 10);
comprobar('una carga util ilegible se descarta sin reintentos', Queue::pending('pruebas') === 0);

echo "=== 3. Entrega de mensajes ===\n";

$sms = new ProveedorDoble('twilio');
$correo = new ProveedorDoble('ses');
$whatsapp = new ProveedorDoble('whatsapp', false, true, 'ventana de 24 horas cerrada');

$mensajeria = new MensajeriaService($sms, $correo, $whatsapp);

$m1 = crearMensaje($envio, $votante, 'sms', '3001112233');
comprobar('entregar un mensaje pendiente devuelve true', $mensajeria->entregar($m1) === true);

$m1->refresh();
comprobar('el mensaje queda enviado', (string) $m1->getAttribute('estado') === 'enviado');
comprobar('guarda el proveedor', (string) $m1->getAttribute('proveedor') === 'twilio');
comprobar('guarda el id externo del proveedor', (string) $m1->getAttribute('mensaje_id_externo') === 'twilio-1');
comprobar('sella la fecha de envio', $m1->getAttribute('fecha_envio') !== null);
comprobar('guarda el costo', (float) $m1->getAttribute('costo') === 0.0075, (string) $m1->getAttribute('costo'));
comprobar('el proveedor recibio el destinatario y el contenido', ($sms->enviados[0]['destinatario'] ?? null) === '3001112233');

comprobar('un mensaje ya enviado no se reenvia', $mensajeria->entregar($m1) === false);
comprobar('y el proveedor no se llamo otra vez', count($sms->enviados) === 1, (string) count($sms->enviados));

$m2 = crearMensaje($envio, $votante, 'whatsapp', '3001112233');
comprobar('un envio rechazado devuelve false', $mensajeria->entregar($m2) === false);

$m2->refresh();
comprobar('el mensaje queda fallido', (string) $m2->getAttribute('estado') === 'fallido');
comprobar(
    'con el motivo que dio el proveedor',
    (string) $m2->getAttribute('error_mensaje') === 'ventana de 24 horas cerrada',
    (string) $m2->getAttribute('error_mensaje')
);

$envio->refresh();
comprobar(
    'las cifras del envio se recalculan tras cada entrega',
    (int) $envio->getAttribute('total_enviados') === 1 && (int) $envio->getAttribute('total_fallidos') === 1,
    json_encode([$envio->getAttribute('total_enviados'), $envio->getAttribute('total_fallidos')])
);
comprobar(
    'y el envio se cierra al no quedar mensajes en camino',
    (string) $envio->getAttribute('estado') === 'completada',
    (string) $envio->getAttribute('estado')
);

$m3 = crearMensaje($envio, $votante, 'email', 'ana@ejemplo.test');
$m3->update(['asunto' => 'Hola Ana']);
$mensajeria->entregar($m3);
comprobar('el correo recibe tambien el asunto', ($correo->enviados[0]['asunto'] ?? null) === 'Hola Ana');

$sinCanal = Mensaje::create([
    'campana_comunicacion_id' => null, 'votante_id' => $votante->getKey(),
    'canal' => 'sms', 'destinatario' => 'x', 'contenido' => 'x', 'estado' => 'pendiente',
]);
$soloCorreo = new MensajeriaService(null, $correo, null);
comprobar('canalDisponible consulta al proveedor', $soloCorreo->canalDisponible('email') === true);

echo "=== 4. El trabajador entrega los mensajes de la cola ===\n";

$comunicacion = new ComunicacionService();

$m4 = crearMensaje($envio, $votante, 'sms', '3001112233');
$m5 = crearMensaje($envio, $votante, 'sms', '3009998877');
$comunicacion->encolarMensaje($m4);
$comunicacion->encolarMensaje($m5);

comprobar('hay 2 trabajos en la cola de mensajes', Queue::pending('mensajes') === 2, (string) Queue::pending('mensajes'));

$workerConDobles = new Worker(new MensajeriaService($sms, $correo, $whatsapp));
$procesados = $workerConDobles->trabajar('mensajes', 10);

comprobar('el trabajador procesa los 2 trabajos', $procesados === 2, (string) $procesados);
comprobar('la cola queda vacia', Queue::pending('mensajes') === 0);

$m4->refresh();
$m5->refresh();
comprobar('los dos mensajes quedan enviados', (string) $m4->getAttribute('estado') === 'enviado' && (string) $m5->getAttribute('estado') === 'enviado');
comprobar('el proveedor recibio los dos', count($sms->enviados) === 3, (string) count($sms->enviados));

// Un trabajo que apunta a un mensaje borrado no es un error.
$m6 = crearMensaje($envio, $votante, 'sms', '3001110000');
$comunicacion->encolarMensaje($m6);
$db->affectingStatement('DELETE FROM `mensajes` WHERE `id` = ?', [$m6->getKey()]);

$workerConDobles->trabajar('mensajes', 10);
comprobar('un trabajo cuyo mensaje ya no existe se cierra sin reintentos', Queue::pending('mensajes') === 0);

echo "=== 5. Los proveedores reales fallan cerrados sin credenciales ===\n";

Config::set('services.twilio.account_sid', null);
Config::set('services.twilio.auth_token', null);
Config::set('services.twilio.from', null);
Config::set('services.ses.key', null);
Config::set('services.ses.secret', null);
Config::set('services.whatsapp.phone_number_id', null);
Config::set('services.whatsapp.access_token', null);

$twilioReal = new TwilioService();
$sesReal = new SesService();
$whatsappReal = new WhatsAppService();

comprobar('Twilio sin credenciales se declara no disponible', $twilioReal->disponible() === false);
comprobar('SES sin credenciales se declara no disponible', $sesReal->disponible() === false);
comprobar('WhatsApp sin credenciales se declara no disponible', $whatsappReal->disponible() === false);

$resultado = $twilioReal->enviar('3001112233', 'Hola');
comprobar('enviar sin credenciales devuelve un fallo, no una excepcion', $resultado->correcto === false);
comprobar('el fallo dice que falta configuracion', str_contains((string) $resultado->error, 'no esta configurado'), (string) $resultado->error);

comprobar('cada proveedor declara su nombre', $twilioReal->nombre() === 'twilio' && $sesReal->nombre() === 'ses' && $whatsappReal->nombre() === 'whatsapp');

$mensajeriaReal = new MensajeriaService();
$m7 = crearMensaje($envio, $votante, 'sms', '3001112233');
comprobar('el trabajador marca fallido lo que el proveedor no puede enviar', $mensajeriaReal->entregar($m7) === false);

$m7->refresh();
comprobar(
    'y deja el motivo en el mensaje',
    (string) $m7->getAttribute('estado') === 'fallido'
        && str_contains((string) $m7->getAttribute('error_mensaje'), 'no esta configurado'),
    (string) $m7->getAttribute('error_mensaje')
);

echo "\n=== RESULTADO: {$pasa} correctas, {$falla} fallidas ===\n";

exit($falla === 0 ? 0 : 1);
