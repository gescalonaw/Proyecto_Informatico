<?php

/** Parámetros del POS Multisede que el SRS fija como configurables. */
return [
    // RF-1 / RNF-S-1: la dueña debe usar MFA (TOTP). Con false, el MFA queda opcional (útil en desarrollo).
    'mfa_obligatorio' => (bool) env('POS_MFA_OBLIGATORIO', true),

    // RF-1: tras 5 intentos fallidos, bloqueo de 15 minutos.
    'intentos_login' => 5,
    'bloqueo_minutos' => 15,

    // §5.3: versión de los términos y la política de privacidad que se acepta al registrar un negocio.
    'terminos_version' => '1.0',

    // RB-9: límites del plan inicial de un negocio nuevo.
    'plan_inicial' => ['max_sedes' => 3, 'max_usuarios' => 8],
];
