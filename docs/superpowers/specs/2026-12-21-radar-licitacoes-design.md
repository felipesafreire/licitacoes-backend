# Radar de Licitações: planejamento da Fase 0

Base: seu prompt, o briefing `Downloads/radar-licitacoes-spec.md` e testes ao vivo na API do PNCP. Nada foi implementado.

## Decisões aprovadas em 21/12/2026

1. **Dois repositórios:** `licitacoes-backend` (API Laravel, com o Compose e a infraestrutura) e `licitacoes-frontend` (Next.js/React). Cada um tem sua CI; o contrato OpenAPI é publicado pelo backend.
2. **Git:** commits e push autorizados nos dois repositórios. Deploy em produção continua proibido.
3. **Credenciais:** não serão fornecidas. IA e Telegram são validados só com respostas simuladas.
4. **Carga inicial:** de 01/12/2026 em diante, não 12 meses.
5. **Porte:** serve qualquer tipo de empresa. ME/EPP é informação exibida, sem filtro padrão nem efeito no score.

## O que medi no PNCP

- 16/12/2026 teve 4.575 publicações nas modalidades 1 a 9 (2.367 dispensas, 1.157 pregões eletrônicos, 864 inexigibilidades). As modalidades 10 a 13 não foram medidas por causa do 429.
- Após cerca de 20 chamadas rápidas veio HTTP 429, **sem `Retry-After`**. A API voltou depois de uns 30 s de espera.
- Consulta vazia devolve **204 sem corpo**. Página máxima: 50 em contratações, 500 em contratos.
- `publicacao` e `atualizacao` exigem modalidade; `proposta` não. Itens, arquivos e histórico ficam em outra base (`/api/pncp`).
- Em 300 objetos, uma versão aproximada das suas palavras-chave capturou 29%, quase tudo ruído ("manutenção", "sistema de registro de preços", "Sistema Único de Saúde"). Termos específicos capturaram 2%. A amostra é pequena.

## 1. Arquitetura

- Abordagens: (a) monólito modular Laravel com Next.js; (b) microsserviços; (c) Laravel convencional, sem módulos. **Escolho (a)**: atende ao DDD sem o custo operacional de (b) e sem misturar domínios como (c).
- PHP 8.4 (o Pest 5 exige), Laravel 13, Next.js 16, React 19, Tailwind 4, PostgreSQL e Redis. O PHP local é 8.1, então tudo roda em contêiner.
- Eloquent é a persistência. Interfaces só nas fronteiras externas: PNCP, IA e canais de alerta. Sem repositório genérico sobre Eloquent.
- Login com Sanctum por cookie, no mesmo domínio via Nginx. Sem cadastro público; o administrador nasce por comando.
- Para o SaaS futuro, perfis, notas, favoritos e atestados pertencem a uma `empresa`. Os dados do PNCP são globais.

## 2. Diretórios

- `licitacoes-backend/app/Modules/<Modulo>/{Domain,Application,Infrastructure,Http}`, criando só as camadas usadas; também `infrastructure/`, `docs/` e a CI da API.
- `licitacoes-frontend/{app,components,features,lib,tests}`, com Dockerfile, `docs/` e CI próprios.

## 3. Bounded contexts

- **Contratacoes**: contratações, órgãos, itens, arquivos e histórico de alterações.
- **Monitoramento**: cliente PNCP, sincronização, checkpoints e saúde dos serviços.
- **Classificacoes**: léxico, regras, IA, orçamento e versões de prompt.
- **PerfisDeBusca**: perfis, municípios, raio e score.
- **Empresas**: empresa, usuários, atestados, interesse, descarte, favoritos e notas.
- **Alertas**: e-mail, Telegram e resumo diário. **Contratos**: contratos, fornecedores e preços.

## 4. Modelo de dados

- Todas as entidades do briefing, mais `empresas`, `contratacao_alteracoes`, `avaliacoes` (score por perfil), `regras_classificacao`, `ia_uso` e `interesses`.
- `numero_controle_pncp` único, e também `cnpj + ano + sequencial`. JSON bruto em `jsonb`, com hash para detectar mudança.
- Exigências têm três estados: `sim`, `nao`, `nao_identificado`. O booleano do briefing esconderia o "não sei".
- `classificacoes` guarda histórico; a chave por contratação do briefing perderia o reprocessamento.
- Busca com `tsvector` português e GIN. Raio por Haversine com coordenadas dos municípios. Sem extensões.

