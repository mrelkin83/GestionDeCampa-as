<?php

declare(strict_types=1);

// Solo por consola: nunca debe poder ejecutarse desde el servidor web.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

/**
 * Crea o actualiza un usuario super_admin.
 *
 *   php scripts/crear-admin.php
 *
 * Pide por consola nombre, correo y contrasena (esta ultima sin eco cuando
 * hay terminal). Para automatizar (setup.sh, aprovisionamiento) se leen
 * tambien de variables de entorno:
 *
 *   ADMIN_NOMBRE, ADMIN_EMAIL, ADMIN_PASSWORD, ADMIN_DOCUMENTO (opcional)
 *
 * Es idempotente por correo: si el usuario ya existe se le restablece la
 * contrasena, se reactiva y se le asigna el rol super_admin; si no, se crea.
 * Contrasena minima: 12 caracteres.
 */

$base = dirname(__DIR__);

require $base . '/app/Core/Autoloader.php';

(new App\Core\Autoloader())
    ->addNamespace('App', $base . '/app')
    ->addFile($base . '/app/Support/helpers.php')
    ->register();

App\Core\App::boot($base);

const LONGITUD_MINIMA = 12;

function salir(string $mensaje, int $codigo = 1): never
{
    fwrite(STDERR, $mensaje . "\n");
    exit($codigo);
}

function preguntar(string $texto): string
{
    fwrite(STDOUT, $texto);
    $linea = fgets(STDIN);

    return $linea === false ? '' : trim($linea);
}

function preguntarSecreto(string $texto): string
{
    $interactivo = function_exists('stream_isatty') && stream_isatty(STDIN);
    $sinEco = false;

    if ($interactivo && DIRECTORY_SEPARATOR === '/') {
        $sinEco = shell_exec('stty -echo 2>/dev/null; echo ok') !== null;
    }

    fwrite(STDOUT, $texto);
    $linea = fgets(STDIN);

    if ($sinEco) {
        shell_exec('stty echo 2>/dev/null');
        fwrite(STDOUT, "\n");
    } elseif ($interactivo) {
        fwrite(STDERR, "(Aviso: este terminal no oculta lo que se escribe.)\n");
    }

    return $linea === false ? '' : rtrim($linea, "\r\n");
}

$nombre = trim((string) getenv('ADMIN_NOMBRE'));
$email = strtolower(trim((string) getenv('ADMIN_EMAIL')));
$password = (string) getenv('ADMIN_PASSWORD');
$documento = trim((string) getenv('ADMIN_DOCUMENTO'));

if ($nombre === '') {
    $nombre = preguntar('Nombre completo: ');
}

if ($email === '') {
    $email = strtolower(preguntar('Correo electronico: '));
}

if ($nombre === '' || mb_strlen($nombre) > 200) {
    salir('El nombre es obligatorio (maximo 200 caracteres).');
}

if (filter_var($email, FILTER_VALIDATE_EMAIL) === false || strlen($email) > 255) {
    salir('El correo electronico no es valido.');
}

if ($password === '') {
    $password = preguntarSecreto('Contrasena (minimo ' . LONGITUD_MINIMA . ' caracteres): ');
    $repetida = preguntarSecreto('Repita la contrasena: ');

    if ($password !== $repetida) {
        salir('Las contrasenas no coinciden.');
    }
}

if (mb_strlen($password) < LONGITUD_MINIMA) {
    salir('La contrasena debe tener al menos ' . LONGITUD_MINIMA . ' caracteres.');
}

// Nombre y apellido: la primera palabra es el nombre; el resto, el apellido.
$partes = preg_split('/\s+/', $nombre, 2) ?: [$nombre];
$nombrePila = $partes[0];
$apellido = $partes[1] ?? '-';

$pdo = App\Core\Database::connection()->pdo();

$rol = $pdo->prepare('SELECT `id` FROM `roles` WHERE `name` = ? LIMIT 1');
$rol->execute(['super_admin']);
$rolId = $rol->fetchColumn();

if ($rolId === false) {
    salir("No existe el rol 'super_admin'. Cargue primero database/seeds/01_roles_permissions.sql.");
}

$hash = App\Core\Hash::make($password);

$existente = $pdo->prepare('SELECT `id` FROM `users` WHERE `email` = ? LIMIT 1');
$existente->execute([$email]);
$id = $existente->fetchColumn();

if ($id !== false) {
    $pdo->prepare(
        'UPDATE `users` SET `password` = ?, `first_name` = ?, `last_name` = ?, `role_id` = ?,'
        . ' `is_active` = 1, `deleted_at` = NULL, `email_verified_at` = COALESCE(`email_verified_at`, NOW()),'
        . ' `updated_at` = NOW() WHERE `id` = ?'
    )->execute([$hash, $nombrePila, $apellido, $rolId, $id]);

    fwrite(STDOUT, "Usuario existente actualizado como super_admin: {$email}\n");
    exit(0);
}

// document_number es obligatorio y unico: si no se da uno, se genera un
// marcador estable derivado del correo (el administrador puede editarlo luego).
if ($documento === '') {
    $documento = 'ADM' . substr(sha1($email), 0, 12);
}

if (strlen($documento) > 20) {
    salir('El documento admite un maximo de 20 caracteres.');
}

$dup = $pdo->prepare('SELECT COUNT(*) FROM `users` WHERE `document_number` = ?');
$dup->execute([$documento]);

if ((int) $dup->fetchColumn() > 0) {
    salir("Ya existe otro usuario con el documento {$documento}. Defina ADMIN_DOCUMENTO con un valor distinto.");
}

$pdo->prepare(
    'INSERT INTO `users` (`email`, `password`, `first_name`, `last_name`, `document_type`, `document_number`,'
    . ' `role_id`, `is_active`, `email_verified_at`, `created_at`, `updated_at`)'
    . " VALUES (?, ?, ?, ?, 'CC', ?, ?, 1, NOW(), NOW(), NOW())"
)->execute([$email, $hash, $nombrePila, $apellido, $documento, $rolId]);

fwrite(STDOUT, "Usuario super_admin creado: {$email}\n");
exit(0);
