# Operação em servidor

> O deploy pelo GitHub está desligado e nunca foi executado em um servidor real. O mesmo `release.sh` foi ensaiado em uma máquina local: primeira subida, troca de versão, versão quebrada com volta automática, backup e restauração.

## Preparar o servidor (uma vez)

1. Instale Docker com Compose 2.30 ou mais novo e crie a pasta, por exemplo `/opt/radar`, de um usuário que possa usar o Docker.
2. Crie `/opt/radar/.env` a partir do `.env.example`, com permissão 600, mudando:

   ```
   APP_ENV=production
   APP_DEBUG=false
   APP_URL=https://radar.suaempresa.com.br
   APP_KEY=            # docker run --rm <imagem da api> php artisan key:generate --show
   SESSION_SECURE_COOKIE=true
   SANCTUM_STATEFUL_DOMAINS=radar.suaempresa.com.br
   DB_PASSWORD=        # senha longa e única
   MAIL_...            # servidor SMTP real
   API_IMAGE=ghcr.io/<conta>/licitacoes-backend
   FRONTEND_IMAGE=ghcr.io/<conta>/licitacoes-frontend
   ```
3. Entre no registro de imagens: `docker login ghcr.io`, com um token que só tenha `read:packages`.
4. Aponte o proxy HTTPS do servidor (Caddy, nginx ou Traefik) para `127.0.0.1:8080`, repassando `Host`, `X-Forwarded-For` e `X-Forwarded-Proto`. A aplicação não fica exposta sem ele.

## Ligar o deploy pelo GitHub

Em cada um dos dois repositórios:

| Tipo | Nome | Valor |
|---|---|---|
| Secret | `SSH_HOST`, `SSH_USER`, `SSH_PRIVATE_KEY` | Acesso ao servidor, com chave só para isso |
| Secret | `SSH_KNOWN_HOSTS` | Saída de `ssh-keyscan <servidor>`, conferida |
| Variável | `DEPLOY_PATH` | `/opt/radar` |
| Variável | `DEPLOY_ENABLED` | `true` |

Crie também o ambiente `production` e exija aprovação nele. A primeira publicação deve ser a do backend: ela envia os arquivos de infraestrutura. O sistema sobe quando as duas partes tiverem versão.

Depois da primeira subida:

```bash
cd /opt/radar
alias radar='docker compose --env-file .env --env-file .versoes -f docker-compose.prod.yml'
radar exec api php artisan radar:criar-admin voce@empresa.com --empresa="Sua empresa"
radar exec api php artisan radar:carga-inicial
```

## O que cada publicação faz

Backup do banco, download das imagens, migração, troca dos containers e checagem de saúde (API, banco e Redis). Se algo falhar, volta para a versão anterior. A volta troca o código, não o banco: uma migração precisa funcionar também com o código anterior. Para remover uma coluna, publique primeiro o código que não a usa.

## Voltar, salvar e restaurar

```bash
./release.sh rollback     # volta para a versão anterior
./release.sh backup       # cria backups/radar-<data>.dump; apaga os com mais de 14 dias
```

Backup diário no `crontab`: `0 2 * * * /opt/radar/release.sh backup`. Copie a pasta `backups` para fora do servidor; ela fica no mesmo disco do banco.

Restaurar **apaga os dados atuais** e coloca os do arquivo:

```bash
radar stop api worker scheduler
radar exec -T postgres pg_restore -U radar -d radar --clean --if-exists < backups/radar-<data>.dump
radar up -d
```

## Acompanhar

- `GET /api/v1/health` responde 200 com banco e Redis no ar, 503 se um deles cair.
- O painel mostra processamento, agendador, fila, varreduras com falha e situação da IA.
- `radar logs -f worker` mostra cada tarefa.
