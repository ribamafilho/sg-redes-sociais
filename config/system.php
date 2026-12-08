<?php

return [
    // E-mail que recebe alertas (precisa do envio de e-mail configurado em MAIL_*).
    'alert_email' => env('ALERT_EMAIL'),
    // Dias de backup guardados no servidor.
    'backup_days' => (int) env('BACKUP_DAYS', 7),
];
