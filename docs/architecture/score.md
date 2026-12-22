# Como a nota é calculada

A nota vai de 0 a 100 e é sempre a mesma para os mesmos dados. O código está em `app/Modules/PerfisDeBusca/Domain/CalculadoraDeScore.php`.

Cada critério recebe uma fração de 0 a 1, multiplicada pelo peso do perfil. Os pesos são divididos pela soma, então não precisam totalizar 100.

| Critério | Peso padrão | Fração |
|---|---|---|
| Software | 35 | Sob medida ou site: 1. Aluguel: 0,3. Revenda: 0,1. Outros: 0. Com análise da IA: 60% da categoria e 40% da aderência dada pela IA |
| Região | 15 | Dentro do raio das cidades de referência: 1. Fora, com "Brasil todo": 0,6. Fora, sem: 0 |
| Valor | 10 | Dentro da faixa: 1. Fora: 0. Não informado: 0,5 |
| Prazo | 10 | 5 dias ou mais: 1. De 2 a 5 dias: 0,6. Menos de 2 dias: 0,2. Encerrada: 0. Sem data: 0,5 |
| Complexidade | 10 | Baixa: 1. Média: 0,7. Alta: 0,4. Não analisada: 0,5 |
| Exigências técnicas | 10 | Média entre prova de conceito e registro específico. Não exige: 1. Não identificado: 0,5. Exige: 0 |
| Presencial | 5 | Exige e está na região: 1. Exige e está fora: 0. Não exige: 1. Não identificado: 0,5 |
| Atestados | 5 | Exige e a empresa tem um da categoria: 1. Exige e não tem: 0. Não exige: 1. Não identificado: 0,5 |

"Não identificado" vale metade de propósito: a falta de informação não pode virar vantagem nem eliminar uma oportunidade.

O porte da empresa (ME, EPP ou outro) é mostrado na tela, mas não muda a nota. As notas são refeitas todo dia às 5h30, porque o prazo muda, e sempre que o perfil ou os atestados mudam.
