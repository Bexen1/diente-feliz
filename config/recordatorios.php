<?php

return [
    'correo_activo' => env('CITAS_CORREO_ACTIVO', false),
    'automaticos' => env('CITAS_RECORDATORIOS_AUTOMATICOS', false),
    'whatsapp' => [
        'activo' => env('CITAS_WHATSAPP_ACTIVO', false),
        'version' => env('WHATSAPP_API_VERSION'),
        'telefono_id' => env('WHATSAPP_TELEFONO_ID'),
        'token' => env('WHATSAPP_TOKEN'),
        'plantilla' => env('WHATSAPP_PLANTILLA_CITA'),
        'idioma' => env('WHATSAPP_IDIOMA', 'es'),
        'secreto_app' => env('WHATSAPP_SECRETO_APP'),
        'verificar_token' => env('WHATSAPP_VERIFICAR_TOKEN'),
    ],
];
