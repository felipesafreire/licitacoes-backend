# Arquitetura

Monólito modular em `app/Modules`. Cada módulo reúne seu domínio, casos de uso, modelos e controladores. Só há interface onde existe um sistema externo: `FontePncp`, `ClassificadorIA`, `CanalDeAlerta` e `GatewayDeCobranca`.

```
PNCP ──> SincronizarPagina ──> triagem por palavras-chave ──> descartada (fica na base, consultável)
                                          │
                                          v candidata
                              EnriquecerContratacao (itens e arquivos)
                                          v
                              LerEdital (baixa, extrai texto ou OCR, detecta exigências)
                                          v
                              ClassificarContratacao (IA, se houver chave e orçamento)
                                          v
                              AvaliarContratacao (nota por perfil) ──> alerta
```

- **Uma chamada por vez ao PNCP.** Uma trava no Redis vale para todos os workers e conta 2 segundos a partir do fim da resposta anterior. Um 429 pausa todas as chamadas por 30 segundos.
- **Varreduras retomáveis.** `sync_logs` guarda a próxima página de cada dia e modalidade. Gravar a mesma página duas vezes não duplica nada.
- **Filas por prioridade:** `alertas`, `default`, `sync`, `carga`. A leitura de editais tem fila e processo próprios (`leitura`).
- **IA opcional.** Sem chave, desativada ou no limite de gasto, a nota usa só as palavras-chave e o painel avisa o motivo.
- **Exigências com prova.** A IA só pode afirmar "sim" ou "não" citando um trecho que exista no texto. Sem trecho, a resposta vira "não identificado".
- **Duas leituras, uma resposta.** As regras leem o edital sem custo; a IA, quando ligada, lê o mesmo texto. Vale a conclusão da IA se houver; senão, a das regras. Cada resposta guarda trecho, documento e página.
- **Arquivo é conteúdo de terceiros.** Só se baixa do domínio do PNCP, sem seguir redirecionamento e com limite de tamanho. As ferramentas rodam com limite de tempo, e a cópia só é entregue como anexo.
- **Isolamento por empresa.** Perfil, notas, propostas, documentos e equipe pertencem à empresa; recurso de outra responde 404.
- **Acesso com prazo.** `empresas.acesso_ate` decide se a empresa usa o sistema; vazio é sem prazo. Vencido, só a conta e a assinatura respondem (as demais rotas devolvem 402), e os alertas e as notas param. Nada é apagado.
- **Pagamento idempotente.** O aviso do Asaas e a conferência diária passam pelo mesmo caso de uso, `RegistrarCobranca`, que guarda o estado de cada cobrança. Aviso repetido ou fora de ordem não muda o prazo.
- **Cadastro sem lixo no banco.** O pedido fica no Redis por 24 horas; a empresa só é criada quando o e-mail é confirmado.
- **Mesma origem.** O nginx entrega `/api` e `/sanctum` ao Laravel e o resto ao Next.js. A sessão é um cookie HttpOnly.
