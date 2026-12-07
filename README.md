# SG Redes Sociais

Sistema de gestão do Instagram da SG, usando **somente a API oficial da Meta** (Instagram Graph API).
Nada de robô logando na conta ou raspagem de dados, para não colocar o perfil em risco.

Feito em **Laravel 12 (PHP 8.2) + MySQL**, pensado para a hospedagem compartilhada da KingHost:
não precisa de nenhum processo rodando o tempo todo, só do cron.

## O que já funciona

| Módulo | O que faz |
|---|---|
| **Contas** (`app/Modules/Accounts`) | Conecta a conta profissional do Instagram pelo Facebook Login for Business. O token fica criptografado no banco. |
| **Publicações** (`app/Modules/Publishing`) | Post, carrossel, reel e story, agendados ou na hora. Listas prontas de perfis para marcar (menções em stories e marcações em fotos). As mídias ficam em `public/midia` e são apagadas 7 dias depois de publicadas. |
| **Insights** (`app/Modules/Insights`) | Coleta métricas da conta (alcance, views, interações, curtidas, comentários, compartilhamentos, salvamentos, seguidores), de cada post/reel e de cada story, e mostra tudo num painel. |

A coleta roda sozinha, pelo endereço `/cron` (veja o passo 6 da instalação):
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
4. Permissões usadas: `instagram_basic`, `instagram_manage_insights`, `instagram_content_publish`, `pages_show_list`,
   `pages_read_engagement`, `business_management`.
5. Como o sistema é usado só na conta da SG, basta que você seja **administrador do app**: o acesso padrão funciona sem App Review.
6. Copie o **ID do app** e a **Chave secreta** para o `.env` (`META_APP_ID` e `META_APP_SECRET`).

A conta do Instagram precisa ser **Profissional** (Empresa ou Criador) e estar **vinculada a uma Página do Facebook**.

## 2. Instalar na KingHost

Testado para o Plano de Hospedagem III (PHP 8.2, MySQL, SSH, CronJob). Os comandos abaixo rodam no SSH.

1. No painel: crie o subdomínio `app`, ative o SSL, escolha **PHP 8.2** para ele e crie um banco MySQL.
2. Crie uma chave de acesso do servidor ao GitHub (só leitura):
   ```bash
   ssh-keygen -t ed25519 -f ~/.ssh/github_sg -N "" -C "kinghost-sg"
   cat ~/.ssh/github_sg.pub
   ```
   Copie a linha que aparecer e cadastre no GitHub em *Settings > Deploy keys > Add deploy key* do repositório
   (deixe **Allow write access** desmarcado).
3. Baixe o código e instale as bibliotecas:
   ```bash
   cd ~
   GIT_SSH_COMMAND="ssh -i ~/.ssh/github_sg -o StrictHostKeyChecking=accept-new" \
     git clone git@github.com:ribamafilho/sg-redes-sociais.git
   cd ~/sg-redes-sociais
   git config core.sshCommand "ssh -i ~/.ssh/github_sg"
   curl -sS https://getcomposer.org/installer | php -- --install-dir=$HOME --filename=composer.phar
   php ~/composer.phar install --no-dev --optimize-autoloader
   ```
4. Rode a instalação guiada. Ela pergunta os dados do MySQL e do app da Meta, cria as tabelas e o usuário do painel:
   ```bash
   php artisan app:install
   php artisan config:cache && php artisan route:cache && php artisan view:cache
   ```
5. Aponte o subdomínio para a pasta `public` do sistema (a pasta original fica guardada como `app.original`):
   ```bash
   mv ~/www/app ~/www/app.original
   ln -s ~/sg-redes-sociais/public ~/www/app
   ```
6. Agendamento. A KingHost não libera `crontab` no SSH; o CronJob do painel chama um **endereço**:
   - Grave no sistema o valor do cabeçalho **X-Cron-Auth** que aparece na tela de CronJob da KingHost:
     `php artisan app:cron-token VALOR_DO_X_CRON_AUTH && php artisan config:cache`
   - No CronJob, cadastre o endereço `https://app.sgprotecaoveicular.com.br/cron` para rodar **a cada 5 minutos**
     (ou no menor intervalo disponível).
   - Alternativa grátis: um serviço externo como o cron-job.org chamando o mesmo endereço com o cabeçalho
     `X-Cron-Auth` (gere uma senha própria com `php artisan app:cron-token`).
   - Ver quando cada tarefa rodou: `php artisan app:cron --status`.
7. Acesse o subdomínio, entre com o usuário criado, vá em **Contas > Conectar conta** e autorize na Meta.
   Depois clique em **Atualizar agora** no painel de Insights.

### Atualizar para uma versão nova

```bash
cd ~/sg-redes-sociais
git pull
php ~/composer.phar install --no-dev --optimize-autoloader
php artisan migrate --force
php artisan config:cache && php artisan route:cache && php artisan view:cache
```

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
- `php artisan app:install` — instalação guiada (gera o .env, cria tabelas e usuário)

## Limites da API que o sistema respeita

Publicação:
- Imagens só em JPEG (o sistema converte PNG e WebP). No feed, proporção de 4:5 a 1,91:1.
- Carrossel de 2 a 10 itens; até 20 perfis marcados por publicação; até 30 hashtags e 20 @ na legenda.
- Reels não aceitam marcação de perfis pela API (mencione com @ na legenda). Stories não aceitam figurinhas (enquete, link, local).
- Vídeos começam a ser enviados 20 minutos antes do horário, porque a Meta processa o vídeo antes de publicar.
- Limite da Meta: 100 publicações por API a cada 24 horas.

Insights:

- Métricas de story só existem nas primeiras 24h e não aparecem se tiverem menos de 5 visualizações.
- A Meta pode levar até 48h para consolidar números e devolve vazio (não zero) quando não há dado.
- `impressions` foi descontinuada; o sistema usa `views` e `reach`.
- Erros de limite de uso param a coleta sem desativar a conta; token expirado ou revogado marca a conta como “Reconectar”.