## 5. Integração com o PNCP

- Um job por data, modalidade e página, com checkpoint em `sync_logs`; retoma da página que falhou.
- Limitador global no Redis, começando em 1 requisição por segundo, com timeout, backoff exponencial e jitter para 429 e 5xx.
- 06:00 e 12:00: publicações de ontem e hoje. A cada 2 h: atualizações. Diário: propostas abertas, para achar lacunas, e contratos.
- Upsert transacional. Mudança de prazo ou situação gera registro em `contratacao_alteracoes`.
- Itens e arquivos são buscados só para candidatas, para não fazer milhares de chamadas extras por dia.

## 6. Classificação e score

- Etapa 1: regras com peso e contexto, em banco e editáveis. Termos amplos só contam junto de termos de software.
- Limite da etapa 1: se só os itens citarem software, a contratação pode escapar. Mostro as descartadas em um filtro para auditoria.
- Etapa 2: `ClassificadorIA` como interface; modelo configurável, padrão `claude-haiku-5-5` (US$ 0,10 e US$ 0,50 por milhão de tokens) com saída estruturada.
- O servidor valida o JSON e exige trecho literal como evidência de cada exigência; sem trecho no texto, vira `nao_identificado`.
- Teto diário e mensal de gasto. Ao atingir, a contratação fica pendente e o painel avisa.
- Score final de 0 a 100 determinístico, com pesos configuráveis e parcelas visíveis. A nota da IA é só um dos componentes.

## 7. TDD e BDD

- Teste primeiro, com cenários Dado/Quando/Então em Pest. Fixtures são respostas reais gravadas do PNCP.
- Integração contra PostgreSQL e Redis reais. Um conjunto de objetos rotulados mede precisão e cobertura do classificador.
- Frontend com Vitest e Testing Library, E2E com Playwright e validação visual com agent-browser.

## 8. Docker

- Serviços: nginx, api, worker, scheduler, frontend, postgres e redis; Mailpit só em desenvolvimento.
- Imagens multi-stage, usuário sem root, healthchecks. Postgres e Redis sem porta pública em produção.

## 9. GitHub Actions

- PR: jobs paralelos de backend (Pint, Larastan, Pest, migrations), frontend (ESLint, tsc, Vitest, build) e E2E.
- Main: verificações, imagens no GHCR, deploy por SSH, migrations, healthcheck e volta à imagem anterior em caso de falha.
- O prompt pede deploy no merge e também proíbe deploy sem autorização. Solução: a etapa fica desligada até você definir `DEPLOY_ENABLED=true`.

## 10. Backlog do MVP

- **F1 Fundação:** dois repositórios e Compose; Laravel, Pest e Larastan; Next e Vitest; login; CI; ADRs e `PROJECT_STATUS.md`.
- **F2 PNCP:** cliente e erros; limitador; paginação e checkpoint; upsert e JSON bruto; alterações; itens e arquivos; agendamento; backfill.
- **F3 Classificação:** léxico; regras; conjunto rotulado; adaptador Anthropic; evidências; orçamento; score; reprocessamento.
- **F4 Interface:** design system; layout; dashboard; listagem e filtros; detalhes e ações; configurações; E2E.
- **F5 Alertas:** e-mail; Telegram; alerta imediato; resumo diário mesmo vazio; deduplicação por restrição única.
- **F6 Histórico:** contratos; fornecedores; semelhantes e preços; relatórios.
- **F7 Produção:** segurança; desempenho; imagens finais; guia de instalação, backup e rollback.
- Paralelismo com subagentes: backend e frontend após fixar o contrato OpenAPI; F5 e F6 entre si.
- Fora do MVP: leitura de editais e OCR (só a interface e o cadastro de arquivos), push, cobrança e outros portais.

## 11. Riscos

- **429 e instabilidade do PNCP:** a carga de dezembro pode levar horas; ela cede prioridade à sincronização diária.
- **Exigências:** atestado e prova de conceito costumam estar só no PDF. Sem ler editais, muitas ficarão como `nao_identificado`, e o score reflete essa incerteza.
- **Prazos curtos:** com duas sincronizações por dia, um alerta pode atrasar até a próxima rodada.
- **Produção:** não terei acesso à VPS; o deploy real fica para você validar.

## Após sua aprovação

Escrevo a especificação, os ADRs e o plano detalhado em `docs/`, e executo F1 a F7 sem novas perguntas, parando só se faltar algo que apenas você pode fornecer.
