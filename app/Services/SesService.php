<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Config;
use App\Core\Http;
use App\Core\Logger;
use DateTimeImmutable;
use DateTimeZone;

/**
 * Envio de correo por Amazon SES, API v2.
 *
 * Firma la peticion con Signature Version 4 a mano. Es la unica parte del
 * proyecto que reimplementa algo del SDK de AWS, y vale la pena: el SDK
 * completo pesa decenas de megabytes y aqui solo se usa un endpoint.
 *
 * La firma SigV4 son cuatro pasos encadenados -peticion canonica, cadena
 * a firmar, clave derivada por fecha/region/servicio, y la firma- y cada
 * uno esta separado abajo para que se pueda seguir contra la
 * documentacion de AWS.
 */
final class SesService implements ProveedorMensajeria
{
    private const SERVICIO = 'ses';
    private const ALGORITMO = 'AWS4-HMAC-SHA256';
    private const RUTA = '/v2/email/outbound-emails';

    public function nombre(): string
    {
        return 'ses';
    }

    public function disponible(): bool
    {
        return $this->credencial('key') !== null
            && $this->credencial('secret') !== null
            && $this->credencial('from_email') !== null;
    }

    public function enviar(string $destinatario, string $contenido, ?string $asunto = null): ResultadoEnvio
    {
        if (!$this->disponible()) {
            Logger::warning('SES sin credenciales: el correo no se envia');

            return ResultadoEnvio::fallo('Amazon SES no esta configurado.');
        }

        $region = (string) (Config::get('services.ses.region') ?? 'us-east-1');
        $host = 'email.' . $region . '.amazonaws.com';

        $remitente = (string) $this->credencial('from_email');
        $nombre = Config::get('services.ses.from_name');

        if (is_string($nombre) && $nombre !== '') {
            // El nombre visible va entre comillas por si lleva comas.
            $remitente = '"' . str_replace('"', '', $nombre) . '" <' . $remitente . '>';
        }

        $cuerpo = (string) json_encode([
            'FromEmailAddress' => $remitente,
            'Destination' => ['ToAddresses' => [$destinatario]],
            'Content' => [
                'Simple' => [
                    'Subject' => ['Data' => $asunto ?? '', 'Charset' => 'UTF-8'],
                    'Body' => [
                        // El contenido de las plantillas es HTML; se manda
                        // tambien en texto plano para los clientes que no
                        // lo renderizan.
                        'Html' => ['Data' => $contenido, 'Charset' => 'UTF-8'],
                        'Text' => ['Data' => strip_tags($contenido), 'Charset' => 'UTF-8'],
                    ],
                ],
            ],
        ], JSON_UNESCAPED_UNICODE);

        $respuesta = Http::postJson(
            'https://' . $host . self::RUTA,
            json_decode($cuerpo, true) ?: [],
            $this->cabecerasFirmadas($host, $region, $cuerpo)
        );

        if (!$respuesta->ok()) {
            return ResultadoEnvio::fallo($respuesta->mensajeError());
        }

        $idExterno = $respuesta->json()['MessageId'] ?? null;

        if (!is_string($idExterno) || $idExterno === '') {
            return ResultadoEnvio::fallo('SES no devolvio el identificador del mensaje.');
        }

        return ResultadoEnvio::exito($idExterno);
    }

    /**
     * Cabeceras de la peticion, incluida la de autorizacion con la firma
     * SigV4 ya calculada.
     *
     * @return array<string, string>
     */
    private function cabecerasFirmadas(string $host, string $region, string $cuerpo): array
    {
        $ahora = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        $marca = $ahora->format('Ymd\THis\Z');
        $fecha = $ahora->format('Ymd');

        $hashCuerpo = hash('sha256', $cuerpo);

        // 1. Peticion canonica. El orden de las cabeceras firmadas y sus
        //    nombres en minuscula forman parte de la firma.
        $cabecerasCanonicas = "content-type:application/json\n"
            . "host:{$host}\n"
            . "x-amz-content-sha256:{$hashCuerpo}\n"
            . "x-amz-date:{$marca}\n";
        $firmadas = 'content-type;host;x-amz-content-sha256;x-amz-date';

        $peticionCanonica = "POST\n" . self::RUTA . "\n\n{$cabecerasCanonicas}\n{$firmadas}\n{$hashCuerpo}";

        // 2. Cadena a firmar.
        $ambito = "{$fecha}/{$region}/" . self::SERVICIO . '/aws4_request';
        $cadena = self::ALGORITMO . "\n{$marca}\n{$ambito}\n" . hash('sha256', $peticionCanonica);

        // 3. Clave derivada: fecha, region, servicio y terminador.
        $clave = hash_hmac('sha256', $fecha, 'AWS4' . ((string) $this->credencial('secret')), true);
        $clave = hash_hmac('sha256', $region, $clave, true);
        $clave = hash_hmac('sha256', self::SERVICIO, $clave, true);
        $clave = hash_hmac('sha256', 'aws4_request', $clave, true);

        // 4. Firma.
        $firma = hash_hmac('sha256', $cadena, $clave);

        return [
            'X-Amz-Date' => $marca,
            'X-Amz-Content-Sha256' => $hashCuerpo,
            'Authorization' => self::ALGORITMO
                . ' Credential=' . ((string) $this->credencial('key')) . '/' . $ambito
                . ', SignedHeaders=' . $firmadas
                . ', Signature=' . $firma,
        ];
    }

    private function credencial(string $clave): ?string
    {
        $valor = Config::get('services.ses.' . $clave);

        return is_string($valor) && $valor !== '' ? $valor : null;
    }
}
