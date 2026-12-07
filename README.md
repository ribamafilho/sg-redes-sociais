# SG Redes Sociais

Sistema de gestão do Instagram da SG, usando **somente a API oficial da Meta** (Instagram Graph API).
Nada de robô logando na conta ou raspagem de dados, para não colocar o perfil em risco.

Feito em **Laravel 13 (PHP 8.3+) + MySQL**, pensado para a hospedagem compartilhada da KingHost:
não precisa de nenhum processo rodando o tempo todo, só do cron.

## O que já funciona

| Módulo | O que faz |
|---|---|
| **Contas** (`app/Modules/Accounts`) | Conecta a conta profissional do Instagram pelo Facebook Login for Business. O token fica criptografado no banco. |
| **Insights** (`app/Modules/Insights`) | Coleta métricas da conta (alcance, views, interações, curtidas, comentários, compartilhamentos, salvamentos, seguidores), de cada post/reel e de cada story, e mostra tudo num painel. |

A coleta roda sozinha:
- **de hora em hora**: stories (a Meta só guarda as métricas de story por 24h) e posts da última semana;
- **todo dia às 04:30**: métricas da conta dos últimos 3 dias (a Meta pode atrasar até 48h) e posts dos últimos 90 dias.

## Estrutura

```
app/Support/Meta/GraphClient.php   cliente único da Graph API (versão, erros, limites de uso)
app/Modules/<Modulo>/              cada funcionalidade é um módulo independente:
    <Modulo>ServiceProvider.php    registra rotas, migrations, views, comandos e agendamentos
    Models/ Services/ Http/ Console/ database/migrations/ resources/views/
bootstrap/providers.php            lista de módulos ativos
```

Para criar uma funcionalidade nova (publicação, agendamento, respostas automáticas etc.), crie
`app/Modules/<Nome>` seguindo o mesmo padrão e registre o ServiceProvider em `bootstrap/providers.php`.

## 1. Criar o app na Meta

1. Em [developers.facebook.com](https://developers.facebook.com/apps), crie um app do tipo **Empresa** (Business).
2. Adicione o produto **Facebook Login for Business** e, em *Configurações*, cadastre a URL de redirecionamento:
   `https://SEU-SUBDOMINIO/contas/callback`
3. Adicione o produto **Instagram** (API com login do Facebook).
4. Permissões usadas nesta etapa: `instagram_basic`, `instagram_manage_insights`, `pages_show_list`,
   `pages_read_engagement`, `business_management`.
5. Como o sistema é usado só na conta da SG, basta que você seja **administrador do app**: o acesso padrão funciona sem App Review.
6. Copie o **ID do app** e a **Chave secreta** para o `.env` (`META_APP_ID` e `META_APP_SECRET`).

A conta do Instagram precisa ser **Profissional** (Empresa ou Criador) e estar **vinculada a uma Página do Facebook**.

## 2. Instalar na KingHost

Pré-requisitos do plano: PHP 8.3 ou mais novo no domínio, MySQL, SSH e CronJob (todos disponíveis no Plano de Hospedagem III).

1. No painel, crie um **subdomínio** (ex.: `app.sgprotecaoveicular.com.br`), ative o **SSL** e escolha **PHP 8.3+** para ele.
2. Crie um banco **MySQL** e anote host, banco, usuário e senha.
3. Pelo SSH, envie o código (via *Publicação via Git* ou `git clone`) para uma pasta **fora** da pasta pública, por exemplo `~/sg-redes-sociais`.
4. Aponte a pasta pública do subdomínio para `~/sg-redes-sociais/public`. Se o painel não permitir escolher a pasta,
   apague a pasta do subdomínio e crie um link: `ln -s ~/sg-redes-sociais/public ~/apps/app.sgprotecaoveicular.com.br`
   (o caminho exato da pasta do subdomínio aparece no painel da KingHost).
5. Dentro de `~/sg-redes-sociais`:
   ```bash
   composer install --no-dev --optimize-autoloader
   cp .env.example .env        # preencha APP_URL, DB_* e META_*
   php artisan key:generate
   php artisan migrate --force
   php artisan app:create-admin seu-email@exemplo.com   # pede a senha
   php artisan config:cache && php artisan route:cache && php artisan view:cache
   ```
   Se o `composer` não existir no SSH, rode `composer install --no-dev` no seu computador e envie a pasta `vendor` junto.
6. No painel **CronJob**, crie uma tarefa **a cada minuto**:
   ```
   cd ~/sg-redes-sociais && php artisan schedule:run >> /dev/null 2>&1
   ```
   Se o intervalo mínimo do plano for maior que 1 minuto, use o menor disponível; os horários da coleta continuam funcionando.
   Se `php` no cron for uma versão antiga, use o caminho completo do PHP 8.3 informado pela KingHost.
7. Acesse o subdomínio, entre com o usuário criado, vá em **Contas > Conectar conta** e autorize na Meta.
   Depois clique em **Atualizar agora** no painel de Insights para a primeira coleta.

## Desenvolvimento

```bash
composer install
cp .env.example .env && php artisan key:generate
# para testar localmente com SQLite: DB_CONNECTION=sqlite e apague as linhas DB_HOST..DB_PASSWORD
php artisan migrate
php artisan app:create-admin voce@exemplo.com
php artisan serve
php artisan test
```

Comandos úteis:
- `php artisan instagram:sync-insights` — coleta agora (opções `--account=@usuario`, `--account-days=3`, `--media-days=7`)
- `php artisan schedule:list` — mostra os agendamentos

## Limites da API que o sistema respeita

- Métricas de story só existem nas primeiras 24h e não aparecem se tiverem menos de 5 visualizações.
- A Meta pode levar até 48h para consolidar números e devolve vazio (não zero) quando não há dado.
- `impressions` foi descontinuada; o sistema usa `views` e `reach`.
- Erros de limite de uso param a coleta sem desativar a conta; token expirado ou revogado marca a conta como “Reconectar”.
