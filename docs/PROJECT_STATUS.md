# Situação do projeto

Atualizado em 22/12/2026.

**Fase atual:** escopo completo no ambiente local. Aguardando chaves (Anthropic e Asaas) e autorização para o primeiro deploy.

## Concluído

- Coleta do PNCP com retomada, triagem, nota, contratos e alertas por e-mail.
- Leitura automática dos editais (PDF, PDF digitalizado, DOCX, ODT, DOC, RTF e ZIP), com cópia guardada e exigências ligadas a trecho, documento e página.
- Análise do edital por IA: resumo e requisitos eliminatórios, também com origem.
- Participações com etapa, responsável, valor e checklist montado a partir do edital; documentos da empresa com validade; lembretes de prazo.
- Várias pessoas por empresa e várias empresas por instalação.
- Cadastro público com confirmação por e-mail, período de teste, planos, assinatura pelo Asaas e bloqueio por prazo. Desligado até o operador abrir.
- Recuperação de senha, arquivos de documentos e atestados, planilhas de licitações e contratos.
- Preparar proposta: dados da empresa, preço por item, declarações e pacote ZIP com PDFs e documentos em dia. Passo a passo de cadastro em nove portais.
- API REST com documentação OpenAPI. Interface para tudo isso, em computador, celular e tema escuro.
- Integração contínua nos dois repositórios, imagens no GHCR, script de publicação com backup e volta automática.

## Verificações

| Verificação | Resultado |
|---|---|
| Testes do backend (Pest) | 321 passando |
| Análise estática (PHPStan nível 6) | Sem erros |
| Testes da interface (Vitest) | 62 passando |
| Ponta a ponta com API de teste, computador e celular | 30 passando |
| Ponta a ponta contra o ambiente completo local | 11 no computador e 11 no celular passando; as 3 jornadas de cliente novo são puladas ali e foram feitas à mão no navegador |
| Cliente novo no ambiente completo local | Cadastro, e-mail de confirmação, entrada, envio de arquivo, prazo vencido e troca de senha funcionando |
| Dados reais do PNCP | Licitações e contratos de dezembro gravados; 462 editais abertos lidos, 8 deles sem texto legível |
| E-mail | Alerta, resumo e lembrete recebidos no Mailpit |
| Publicação ensaiada em máquina local | Primeira subida, troca de versão, cópia e restauração do banco e dos arquivos das empresas, e volta automática de uma versão quebrada |

## Não verificado

- **IA com chave real**, inclusive a análise do edital. Só com respostas simuladas nos testes.
- **Asaas com chave real**, nem o ambiente de testes deles. Só com respostas simuladas, escritas a partir da documentação.
- **Servidor de produção.** O job de deploy está desligado e nunca rodou.

## Limites conhecidos

- **A leitura por regras erra.** As regras foram ajustadas com 40 documentos reais. Em seguida, 22 editais que elas não conheciam foram conferidos pelo trecho: apareceram 8 conclusões erradas, todas corrigidas e transformadas em teste. Depois da carga completa, outra amostra mostrou mais erros, também corrigidos com a frase real. Outras frases fora do padrão ainda vão errar; por isso a tela mostra o trecho e pede conferência.
- Texto em tabela com colunas pode sair embaralhado do PDF.
- São lidos até 5 arquivos por licitação, 400 páginas por PDF e 60 páginas por OCR. A tela informa as páginas sem texto legível.
- O checklist sugere os documentos mais comuns da lei e os citados no edital. Não substitui a leitura do edital.
- Sem a chave da IA, a categoria vem das palavras-chave. Aluguel de sistema com manutenção evolutiva pode aparecer como sob medida.
- A triagem foi conferida com 60 objetos reais rotulados à mão, os mesmos usados para ajustá-la. O acerto em textos novos pode ser menor.
- Uma chamada ao PNCP a cada 2 segundos: a carga de um mês leva cerca de duas horas, e a leitura dos editais disputa a mesma vez.

- Trocar de plano não calcula valor proporcional. Não há emissão de nota fiscal nem exclusão automática de dados de quem saiu.
- A planilha traz até 5.000 linhas do filtro atual.

- **O radar não envia propostas.** O envio é feito por uma pessoa, no portal. Se o edital traz modelo próprio, ele vale no lugar do PDF do radar.
- Os textos das declarações seguem a Lei 14.133/2021 e a LC 123/2006, mas não foram revisados por advogado.
- Parte do passo a passo dos portais vem de sites especializados, não do próprio portal; a tela mostra a fonte e a data.

## Problemas encontrados e resolvidos

- O PNCP responde 429 acima de uma consulta por segundo; as chamadas passaram a ser feitas uma por vez, com pausa.
- Empresa criada depois da carga ficava sem notas.
- O resumo por e-mail incluía licitações que a triagem já tinha reprovado e mostrava valores no formato americano.
- Regras apagadas pela tela voltariam a cada publicação.
- O JIT da PCRE2 10.47 errava uma regra de leitura no CI; ele foi desligado na imagem e no CI.

## Próximos passos

Ver [backlog](backlog.md). As decisões estão em [decisions](decisions/README.md).
