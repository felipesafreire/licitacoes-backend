# Arquitetura

Monólito modular em `app/Modules`. Cada módulo reúne seu domínio, casos de uso, modelos e controladores. Só há interface onde existe um sistema externo: `FontePncp`, `ClassificadorIA` e `CanalDeAlerta`.

```
PNCP ──> SincronizarPagina ──> triagem por palavras-chave ──> descartada (fica na base, consultável)
                                          │
                                          v candidata
                              EnriquecerContratacao (itens e arquivos)
                                          v
                              ClassificarContratacao (IA, se houver chave e orçamento)
                                          v
                              AvaliarContratacao (nota por perfil) ──> alerta
```

- **Uma chamada por vez ao PNCP.** Uma trava no Redis vale para todos os workers e conta 2 segundos a partir do fim da resposta anterior. Um 429 pausa todas as chamadas por 30 segundos.
- **Varreduras retomáveis.** `sync_logs` guarda a próxima página de cada dia e modalidade. Gravar a mesma página duas vezes não duplica nada.
- **Filas por prioridade:** `alertas`, `default`, `sync`, `carga`.
- **IA opcional.** Sem chave, desativada ou no limite de gasto, a nota usa só as palavras-chave e o painel avisa o motivo.
- **Exigências com prova.** A IA só pode afirmar "sim" ou "não" citando um trecho que exista no texto. Sem trecho, a resposta vira "não identificado".
- **Mesma origem.** O nginx entrega `/api` e `/sanctum` ao Laravel e o resto ao Next.js. A sessão é um cookie HttpOnly.
