<?php

declare(strict_types=1);

use App\Core\Env;

/**
 * Credenciales de servicios externos de comunicacion y mapas.
 *
 * Ninguna tiene valor por omision: si falta la credencial, el servicio
 * correspondiente se desactiva y lo registra, en lugar de intentar enviar
 * con datos vacios.
 */
return [
    'twilio' => [
        'account_sid' => Env::get('TWILIO_ACCOUNT_SID'),
        'auth_token' => Env::get('TWILIO_AUTH_TOKEN'),
        'from' => Env::get('TWILIO_FROM_NUMBER'),
        'status_callback' => Env::get('TWILIO_STATUS_CALLBACK'),
    ],

    'ses' => [
        'key' => Env::get('AWS_ACCESS_KEY_ID'),
        'secret' => Env::get('AWS_SECRET_ACCESS_KEY'),
        'region' => Env::get('AWS_DEFAULT_REGION', 'us-east-1'),
        'from_email' => Env::get('SES_FROM_EMAIL'),
        'from_name' => Env::get('SES_FROM_NAME', 'Plataforma Electoral'),
    ],

    'whatsapp' => [
        'phone_number_id' => Env::get('WHATSAPP_PHONE_NUMBER_ID'),
        'access_token' => Env::get('WHATSAPP_ACCESS_TOKEN'),
        // Token que Meta envia en la verificacion del webhook (hub.verify_token).
        'verify_token' => Env::get('WHATSAPP_VERIFY_TOKEN'),
        // Secreto de la app de Meta: firma X-Hub-Signature-256 del webhook.
        'app_secret' => Env::get('WHATSAPP_APP_SECRET'),
        'api_version' => Env::get('WHATSAPP_API_VERSION', 'v21.0'),
    ],

    'google_maps' => [
        'api_key' => Env::get('GOOGLE_MAPS_API_KEY'),
    ],
];
