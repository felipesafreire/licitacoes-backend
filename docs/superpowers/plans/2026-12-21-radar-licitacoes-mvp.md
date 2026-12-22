# Radar de Licitações MVP Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Monitorar o PNCP, classificar e pontuar oportunidades de software e apresentá-las em um painel com alertas.

**Architecture:** API Laravel em monólito modular (`app/Modules`) e frontend Next.js em repositório próprio, servidos na mesma origem por Nginx. Jobs em Redis fazem sincronização, classificação e alertas. Interfaces existem só em PNCP, IA e canais de alerta.

**Tech Stack:** PHP 8.4, Laravel 13, Sanctum 4, Pest 5, Larastan 3, PostgreSQL 17, Redis 7, Next.js 16, React 19, Tailwind 4, shadcn/ui, TanStack Query, Vitest, Playwright.

**Spec:** `docs/superpowers/specs/2026-12-21-radar-licitacoes-design.md` (decisões) e `briefing-original.md` (negócio). A primeira prevalece.

## Global Constraints

- Dois repositórios: `licitacoes-backend` (com Compose, Nginx e docs) e `licitacoes-frontend` (público no GitHub: nenhum segredo ou dado interno).
- Dados a partir de 2026-12-01. Fuso `America/Sao_Paulo`.
- Porte da empresa nunca filtra por padrão nem altera o score.
- Exigências: `sim`, `nao`, `nao_identificado`.
- Categorias: `desenvolvimento_sob_medida`, `site_portal_hospedagem`, `saas_aluguel`, `revenda_licenca`, `outros`.
- PNCP: 1 requisição a cada 2 s, global (medido), página 50 (contratos 500), 204 é vazio, 429 sem `Retry-After`.
- Testes nunca chamam PNCP, Anthropic ou Telegram reais. Produção nunca usa dados simulados.
- Modelo padrão `claude-haiku-5-5`. Sem chave, a classificação fica `pendente` e o painel informa.
- Nenhum deploy: `DEPLOY_ENABLED` ausente desliga a etapa.
- Teste antes do código; commit por tarefa; Pint, Larastan e Pest verdes antes do commit.

## Review Focus

- PNCP muda a página no meio da varredura: nenhum registro duplicado e a lacuna é coberta pela rodada de atualização (T5).
- Datas nulas ou prazo vencido em contratação "Divulgada": não aparece como aberta nem quebra a contagem regressiva (T6, T13).
- Objeto em maiúsculas, sem acento ou com quebras de linha: mesma classificação que o texto acentuado (T7).
- Texto da licitação com HTML ou instruções à IA: exibido como texto e sem alterar a saída (T8, T14).
- Falha do canal após envio parcial: nova tentativa não repete alerta já entregue (T11).

## API (prefixo `/api/v1`, JSON, datas ISO 8601)

- `POST auth/login {email,password}`, `POST auth/logout`, `GET auth/me`
- `GET dashboard`
- `GET contratacoes` com `q, categoria[], uf[], municipio[], modalidade[], situacao[], valor_min, valor_max, prazo_ate, score_min, abertas, exige_atestado, exige_prova_conceito, exige_visita, favoritas, interesse, descartadas, triagem, ordenar, direcao, page, per_page (<=100)`
- `GET contratacoes/{id}`, `GET contratacoes/{id}/historico`, `POST contratacoes/{id}/reclassificar`
- `PUT contratacoes/{id}/interesse {status: interessado|descartado|null}`, `PUT contratacoes/{id}/favorito {favorito}`
- `GET|POST contratacoes/{id}/anotacoes`, `DELETE anotacoes/{id}`
- `GET|PUT perfil-busca`, `GET municipios?q=`, `GET|POST atestados`, `PUT|DELETE atestados/{id}`
- `GET|PUT configuracoes/notificacoes`, `POST configuracoes/notificacoes/testar`, `GET|PUT configuracoes/ia`, `GET|PUT configuracoes/regras`
- `GET sincronizacoes`, `POST sincronizacoes`, `GET contratos`, `GET contratos/resumo`, `GET health` (público)
- Lista devolve `data, meta{current_page,last_page,per_page,total}`; erro devolve `message` e `errors`.

## Arquivos

- `app/Modules/Contratacoes`: modelos `Orgao, Contratacao, Item, Arquivo, ContratacaoAlteracao`; `Application/GravarContratacao`, `Application/BuscarContratacoes`.
- `app/Modules/Monitoramento`: `Domain/FontePncp` (interface), `Infrastructure/PncpHttpClient`, `Application/Jobs/{SincronizarPagina,EnriquecerContratacao}`, `Application/AgendarSincronizacao`, modelo `SyncLog`.
- `app/Modules/Classificacoes`: `Domain/{Categoria,Exigencia,FiltroDeterministico,ResultadoTriagem}`, `Domain/ClassificadorIA` (interface), `Infrastructure/AnthropicClassificador`, `Application/{ClassificarContratacao,ControleDeOrcamento}`.
- `app/Modules/PerfisDeBusca`: `PerfilBusca, Municipio, Avaliacao`; `Domain/CalculadoraDeScore`.
- `app/Modules/Empresas`, `app/Modules/Alertas` (`Domain/CanalDeAlerta`), `app/Modules/Contratos`.

