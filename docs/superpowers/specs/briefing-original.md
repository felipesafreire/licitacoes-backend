# Radar de Licitações de Desenvolvimento de Software

Especificação para construir um sistema que sincroniza licitações e dispensas públicas do Brasil todo, separa as que são de desenvolvimento de software (site, portal, app, sistema sob medida) e mostra quais valem a pena disputar.

> Use este arquivo como briefing inicial no Claude Desktop / Claude Code. Comece pelo MVP (seção 9) e só depois avance para as fases seguintes.

---

## 1. Objetivo

- Puxar todo dia as contratações publicadas no PNCP (Portal Nacional de Contratações Públicas).
- Classificar cada uma: **desenvolvimento sob medida**, **site/portal/hospedagem**, **aluguel de sistema pronto (SaaS)**, **revenda de licença**, **outros**.
- Mostrar só as relevantes, com filtros por região, valor, prazo, modalidade e exigências (atestado, prova de conceito, visita técnica).
- Avisar quando surgir algo novo (e-mail, push ou Telegram).
- Uso inicial: interno, para a empresa que vai participar. Depois pode virar produto (SaaS) para outros desenvolvedores.

## 2. Contexto que o sistema precisa entender

- **Modalidades** mais comuns para software: pregão eletrônico, dispensa eletrônica (valores menores, prazo de ~3 dias úteis para proposta), concorrência eletrônica, inexigibilidade e credenciamento.
- **Prazos curtos:** dispensa eletrônica fica aberta poucos dias; pregão de serviço tem uns 8 dias úteis até a disputa. O alerta precisa sair no mesmo dia da publicação.
- **Exigências que eliminam participantes:** atestado de capacidade técnica (ex.: "6 meses de serviço similar"), prova de conceito/demonstração, visita técnica, registro em órgão (ex.: ponto eletrônico REP-P no INPI pela Portaria MTE 671/2021), atendimento presencial.
- **Benefício ME/EPP local:** alguns editais dão preferência a ME/EPP sediadas na região (margem de até 10%). Vale marcar quando o edital mencionar.
- A maior parte das "contratações de software" de prefeituras pequenas é aluguel de sistema pronto ou revenda de licença, não desenvolvimento. O valor do sistema está em filtrar bem isso.

## 3. Fonte de dados: API pública do PNCP

Documentação (Swagger): `https://pncp.gov.br/api/consulta/swagger-ui/index.html`
Manual da API de consulta: procurar "Manual de Integração PNCP - API de Consultas" no gov.br.

> Os endpoints e parâmetros abaixo são os conhecidos; **confira no Swagger antes de codar**, porque nomes e obrigatoriedade de campos mudam.

| Uso | Endpoint (base `https://pncp.gov.br/api/consulta`) | Parâmetros principais |
|---|---|---|
| Contratações publicadas no período | `GET /v1/contratacoes/publicacao` | `dataInicial`, `dataFinal` (AAAAMMDD), `codigoModalidadeContratacao` (obrigatório), `uf`, `codigoMunicipioIbge`, `cnpj`, `pagina`, `tamanhoPagina` (máx. 50) |
| Contratações com proposta aberta | `GET /v1/contratacoes/proposta` | `dataFinal`, `codigoModalidadeContratacao`, `uf`, `pagina`, `tamanhoPagina` |
| Contratações atualizadas | `GET /v1/contratacoes/atualizacao` | `dataInicial`, `dataFinal`, `codigoModalidadeContratacao`, `pagina` |
| Contratos assinados (histórico, quem ganhou) | `GET /v1/contratos` | `dataInicial`, `dataFinal`, `pagina` |
| Arquivos (edital, termo de referência) | `GET https://pncp.gov.br/api/pncp/v1/orgaos/{cnpj}/compras/{ano}/{sequencial}/arquivos` | — |
| Itens da contratação | `GET https://pncp.gov.br/api/pncp/v1/orgaos/{cnpj}/compras/{ano}/{sequencial}/itens` | — |

Códigos de modalidade a varrer (conferir na tabela de domínio da doc): pregão eletrônico, pregão presencial, concorrência eletrônica, dispensa, inexigibilidade, credenciamento, leilão (ignorar), diálogo competitivo.

