<?php

return [
    /*
    | Credenciais do app criado em developers.facebook.com.
    | Login: Facebook Login for Business.
    */
    'app_id' => env('META_APP_ID'),
    'app_secret' => env('META_APP_SECRET'),

    // Opcional: ID de configuração do Facebook Login for Business.
    // Se preenchido, substitui a lista de "scopes" abaixo no login.
    'config_id' => env('META_CONFIG_ID'),

    'graph_version' => env('META_GRAPH_VERSION', 'v26.0'),
    'graph_url' => env('META_GRAPH_URL', 'https://graph.facebook.com'),
    'dialog_url' => env('META_DIALOG_URL', 'https://www.facebook.com'),

    'scopes' => [
        'instagram_basic',
        'instagram_manage_insights',
        'instagram_content_publish',
        'pages_show_list',
        'pages_read_engagement',
        'business_management',
        // Automações: comentários e Direct.
        'instagram_manage_comments',
        'instagram_manage_messages',
        'pages_manage_metadata',
        'pages_messaging',
    ],

    // Tempo máximo de cada chamada à Graph API (segundos).
    'timeout' => (int) env('META_TIMEOUT', 20),
];