### Task 1: Fundação do backend
- [ ] Laravel 13, Pest, Larastan nível 6, Pint; `docker-compose.yml` com `nginx:8080, api, worker, scheduler, postgres, redis, mailpit`; Dockerfile multi-stage sem root.
- [ ] Teste `GET /api/v1/health` responde 200 com `database` e `redis` iguais a `ok`, e 503 se um falhar.
- [ ] Commit `chore: bootstrap api`.

### Task 2: Autenticação
- [ ] Testes: login válido 200; senha errada 422; `auth/me` sem sessão 401; sexta tentativa em um minuto 429.
- [ ] `empresas`, `users.empresa_id`, `users.admin`; comando `radar:criar-admin {email}` pede a senha sem ecoar.

### Task 3: Esquema de dados
- [ ] Migrations das entidades da especificação, `numero_controle_pncp` único, `raw jsonb`, `hash_conteudo`, `busca tsvector` gerado com GIN, índices de prazo, situação e valor.
- [ ] Teste: inserir a mesma chave duas vezes falha; buscar `licitação` encontra `licitacao`.

### Task 4: Cliente PNCP
- [ ] `interface FontePncp { contratacoes(Consulta $c): PaginaPncp; contratos(Consulta $c): PaginaPncp; itens(ChaveCompra $k): array; arquivos(ChaveCompra $k): array; }`
- [ ] Testes com `Http::fake`: 204 vira página vazia; 429 e 503 lançam `PncpIndisponivel`; 400 lança `PncpRequisicaoInvalida` sem repetir; corpo inválido lança `PncpRespostaInvalida`.

### Task 5: Sincronização
- [ ] `SincronizarPagina(string $tipo, string $data, ?int $modalidade, int $pagina)`; grava checkpoint e enfileira a próxima página só após o commit.
- [ ] Testes: repetir a página não duplica; falha na página 3 retoma na 3; suspensão e novo prazo criam `contratacao_alteracoes`; mesmo hash não cria.
- [ ] `radar:carga-inicial {--desde=2026-12-01}` e agenda 06:00, 12:00, a cada 2 h e diária.

### Task 6: Situação aberta
- [ ] `Contratacao::scopeAbertas` exige situação 1 e encerramento futuro. Teste com prazo nulo, vencido, suspensa e futura.

### Task 7: Filtro determinístico
- [ ] `FiltroDeterministico::avaliar(string $texto): ResultadoTriagem{candidata, categoria, pontos, termos[]}`; normaliza caixa, acento e espaço.
- [ ] Conjunto rotulado em `tests/Fixtures/triagem.json` com objetos reais; exige cobertura de 95% das relevantes. "Sistema Único de Saúde", "registro de preços" e "manutenção de veículos" não passam.

### Task 8: Classificação por IA
- [ ] `interface ClassificadorIA { classificar(EntradaClassificacao $e): SaidaClassificacao; }`; todos os campos obrigatórios, enum em vez de união, score validado em PHP.
- [ ] Testes: evidência ausente no texto vira `nao_identificado`; JSON inválido registra erro; teto atingido mantém `pendente`; reprocessar cria nova versão; sem chave não há chamada HTTP.

### Task 9: Score
- [ ] `CalculadoraDeScore::calcular(...): Score{total, parcelas[]}`; pesos: software 35, região 15, valor 10, prazo 10, complexidade 10, exigências 10, presencial 5, atestados 5. Fórmula em `docs/architecture/score.md`.
- [ ] Testes: limites 0 e 100; exigência desconhecida vale metade; porte não altera; perfil novo recalcula.

### Task 10: API de consulta e ações
- [ ] Endpoints acima, Form Requests, Policies e Resources. Testes de cada filtro, isolamento entre empresas, 401, 403, 422 e contagem de queries constante. OpenAPI gerado em `docs/api/openapi.json`.

### Task 11: Alertas
- [ ] `interface CanalDeAlerta { enviar(Mensagem $m): void; }` com e-mail e Telegram; único `(empresa_id, contratacao_id, canal, tipo)`; resumo diário às 07:30 mesmo vazio.
- [ ] Testes: dois jobs concorrentes enviam uma vez; falha de um canal não repete o outro.

### Task 12: Contratos
- [ ] Sincroniza `/v1/contratos`, guarda os ligados a contratações candidatas ou aprovados no filtro; resumo por fornecedor, categoria e faixa de preço.

### Task 13: Fundação do frontend e painel
- [ ] Next 16, tokens próprios, shadcn, login, layout responsivo, dashboard. Testes de estados: carregando, vazio, erro, sem prazo.

### Task 14: Listagem, detalhe e configurações
- [ ] Filtros na URL, detalhe com ações, histórico, contratos e configurações. Testes de formulário e E2E: login, filtrar, abrir, marcar interesse, salvar perfil.

### Task 15: CI, produção e aceite
- [ ] Workflows por repositório, `docker-compose.prod.yml`, deploy desligado, rollback, backup e guia de instalação.
- [ ] Sincronização real limitada do PNCP, navegação com agent-browser, revisão final e `PROJECT_STATUS.md`.
