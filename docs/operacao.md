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

## Leitura dos editais

O serviço `leitor` baixa e lê os arquivos em uma fila própria, para um PDF pesado não atrasar alertas. A imagem já traz `pdftotext`, `tesseract` (OCR em português) e `catdoc`.

- As cópias ficam no volume `arquivos`. Cada arquivo tem no máximo 40 MB e cada licitação, 5 arquivos lidos. Reserve espaço e acompanhe com `docker system df -v`. Todo domingo são apagadas as cópias de licitações encerradas há mais de 180 dias, exceto as que têm participação.
- O texto lido fica no banco e entra no backup. **As cópias dos editais não entram**; elas podem ser baixadas de novo do PNCP enquanto estiverem publicadas.
- Baixar arquivos usa a mesma trava de uma chamada por vez ao PNCP. Durante a carga inicial a leitura anda devagar: cerca de 2 arquivos por minuto.
- Depois de mudar as regras de leitura no código, rode `radar:ler-editais --limite=5000 --refazer`.

## Vender o acesso

Tudo nasce desligado. Para ligar:

1. **Termos.** Publique em uma página sua os termos de uso e a política de privacidade.
2. **Pagamento (opcional).** Crie a conta no Asaas e gere a chave. No `.env`, preencha `ASAAS_API_KEY`, `ASAAS_API_URL=https://api.asaas.com/v3` e `ASAAS_WEBHOOK_TOKEN` (32 a 255 caracteres; `openssl rand -hex 32` serve). Depois, `radar up -d --force-recreate api worker scheduler`.
3. **Aviso do Asaas.** Cadastre no painel deles um webhook para `https://<seu domínio>/api/v1/webhooks/asaas`, com o mesmo token, versão 3 da API, envio sequencial e todos os eventos de cobrança (`PAYMENT_*`).
4. **Planos e cadastro.** Em Ajustes > Planos, crie os planos, informe o endereço dos termos e abra o cadastro.

Antes de abrir ao público, faça uma assinatura completa no ambiente de testes deles (`https://api-sandbox.asaas.com/v3`, com chave própria): o código só foi exercitado com respostas simuladas.

- Sem a chave, os clientes combinam o pagamento com você: defina plano e prazo em Ajustes > Empresas.
- Se o Asaas falhar 15 entregas seguidas, ele pausa a fila de avisos e é preciso reativá-la no painel deles. Enquanto isso, a conferência das 06:30 recupera os pagamentos.
- Desativar uma empresa cancela a assinatura dela antes. Estorno ou contestação no cartão corta o acesso.
- Nota fiscal não é emitida pelo radar.

## Empresas e acessos

| Papel | Pode |
|---|---|
| Usuário | Consultar, marcar interesse, anotar, montar propostas |
| Administrador | Também mudar o perfil, os alertas, os documentos e a equipe da empresa |
| Operador | Também mexer no que vale para todos: IA, palavras-chave, coleta, empresas e planos. Só o comando `radar:criar-admin` cria um |

Desativar uma pessoa ou empresa encerra as sessões abertas na requisição seguinte.

## Voltar, salvar e restaurar

```bash
./release.sh rollback     # volta para a versão anterior
./release.sh backup       # cria o .dump do banco e o .tar.gz dos documentos das empresas; apaga os com mais de 14 dias
```

Backup diário no `crontab`: `0 2 * * * /opt/radar/release.sh backup`. Copie a pasta `backups` para fora do servidor; ela fica no mesmo disco do banco.

O segundo arquivo, `radar-<data>-empresas.tar.gz`, traz os documentos e atestados enviados pelas empresas.

Restaurar **apaga os dados atuais** e coloca os do arquivo. Use os dois da mesma data:

```bash
radar stop api worker leitor scheduler
radar exec -T postgres pg_restore -U radar -d radar --clean --if-exists < backups/radar-<data>.dump
radar run --rm -T --no-deps api tar -C storage/app/private -xzf - < backups/radar-<data>-empresas.tar.gz
radar up -d
```

## Acompanhar

- `GET /api/v1/health` responde 200 com banco e Redis no ar, 503 se um deles cair.
- O painel mostra processamento, leitura de editais, agendador, fila, varreduras com falha e situação da IA.
- `radar logs -f worker` mostra cada tarefa.
