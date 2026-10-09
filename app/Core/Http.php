<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Cliente HTTP minimo sobre cURL.
 *
 * Sustituye al cliente de Laravel y a los SDK de Twilio y AWS: los tres
 * proveedores de mensajeria se hablan por HTTP con JSON o con un
 * formulario, y eso no justifica arrastrar sus librerias.
 *
 * Nunca lanza por un error de red o por un codigo de estado: devuelve una
 * respuesta con el estado, el cuerpo y el error, y quien llama decide. Un
 * envio de SMS que falla tiene que dejar el mensaje marcado como fallido,
 * no tumbar el proceso trabajador.
 */
final class Http
{
    /** Segundos de espera por omision. */
    private const TIEMPO_LIMITE = 15;

    /**
     * @param array<string, string> $cabeceras
     * @param array<string, scalar|null> $campos
     */
    public static function postForm(string $url, array $campos, array $cabeceras = [], ?string $autenticacion = null): HttpResponse
    {
        return self::enviar('POST', $url, http_build_query($campos), $cabeceras + [
            'Content-Type' => 'application/x-www-form-urlencoded',
        ], $autenticacion);
    }

    /**
     * @param array<string, mixed> $datos
     * @param array<string, string> $cabeceras
     */
    public static function postJson(string $url, array $datos, array $cabeceras = []): HttpResponse
    {
        return self::enviar(
            'POST',
            $url,
            (string) json_encode($datos, JSON_UNESCAPED_UNICODE),
            $cabeceras + ['Content-Type' => 'application/json']
        );
    }

    /** @param array<string, string> $cabeceras */
    public static function get(string $url, array $cabeceras = []): HttpResponse
    {
        return self::enviar('GET', $url, null, $cabeceras);
    }

    /** @param array<string, string> $cabeceras */
    private static function enviar(
        string $metodo,
        string $url,
        ?string $cuerpo,
        array $cabeceras,
        ?string $autenticacion = null
    ): HttpResponse {
        if (!function_exists('curl_init')) {
            return new HttpResponse(0, '', 'La extension cURL de PHP no esta disponible.');
        }

        $curl = curl_init($url);

        if ($curl === false) {
            return new HttpResponse(0, '', 'No se pudo inicializar la peticion.');
        }

        $lineas = [];

        foreach ($cabeceras as $nombre => $valor) {
            $lineas[] = $nombre . ': ' . $valor;
        }

        $opciones = [
            CURLOPT_CUSTOMREQUEST => $metodo,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => self::TIEMPO_LIMITE,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_HTTPHEADER => $lineas,
        ];

        if ($cuerpo !== null) {
            $opciones[CURLOPT_POSTFIELDS] = $cuerpo;
        }

        if ($autenticacion !== null) {
            $opciones[CURLOPT_USERPWD] = $autenticacion;
        }

        curl_setopt_array($curl, $opciones);

        $respuesta = curl_exec($curl);
        $estado = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        $error = curl_error($curl);
        curl_close($curl);

        if (!is_string($respuesta)) {
            return new HttpResponse($estado, '', $error === '' ? 'Error de red.' : $error);
        }

        return new HttpResponse($estado, $respuesta, $error === '' ? null : $error);
    }
}
