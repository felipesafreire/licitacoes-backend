# Decisões

| # | Decisão | Motivo | Consequência |
|---|---|---|---|
| 1 | Dois repositórios: API Laravel e interface Next.js | Pedido do responsável | Cada um publica sua imagem; a infraestrutura fica no backend |
| 2 | Monólito modular, interfaces só nas integrações externas | Um time pequeno mantém; as integrações são o que muda e o que se simula em testes | Dividir em serviços depois exige trabalho |
| 3 | Mesma origem com nginx e sessão por cookie | Sem token no navegador e sem CORS | Os dois sistemas precisam do mesmo domínio |
| 4 | Palavras-chave antes da IA | Mais de 95% das publicações não são de software; mandar tudo à IA seria gasto sem retorno | O que a triagem perde não chega à IA; por isso há uma tela de auditoria e um teste com casos reais |
| 5 | Nota calculada por regra fixa, com a IA pesando no máximo 40% de um critério | Resultado repetível e explicável | Ajustes são feitos nos pesos do perfil |
| 6 | Dados a partir de 01/12/2026 | Pedido do responsável | O histórico de preços cresce com o tempo |
| 7 | Porte da empresa só informativo | Pedido do responsável: qualquer tipo de empresa | Não há filtro por ME/EPP |
| 8 | Busca no Brasil todo, com prioridade para a região de Paraguaçu Paulista, Marília e Assis (60 km) | O briefing pede prioridade regional; limitar à região deixaria quase nada para mostrar | Editável em Ajustes |
| 9 | Uma chamada ao PNCP por vez, com 2 s de pausa | Medido em 21/12/2026: com 1 s houve erro 429; com 2 s, não | A carga de um mês leva cerca de duas horas |
| 10 | Deploy por SSH e Compose, desligado por padrão | Não há servidor nem autorização ainda | Uma única máquina; atualizar causa alguns segundos fora do ar |
| 11 | Só e-mail como canal de alerta | Pedido do responsável: Telegram não é necessário | A interface `CanalDeAlerta` continua; outro canal é uma classe nova |
| 12 | Leitura do edital por regras, com a IA por cima | Funciona sem chave e sem custo, e cada conclusão aponta o trecho | Frases fora do padrão ficam como "não identificado" ou, às vezes, erradas; o trecho sempre aparece para conferência |
| 13 | Poppler, Tesseract e catdoc na imagem, em vez de serviço externo | Documentos não saem do servidor e não há mensalidade | Imagem maior e OCR usando o processador do servidor |
| 14 | Papel de operador separado do administrador | Com várias empresas, uma não pode mudar a IA ou as palavras-chave das outras | Quem já era administrador virou operador na migração |
| 15 | Outros portais pelo próprio PNCP | Licitações de Compras.gov.br, BLL, Licitanet, BNC e outros já chegam por ele; a tela mostra o portal de origem | O que um portal não publica no PNCP não aparece |
