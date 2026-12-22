<?php

return [
    'data_inicial' => env('RADAR_DATA_INICIAL', '2026-12-01'),
    'pncp' => [
        'consulta_url' => env('PNCP_CONSULTA_URL', 'https://pncp.gov.br/api/consulta'),
        'api_url' => env('PNCP_API_URL', 'https://pncp.gov.br/api/pncp'),
        'intervalo_segundos' => (int) env('PNCP_INTERVALO_SEGUNDOS', 2),
        'timeout' => (int) env('PNCP_TIMEOUT', 45),
        'pausa_429' => 30,
        // Tabela de domínio do PNCP, sem leilões (1 e 13).
        'modalidades' => [2, 3, 4, 5, 6, 7, 8, 9, 10, 11, 12],
    ],
    'ia' => [
        'chave' => env('ANTHROPIC_API_KEY'),
        'modelo' => env('ANTHROPIC_MODEL', 'claude-haiku-5-5'),
        'limite_diario_usd' => (float) env('IA_LIMITE_DIARIO_USD', 1),
        'limite_mensal_usd' => (float) env('IA_LIMITE_MENSAL_USD', 20),
        // USD por milhão de tokens [entrada, saída], para prompts de até 100 mil tokens.
        'precos' => [
            'claude-haiku-5-5' => [0.10, 0.50],
            'claude-sonnet-5-6' => [2.0, 10.0],
            'claude-opus-5-6' => [4.0, 20.0],
        ],
    ],
    'telegram' => ['token' => env('TELEGRAM_BOT_TOKEN')],
];
