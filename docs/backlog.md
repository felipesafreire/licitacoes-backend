# Backlog

| Épico | Situação |
|---|---|
| 1. Base: Docker, banco, autenticação, qualidade | Pronto |
| 2. Coleta do PNCP: publicações, atualizações, itens, arquivos | Pronto |
| 3. Triagem por palavras-chave | Pronto |
| 4. Classificação por IA com limite de gasto | Pronto no código; falta validar com chave real |
| 5. Perfil de busca e nota | Pronto |
| 6. Alertas, resumo e lembretes por e-mail | Pronto |
| 7. Painel, lista, detalhe e acompanhamento | Pronto |
| 8. Contratos: preços e fornecedores | Pronto |
| 9. Integração contínua e publicação | Pronto; deploy desligado |
| 10. Leitura do edital com OCR e exigências com origem | Pronto |
| 11. Análise do edital por IA | Pronto no código; falta validar com chave real |
| 12. Participações, checklist e documentos da empresa | Pronto |
| 13. Várias pessoas e várias empresas | Pronto |
| 14. Cadastro público, teste, planos, assinatura e cobrança | Pronto no código; falta validar com conta do Asaas |
| 15. Recuperação de senha por e-mail | Pronto |
| 16. Arquivos de documentos e atestados, com cópia de segurança | Pronto |
| 17. Planilhas de licitações e contratos | Pronto |
| 18. Preparar proposta: preços, declarações, PDF e pacote | Pronto |
| 19. Passo a passo de cadastro nos portais | Pronto |

## Próximos, em ordem sugerida

1. Cadastrar a chave da Anthropic, classificar cerca de 50 licitações e conferir as respostas à mão.
2. Escolher o servidor e o domínio e autorizar o primeiro deploy.
3. Conferir à mão as exigências de uns 50 editais e ajustar as regras com as frases que errarem.

4. Rever a cada seis meses o passo a passo dos portais (`lib/portais.ts`, na interface): eles mudam sem aviso.

## Depende de decisão do responsável

- Abrir a venda: preço dos planos, texto dos termos de uso e da política de privacidade, conta no Asaas.
- Emissão de nota fiscal das assinaturas.
- Prazo para apagar os dados de clientes que saíram. Hoje nada é apagado sozinho.
