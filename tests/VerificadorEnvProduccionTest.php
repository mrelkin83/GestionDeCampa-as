<?php

declare(strict_types=1);

/**
 * App\Support\VerificadorEnvProduccion y scripts/verificar-env-produccion.php: casos OK, cada ERROR,
 * avisos, validadores de TRUSTED_PROXIES / ARN y que la salida jamas contiene los valores secretos.
 */

$base = dirname(__DIR__);

require __DIR__ . '/bootstrap.php';
require $base . '/app/Core/Autoloader.php';

(new App\Core\Autoloader())
    ->addNamespace('App', $base . '/app')
    ->addFile($base . '/app/Support/helpers.php')
    ->register();

use App\Core\Env;
use App\Support\VerificadorEnvProduccion as V;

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

$SECRETO_KEY = 'base64:' . base64_encode(str_repeat('S', 32));
$SECRETO_DB = 'PwApp_Secreta_123';
$SECRETO_MIG = 'PwMig_Secreta_456';

$ok = [
    'APP_ENV' => 'production', 'APP_DEBUG' => 'false', 'APP_KEY' => $SECRETO_KEY,
    'APP_URL' => 'https://campana.ejemplo.com',
    'DB_USERNAME' => 'plataforma', 'DB_PASSWORD' => $SECRETO_DB,
    'DB_MIGRATE_USERNAME' => 'plataforma_migra', 'DB_MIGRATE_PASSWORD' => $SECRETO_MIG,
    'TRUSTED_PROXIES' => '127.0.0.1,::1', 'SES_SNS_TOPIC_ARN' => '',
    'ACTAS_PATH' => '/var/lib/plataforma/actas', 'CORS_ALLOWED_ORIGINS' => '',
];
$ver = new V($base);

/** @return array{variable: string, nivel: string, motivo: string}|null */
$de = static function (array $res, string $variable): ?array {
    foreach ($res as $x) {
        if ($x['variable'] === $variable) {
            return $x;
        }
    }

    return null;
};
$nivel = static fn (array $vars, string $variable): ?string => $de($ver->verificar($vars), $variable)['nivel'] ?? null;

echo "Caso correcto\n";
$res = $ver->verificar($ok);
comprobar('un .env correcto no tiene errores ni avisos', !V::hayErrores($res) && array_filter($res, static fn ($x) => $x['nivel'] === V::AVISO) === [], V::formatear($res));

echo "Errores por variable\n";
comprobar('APP_ENV distinto de production', $nivel([...$ok, 'APP_ENV' => 'local'], 'APP_ENV') === V::ERROR);
comprobar('APP_DEBUG=true', $nivel([...$ok, 'APP_DEBUG' => 'true'], 'APP_DEBUG') === V::ERROR);
comprobar('APP_DEBUG ausente', $nivel(array_diff_key($ok, ['APP_DEBUG' => 1]), 'APP_DEBUG') === V::ERROR);
comprobar('APP_KEY vacia', $nivel([...$ok, 'APP_KEY' => ''], 'APP_KEY') === V::ERROR);
comprobar('APP_KEY demasiado corta', $nivel([...$ok, 'APP_KEY' => 'base64:' . base64_encode('corta')], 'APP_KEY') === V::ERROR);
comprobar('APP_KEY base64 invalido', $nivel([...$ok, 'APP_KEY' => 'base64:@@@no-es-base64@@@'], 'APP_KEY') === V::ERROR);
comprobar('APP_URL con http', $nivel([...$ok, 'APP_URL' => 'http://campana.ejemplo.com'], 'APP_URL') === V::ERROR);
comprobar('DB_PASSWORD vacia', $nivel([...$ok, 'DB_PASSWORD' => ''], 'DB_PASSWORD') === V::ERROR);
comprobar('DB_MIGRATE_USERNAME ausente', $nivel([...$ok, 'DB_MIGRATE_USERNAME' => ''], 'DB_MIGRATE_USERNAME') === V::ERROR);
comprobar('DB_MIGRATE_USERNAME igual al de la app', $nivel([...$ok, 'DB_MIGRATE_USERNAME' => 'plataforma'], 'DB_MIGRATE_USERNAME') === V::ERROR);
comprobar('DB_MIGRATE_PASSWORD ausente', $nivel([...$ok, 'DB_MIGRATE_PASSWORD' => ''], 'DB_MIGRATE_PASSWORD') === V::ERROR);
comprobar('DB_MIGRATE_PASSWORD igual a DB_PASSWORD', $nivel([...$ok, 'DB_MIGRATE_PASSWORD' => $SECRETO_DB], 'DB_MIGRATE_PASSWORD') === V::ERROR);
comprobar('TRUSTED_PROXIES vacia', $nivel([...$ok, 'TRUSTED_PROXIES' => ''], 'TRUSTED_PROXIES') === V::ERROR);
comprobar('TRUSTED_PROXIES con espacios/comillas', $nivel([...$ok, 'TRUSTED_PROXIES' => '127.0.0.1, "::1"'], 'TRUSTED_PROXIES') === V::ERROR);
comprobar('TRUSTED_PROXIES con texto no IP', $nivel([...$ok, 'TRUSTED_PROXIES' => 'nginx'], 'TRUSTED_PROXIES') === V::ERROR);
comprobar('TRUSTED_PROXIES con CIDR fuera de rango', $nivel([...$ok, 'TRUSTED_PROXIES' => '10.0.0.0/33'], 'TRUSTED_PROXIES') === V::ERROR);
comprobar('TRUSTED_PROXIES con CIDR v4 y v6 validos', $nivel([...$ok, 'TRUSTED_PROXIES' => '10.0.0.0/8,fd00::/8,127.0.0.1'], 'TRUSTED_PROXIES') === V::OK);
comprobar('SES_SNS_TOPIC_ARN mal formado', $nivel([...$ok, 'SES_SNS_TOPIC_ARN' => 'arn:aws:sns:us-east-1:123:tema'], 'SES_SNS_TOPIC_ARN') === V::ERROR);
comprobar('SES_SNS_TOPIC_ARN bien formado', $nivel([...$ok, 'SES_SNS_TOPIC_ARN' => 'arn:aws:sns:us-east-1:123456789012:ses-eventos'], 'SES_SNS_TOPIC_ARN') === V::OK);
comprobar('CORS con *', $nivel([...$ok, 'CORS_ALLOWED_ORIGINS' => 'https://a.com, *'], 'CORS_ALLOWED_ORIGINS') === V::ERROR);

