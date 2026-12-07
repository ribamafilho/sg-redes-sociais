# SG Redes Sociais

- Laravel 12, PHP 8.2 (a KingHost só tem até 8.2; `config.platform.php` no composer.json trava isso), MySQL em produção (KingHost compartilhada, 4 processos de 128 MB). Não use processos permanentes (queue:work, websockets, Node): tudo roda via `schedule:run` no cron.
- Usar somente a API oficial da Meta. Nunca scraping, login automatizado ou endpoints não oficiais.
- Toda chamada à Meta passa por `App\Support\Meta\GraphClient`.
- Cada funcionalidade é um módulo em `app/Modules/<Nome>` com ServiceProvider próprio, registrado em `bootstrap/providers.php`.
- Interface e textos em português do Brasil.
- Testes: `php artisan test` (SQLite em memória, Graph API simulada com `Http::fake`).
