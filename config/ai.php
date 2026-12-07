<?php

return [
    // Chave da API da Anthropic (Claude). Fica só no .env do servidor.
    'anthropic_key' => env('ANTHROPIC_API_KEY'),
    'model' => env('AI_MODEL', 'claude-opus-5-5'),
    // low | medium | high | xhigh | max. Ideias e roteiros: "high" dá respostas mais criativas.
    'effort' => env('AI_EFFORT', 'high'),
    // Segundos de espera por resposta (a geração de roteiros pode levar alguns minutos).
    'timeout' => (int) env('AI_TIMEOUT', 240),
];