Cuidados:
- Paginar até `totalPaginas`. Respeitar rate limit (fazer retry com backoff em 429/5xx).
- A API às vezes fica lenta ou fora; o job precisa ser idempotente e retomar de onde parou.
- Chave única de uma contratação: `numeroControlePNCP` (ou `cnpj + ano + sequencial`).

Fontes extras (fase 2, opcionais): portais de compras que nem tudo espelham no PNCP (BLL, Licitanet, BNC, Compras.gov.br, portais próprios de prefeitura). Começar só com o PNCP.

## 4. Classificação

### 4.1 Filtro grosso (palavras-chave, rápido e barato)
Aplicar sobre `objetoCompra`, `informacaoComplementar` e descrição dos itens.

- **Inclui (sinal de desenvolvimento/site):** desenvolvimento, desenvolver, criação de site, portal, website, aplicativo, app, sistema web, plataforma, software sob medida, customização, implantação, hospedagem, manutenção de site, landing page, chatbot, WhatsApp, inteligência artificial, API, integração.
- **Sinal de SaaS/aluguel:** locação, licenciamento de uso, cessão de direito de uso, sistema integrado de gestão, "já desenvolvido", provimento de sistema.
- **Sinal de revenda:** aquisição de licença, Microsoft, Office, Adobe, AutoCAD, antivírus, Windows, subscrição.
- **Exclui:** equipamentos, computadores, impressoras, cabeamento, telefonia, link de internet, outsourcing de impressão.

### 4.2 Classificação fina (LLM, só para o que passou no filtro)
Mandar objeto + itens + (quando houver) trecho do termo de referência para um modelo (ex.: Claude Haiku via API Anthropic) com saída JSON:

```json
{
  "categoria": "desenvolvimento_sob_medida | site_portal_hospedagem | saas_aluguel | revenda_licenca | outros",
  "resumo": "uma frase do que pedem",
  "exige_atestado": true,
  "atestado_detalhe": "6 meses de sistema similar",
  "exige_prova_conceito": false,
  "exige_visita_presencial": false,
  "exige_registro_especifico": null,
  "beneficio_me_epp_local": false,
  "cabe_me": true,
  "complexidade_estimada": "baixa | media | alta",
  "score_aderencia": 0-100,
  "motivo_score": "texto curto"
}
```

### 4.3 Leitura do edital (fase 2)
Baixar o PDF do edital/TR pela rota de arquivos, extrair texto (pdfplumber/pypdf; OCR com Tesseract se for escaneado) e procurar: "atestado de capacidade técnica", "prova de conceito", "visita técnica", "exclusiva para ME/EPP", "margem de preferência", prazo de execução, data da sessão.

## 5. Perfil de busca (configurável na tela)

- Região prioritária: lista de municípios (código IBGE) e/ou raio em km a partir de uma cidade. Padrão: Paraguaçu Paulista e região até Marília e Assis (SP). Opção "Brasil todo" para dispensas sem exigência presencial.
- Valor estimado mínimo e máximo.
- Categorias aceitas (padrão: desenvolvimento sob medida + site/portal/hospedagem).
- Ocultar as que exigem atestado que a empresa não tem (lista de atestados que a empresa possui, cadastrável).
- Só com proposta aberta / incluir encerradas (para histórico).

## 6. Modelo de dados (PostgreSQL)

```
orgao(id, cnpj, razao_social, esfera, poder, uf, municipio_ibge, municipio_nome)
contratacao(
  id, numero_controle_pncp UNIQUE, orgao_id, ano, sequencial,
  modalidade, situacao, objeto, informacao_complementar,
  valor_estimado, valor_homologado,
  data_publicacao, data_abertura_proposta, data_encerramento_proposta,
  link_sistema_origem, link_pncp,
  srp boolean, criado_em, atualizado_em, hash_conteudo
)
item(id, contratacao_id, numero, descricao, quantidade, valor_unitario_estimado, ...)
arquivo(id, contratacao_id, titulo, tipo, url, baixado boolean, texto_extraido)
classificacao(contratacao_id PK, categoria, score, exige_atestado, ..., modelo, versao_prompt, criado_em)
contrato(id, numero_controle_pncp_compra, fornecedor_cnpj, fornecedor_nome, valor, vigencia_inicio, vigencia_fim)
alerta_enviado(id, contratacao_id, canal, enviado_em)
perfil_busca(id, nome, municipios[], raio_km, valor_min, valor_max, categorias[], ocultar_atestado boolean)
atestado_empresa(id, descricao, meses, cliente)
sync_log(id, endpoint, modalidade, data_ref, pagina, status, iniciado_em, terminado_em, erro)
```

