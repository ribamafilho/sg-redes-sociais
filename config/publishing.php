<?php

return [
    // Pasta pública onde ficam as mídias enviadas (a Meta baixa daqui).
    'media_path' => env('PUBLISHING_MEDIA_PATH', public_path('midia')),
    'media_url_path' => 'midia',

    // Vídeos começam a ser enviados à Meta alguns minutos antes do horário,
    // porque a Meta precisa processar o vídeo antes da publicação.
    'video_lead_minutes' => (int) env('PUBLISHING_VIDEO_LEAD_MINUTES', 20),

    // Depois desse tempo processando, a publicação é marcada como falha.
    'processing_timeout_minutes' => 120,

    // Tentativas antes de desistir quando a Meta devolve erro.
    'max_attempts' => 3,

    // Apaga do servidor as mídias de publicações concluídas há mais de N dias.
    'keep_media_days' => 7,
];
