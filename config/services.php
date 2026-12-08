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
        // ARN del tema SNS autorizado (varios separados por coma). Sin el, el webhook rechaza todo.
        'topic_arn' => Env::get('SES_SNS_TOPIC_ARN'),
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

    /**
     * Lectura de los E-14 con Claude (Fase D). Apagada por omision: sin
     * ANTHROPIC_E14_HABILITADA=true no se encola nada ni se gasta un centavo.
     */
    'anthropic' => [
        'api_key' => Env::get('ANTHROPIC_API_KEY'),
        'modelo_e14' => Env::get('ANTHROPIC_MODELO_E14', \App\Services\ProveedorIaService::MODELO_DEFECTO),
        'e14_esfuerzo' => Env::get('ANTHROPIC_E14_ESFUERZO', 'high'),
        // Fase D3: imagen enviada (lado largo en px y calidad JPEG) y relectura
        // (segunda llamada con esfuerzo alto cuando la lectura no cuadra).
        'e14_lado_maximo' => (int) Env::get('ANTHROPIC_E14_LADO_MAXIMO', 2600),
        'e14_calidad_jpeg' => (int) Env::get('ANTHROPIC_E14_CALIDAD_JPEG', 92),
        // Mosaico: ademas de la vista completa, franjas horizontales a resolucion nativa
        // (la API reduce a ~1568 px y los digitos de un acta alta llegan diminutos).
        'e14_mosaico' => filter_var(Env::get('ANTHROPIC_E14_MOSAICO', true), FILTER_VALIDATE_BOOLEAN),
        'e14_relectura' => filter_var(Env::get('ANTHROPIC_E14_RELECTURA', true), FILTER_VALIDATE_BOOLEAN),
        'e14_habilitada' => filter_var(Env::get('ANTHROPIC_E14_HABILITADA', false), FILTER_VALIDATE_BOOLEAN),
        // Tope diario de gasto en USD. 0 o vacio = sin tope.
        'e14_presupuesto_usd_dia' => (float) Env::get('ANTHROPIC_E14_PRESUPUESTO_USD_DIA', 0),
        // 'claude' (real) o 'fake' (respuestas programadas, solo pruebas).
        'e14_lector' => Env::get('ANTHROPIC_E14_LECTOR', 'claude'),
        // Respaldo automatico del servidor ante rechazos (beta server-side-fallback).
        'e14_fallback' => filter_var(Env::get('ANTHROPIC_E14_FALLBACK', true), FILTER_VALIDATE_BOOLEAN),
        // Precios en USD por millon de tokens (Opus 5.5: 4 entrada, 20 salida).
        'precio_entrada_mtok' => (float) Env::get('ANTHROPIC_PRECIO_ENTRADA_MTOK', 4),
        'precio_salida_mtok' => (float) Env::get('ANTHROPIC_PRECIO_SALIDA_MTOK', 20),
        // Segundos maximos de espera por respuesta.
        'timeout' => (float) Env::get('ANTHROPIC_TIMEOUT', 240),
    ],
];