Guardar o JSON bruto de cada resposta (coluna `raw jsonb`) para reprocessar sem chamar a API de novo.

## 7. Arquitetura sugerida

- **Backend:** Python 3.12 + FastAPI (ou Node/NestJS, se preferir manter a stack dos outros projetos).
- **Jobs:** um worker com agendador (APScheduler, Celery beat ou cron do sistema):
  - 06:00 e 12:00: sincroniza publicações do dia anterior e do dia, todas as modalidades.
  - A cada 2 h: `contratacoes/atualizacao` para pegar mudanças de data, suspensão, revogação.
  - Diário: `contratos` dos últimos dias, para saber quem ganhou e por quanto.
  - Carga inicial: backfill de 12 meses (em lotes por dia e modalidade).
- **Banco:** PostgreSQL. Busca textual com `tsvector` em português (ou Meilisearch se quiser busca instantânea).
- **Frontend:** painel web simples (Next.js ou o mesmo padrão dos painéis do fbot). Mobile-first.
- **Alertas:** e-mail (SMTP/Resend), Telegram bot e push (opcional). Mensagem diária mesmo quando não há nada novo: "Nada novo hoje" + lista das que continuam abertas.
- **Deploy:** VPS com Docker Compose (api, worker, postgres, frontend) e deploy por GitHub Actions.
- **Segredos:** chave da API Anthropic, SMTP, token do Telegram em variáveis de ambiente, nunca no código.

## 8. Telas

1. **Painel do dia:** novas desde ontem, abertas com prazo nos próximos 7 dias, ordenadas por score.
2. **Lista com filtros:** região, categoria, valor, modalidade, status, exigências; busca por texto.
3. **Detalhe:** objeto, órgão, valor, datas com contagem regressiva, resumo da IA, exigências encontradas, links para o PNCP e para o edital, botão "Tenho interesse" / "Descartar", campo de anotação.
4. **Histórico/inteligência:** contratos já assinados na região, quem ganhou, valores pagos por tipo de serviço (base para preço da proposta).
5. **Configurações:** perfil de busca, atestados da empresa, canais de alerta.

## 9. MVP (fazer nesta ordem)

1. Script de sync do endpoint `contratacoes/publicacao` para um intervalo de datas e todas as modalidades, salvando no Postgres com upsert por `numero_controle_pncp`.
2. Filtro por palavras-chave + categoria por regras simples.
3. Classificação por LLM só das que passaram no filtro.
4. Página web com lista e filtros (região, valor, categoria, prazo).
5. E-mail diário (mesmo sem novidades).
6. Backfill de 12 meses para ter histórico.

Critério de pronto do MVP: rodando sozinho na VPS, mandando o e-mail todo dia útil de manhã, e a lista mostrando corretamente as contratações de site/portal/desenvolvimento da região.

## 10. Fases seguintes

- Leitura automática do edital (PDF) e detecção de exigências.
- Sync de `contratos` para mostrar concorrentes e preços praticados.
- Checklist de documentos por licitação (SICAF, certidões, atestados) e lembrete das datas.
- Multiusuário/SaaS: login, planos, perfis de busca por cliente, cobrança.
- Outras fontes além do PNCP.

## 11. Observações legais e de negócio (não é parecer jurídico)

- Quem participa é a empresa (CNPJ). Para atuar por uma LTDA de terceiro, a pessoa precisa ter vínculo formal com ela (sócio, empregado ou prestador contratado); participar pelo CNPJ de outro sem vínculo pode ser considerado fraude à licitação. Confirmar com contador/advogado.
- Atestados de capacidade técnica precisam estar no nome da empresa que participa.
- MEI tem teto de faturamento anual e desenvolvimento de software não está entre as atividades permitidas ao MEI.
- Os dados do PNCP são públicos; respeitar os termos de uso e o limite de requisições da API.
