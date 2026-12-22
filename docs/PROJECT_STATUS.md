# Situação do projeto

Atualizado em 21/12/2026.

**Fase atual:** fase dois completa no ambiente local. Aguardando chave da Anthropic e autorização para o primeiro deploy.

## Concluído

- Coleta do PNCP com retomada, triagem, nota, contratos e alertas por e-mail.
- Leitura automática dos editais (PDF, PDF digitalizado, DOCX, ODT, DOC, RTF e ZIP), com cópia guardada e exigências ligadas a trecho, documento e página.
- Análise do edital por IA: resumo e requisitos eliminatórios, também com origem.
- Participações com etapa, responsável, valor e checklist montado a partir do edital; documentos da empresa com validade; lembretes de prazo.
- Várias pessoas por empresa e várias empresas por instalação.
- API REST com documentação OpenAPI. Interface para tudo isso, em computador, celular e tema escuro.
- Integração contínua nos dois repositórios, imagens no GHCR, script de publicação com backup e volta automática.

## Verificações

| Verificação | Resultado |
|---|---|
| Testes do backend (Pest) | 264 passando |
| Análise estática (PHPStan nível 6) | Sem erros |
| Testes da interface (Vitest) | 34 passando |
| Ponta a ponta com API de teste, computador e celular | 20 passando |
| Ponta a ponta contra o ambiente completo local | 10 no computador e 10 no celular passando |
| Dados reais do PNCP | Licitações e contratos de dezembro gravados; editais abertos sendo lidos em segundo plano |
| E-mail | Alerta, resumo e lembrete recebidos no Mailpit |
| Publicação ensaiada em máquina local | Feita na fase um. O serviço `leitor` e o volume `arquivos` entraram depois e não passaram por esse ensaio |

## Não verificado

- **IA com chave real**, inclusive a análise do edital. Só com respostas simuladas nos testes.
- **Servidor de produção.** O job de deploy está desligado e nunca rodou.

## Limites conhecidos

- **A leitura por regras erra.** As regras foram ajustadas com 40 documentos reais. Em seguida, 22 editais que elas não conheciam foram conferidos pelo trecho: apareceram 8 conclusões erradas, todas corrigidas e transformadas em teste. Outras frases fora do padrão ainda vão errar; por isso a tela mostra o trecho e pede conferência.
- Texto em tabela com colunas pode sair embaralhado do PDF.
- São lidos até 5 arquivos por licitação, 400 páginas por PDF e 60 páginas por OCR. A tela informa as páginas sem texto legível.
- O checklist sugere os documentos mais comuns da lei e os citados no edital. Não substitui a leitura do edital.
- Sem a chave da IA, a categoria vem das palavras-chave. Aluguel de sistema com manutenção evolutiva pode aparecer como sob medida.
- A triagem foi conferida com 60 objetos reais rotulados à mão, os mesmos usados para ajustá-la. O acerto em textos novos pode ser menor.
- Uma chamada ao PNCP a cada 2 segundos: a carga de um mês leva cerca de duas horas, e a leitura dos editais disputa a mesma vez.

## Problemas encontrados e resolvidos

- O PNCP responde 429 acima de uma consulta por segundo; as chamadas passaram a ser feitas uma por vez, com pausa.
- Empresa criada depois da carga ficava sem notas.
- O resumo por e-mail incluía licitações que a triagem já tinha reprovado e mostrava valores no formato americano.
- Regras apagadas pela tela voltariam a cada publicação.
- O JIT da PCRE2 10.47 errava uma regra de leitura no CI; ele foi desligado na imagem e no CI.

## Próximos passos

Ver [backlog](backlog.md). As decisões estão em [decisions](decisions/README.md).
