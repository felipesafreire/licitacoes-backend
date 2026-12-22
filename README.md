# Radar de Licitações: API

Monitora o Portal Nacional de Contratações Públicas (PNCP), separa licitações de desenvolvimento de software, dá uma nota de 0 a 100 conforme o perfil da empresa e avisa por e-mail. Lê os editais, aponta exigências com página e trecho e monta a proposta em PDF, com declarações e documentos em um pacote, e a acompanha com um checklist. Pode atender várias empresas, com cadastro público, período de teste e assinatura mensal.

Laravel 13, PHP 8.4, PostgreSQL 17 e Redis 7. A interface fica no repositório `licitacoes-frontend`.

## Rodar no computador

Precisa de Docker com Compose e dos dois repositórios lado a lado na mesma pasta.

```bash
cp .env.example .env            # defina DB_PASSWORD
docker compose build
docker compose run --rm api composer install
docker compose run --rm api php artisan key:generate
docker compose up -d
docker compose exec api php artisan migrate --seed
docker compose exec api php artisan radar:criar-admin voce@empresa.com --empresa="Sua empresa"
docker compose exec api php artisan radar:carga-inicial
```

Abra http://localhost:8080. E-mails enviados aparecem em http://localhost:8025. Para usar outra porta, mude `APP_PORT`, `APP_URL` e `SANCTUM_STATEFUL_DOMAINS` juntos.

A carga inicial começa em `RADAR_DATA_INICIAL` (01/12/2026). O PNCP aceita cerca de uma consulta a cada 2 segundos, então um mês leva cerca de duas horas. Ela roda em segundo plano e continua de onde parou.

## Verificar

```bash
docker compose exec -T postgres createdb -U radar radar_test   # só na primeira vez
docker compose exec api composer lint
docker compose exec api composer analyse
docker compose exec api composer test
docker compose exec api composer openapi    # atualiza docs/api/openapi.json
```

Os testes se recusam a rodar em um banco cujo nome não comece com `radar_test`.

## Comandos

| Comando | O que faz |
|---|---|
| `radar:carga-inicial [--desde=AAAA-MM-DD]` | Busca tudo desde a data inicial |
| `radar:sincronizar publicacao\|atualizacao\|proposta\|contrato [--dias=1]` | Agenda uma varredura |
| `radar:retomar` | Retoma varreduras paradas |
| `radar:classificar-pendentes` | Envia à IA o que ainda não foi analisado |
| `radar:ler-editais [--limite=100] [--refazer]` | Lê os editais abertos que faltam. Com `--refazer`, reaplica as regras ao que já foi lido |
| `radar:conferir-assinaturas` | Busca pagamentos cujo aviso se perdeu e avisa quem perde o acesso em 3 dias |
| `radar:lembretes` | Avisa sobre propostas, itens e documentos perto do prazo |
| `radar:limpar-arquivos` | Apaga cópias de editais encerrados há mais de `EDITAIS_DIAS_GUARDAR` dias |
| `radar:resumo-diario` | Envia o resumo do dia |
| `radar:criar-admin <email>` | Cria a empresa e quem opera a instalação. Outras pessoas e empresas são criadas em Ajustes |

## Documentação

- [Instalação em servidor, backup e rollback](docs/operacao.md)
- [Como a nota é calculada](docs/architecture/score.md)
- [Arquitetura e fluxo dos dados](docs/architecture/visao-geral.md)
- [Decisões](docs/decisions)
- [API (OpenAPI)](docs/api/openapi.json)
- [Situação do projeto](docs/PROJECT_STATUS.md) e [backlog](docs/backlog.md)
