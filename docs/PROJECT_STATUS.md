# Situação do projeto

Atualizado em 21/12/2026.

**Fase atual:** MVP completo no ambiente local. Aguardando chaves reais e autorização para o primeiro deploy.

## Concluído

- Coleta do PNCP com retomada, triagem, nota, contratos e alertas.
- API REST com documentação OpenAPI.
- Interface: login, painel, lista com filtros, detalhe, contratos e ajustes. Funciona em celular e em tema escuro.
- Integração contínua nos dois repositórios, imagens no GHCR, script de publicação com backup e volta automática.

## Verificações

| Verificação | Resultado |
|---|---|
| Testes do backend (Pest) | 158 passando |
| Análise estática (PHPStan nível 6) | Sem erros |
| Testes da interface (Vitest) | 27 passando |
| Ponta a ponta com API de teste, computador e celular | 16 passando |
| Ponta a ponta contra o ambiente completo local | 8 passando |
| Dados reais do PNCP | Mais de 11 mil licitações de dezembro e contratos gravados |
| E-mail | Enviado pela tela e recebido no Mailpit |
| Publicação ensaiada em máquina local | Primeira subida, troca, falha com volta automática, backup e restauração |

## Não verificado

- **IA com chave real.** Só com respostas simuladas nos testes.
- **Telegram com bot real.** Só com respostas simuladas.
- **Servidor de produção.** O job de deploy está desligado e nunca rodou.

## Limites conhecidos

- A IA não lê os PDFs do edital. Exigências que só aparecem lá ficam como "não identificado".
- Sem a chave da IA, a categoria vem das palavras-chave. Aluguel de sistema com manutenção evolutiva pode aparecer como sob medida.
- A triagem foi conferida com 60 objetos reais rotulados à mão, os mesmos usados para ajustá-la. O acerto em textos novos pode ser menor.
- Uma chamada ao PNCP a cada 2 segundos: a carga de um mês leva cerca de duas horas.

## Problemas encontrados e resolvidos

- O PNCP responde 429 acima de uma consulta por segundo; as chamadas passaram a ser feitas uma por vez, com pausa.
- Empresa criada depois da carga ficava sem notas.
- O resumo por e-mail incluía licitações que a triagem já tinha reprovado e mostrava valores no formato americano.
- Regras apagadas pela tela voltariam a cada publicação.

## Próximos passos

Ver [backlog](backlog.md). As decisões estão em [decisions](decisions/README.md).