echo "Avisos\n";
comprobar('ARN vacio sin SES: OK', $nivel($ok, 'SES_SNS_TOPIC_ARN') === V::OK);
comprobar('ARN vacio con credenciales AWS: AVISO', $nivel([...$ok, 'AWS_ACCESS_KEY_ID' => 'AKIAXXXXXXXXXXXXXXXX'], 'SES_SNS_TOPIC_ARN') === V::AVISO);
comprobar('ARN vacio con SES_FROM_EMAIL: AVISO', $nivel([...$ok, 'SES_FROM_EMAIL' => 'no-responder@ejemplo.com'], 'SES_SNS_TOPIC_ARN') === V::AVISO);
comprobar('ACTAS_PATH vacia: AVISO', $nivel([...$ok, 'ACTAS_PATH' => ''], 'ACTAS_PATH') === V::AVISO);
comprobar('ACTAS_PATH relativa dentro de public/: AVISO', $nivel([...$ok, 'ACTAS_PATH' => 'public/actas'], 'ACTAS_PATH') === V::AVISO);
comprobar('ACTAS_PATH absoluta dentro de public/: AVISO', $nivel([...$ok, 'ACTAS_PATH' => $base . '/public/uploads'], 'ACTAS_PATH') === V::AVISO);
comprobar('ACTAS_PATH con .. que sale de public/: OK', $nivel([...$ok, 'ACTAS_PATH' => 'public/../storage/actas'], 'ACTAS_PATH') === V::OK);
comprobar('los avisos no cuentan como error', !V::hayErrores($ver->verificar([...$ok, 'ACTAS_PATH' => ''])));

echo "La salida no revela valores\n";
$malo = [...$ok, 'APP_ENV' => 'staging-secreto', 'APP_DEBUG' => 'debug-secreto', 'APP_URL' => 'http://secreto.example.com',
    'TRUSTED_PROXIES' => '203.0.113.9, secretoproxy', 'SES_SNS_TOPIC_ARN' => 'arn:secreto', 'CORS_ALLOWED_ORIGINS' => '*',
    'DB_MIGRATE_USERNAME' => 'plataforma', 'DB_MIGRATE_PASSWORD' => $SECRETO_DB, 'APP_KEY' => 'base64:' . base64_encode('clave-corta-secreta')];
$texto = V::formatear($ver->verificar($malo)) . V::formatear($ver->verificar($ok));
foreach ([$SECRETO_KEY, $SECRETO_DB, $SECRETO_MIG, 'staging-secreto', 'debug-secreto', 'secreto.example.com', 'secretoproxy', 'arn:secreto', 'clave-corta-secreta', base64_encode('clave-corta-secreta'), 'plataforma_migra'] as $s) {
    comprobar('la salida no contiene "' . substr($s, 0, 12) . '..."', !str_contains($texto, $s));
}

echo "Script CLI\n";
$archivo = tempnam(sys_get_temp_dir(), 'envv');
$lineas = [];
foreach ($ok as $k => $v) {
    $lineas[] = $k . '="' . $v . '"';
}
file_put_contents($archivo, implode("\n", $lineas) . "\n");
$php = escapeshellarg(PHP_BINARY);
$script = escapeshellarg($base . '/scripts/verificar-env-produccion.php');
exec("{$php} {$script} --env=" . escapeshellarg($archivo) . ' 2>&1', $salida, $codigo);
$salidaTexto = implode("\n", $salida);
comprobar('--env con un .env correcto sale con 0', $codigo === 0, $salidaTexto);
comprobar('la salida del script no contiene secretos', !str_contains($salidaTexto, $SECRETO_DB) && !str_contains($salidaTexto, $SECRETO_MIG) && !str_contains($salidaTexto, $SECRETO_KEY));
file_put_contents($archivo, str_replace('APP_ENV="production"', 'APP_ENV="local"', implode("\n", $lineas)) . "\n");
$salida = [];
exec("{$php} {$script} --env=" . escapeshellarg($archivo) . ' 2>&1', $salida, $codigo);
comprobar('--env con un error sale con 1', $codigo === 1 && str_contains(implode("\n", $salida), '[ERROR] APP_ENV'), implode("\n", $salida));
unlink($archivo);
$salida = [];
exec("{$php} {$script} --env=/ruta/que/no/existe 2>&1", $salida, $codigo);
comprobar('un archivo inexistente sale con 1', $codigo === 1);
comprobar('Env::leerArchivo no contamina el entorno cargado', Env::get('APP_ENV') !== 'staging-secreto');

echo "\nRESULTADO: {$pasa} correctas, {$falla} fallidas\n";
exit($falla === 0 ? 0 : 1);
