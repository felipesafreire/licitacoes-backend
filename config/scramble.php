<?php

return [
    'api_path' => 'api/v1',
    'info' => [
        'version' => '1.0.0',
        'description' => 'API do Radar de Licitações. Autenticação por sessão (Laravel Sanctum): busque /sanctum/csrf-cookie, envie o cookie XSRF-TOKEN no cabeçalho X-XSRF-TOKEN e faça POST em /auth/login.',
    ],
];
