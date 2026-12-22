<?php

use App\Modules\Editais\Domain\DetectorDeExigencias;
use App\Modules\Editais\Domain\Documento;
use App\Modules\Editais\Domain\SelecaoDeArquivos;
use App\Modules\Editais\Domain\Trechos;

function detectar(string ...$paginas): array
{
    return (new DetectorDeExigencias)->detectar(new Trechos([new Documento('edital.pdf', array_values($paginas))]));
}

function achado(array $lido, string $campo): ?array
{
    return array_column($lido['achados'], null, 'campo')[$campo] ?? null;
}

// Frases de editais reais publicados no PNCP em dezembro de 2026.
it('conclui só o que a frase diz', function (string $campo, string $valor, string $frase) {
    expect(achado(detectar($frase), $campo)['valor'])->toBe($valor);
})->with([
    ['exige_atestado', 'sim', 'Comprovação de aptidão para execução de serviço similar, por meio da apresentação de certidões ou atestados emitidos por pessoas jurídicas de direito público ou privado.'],
    ['exige_atestado', 'nao', 'Para fins de habilitação técnica, não será exigida a apresentação de atestados de capacidade técnica.'],
    ['exige_atestado', 'nao_identificado', 'O modelo de atestado de capacidade técnica está no anexo.'],
    ['exige_prova_conceito', 'sim', 'A licitante classificada em primeiro lugar será convocada para a realização da Prova de Conceito.'],
    ['exige_prova_conceito', 'nao', 'Da Prova de Conceito: Não haverá realização de Prova de Conceito, em razão da natureza da solução.'],
    ['exige_prova_conceito', 'nao', 'Será exigida prova de conceito? ( X ) Não ( ) Sim'],
    ['exige_prova_conceito', 'sim', 'Será exigida prova de conceito? ( ) Não ( X ) Sim'],
    ['exige_prova_conceito', 'nao_identificado', 'A Administração poderá exigir prova de conceito.'],
    ['exige_visita_tecnica', 'nao', 'A visita técnica será facultativo, devendo a licitante declarar que conhece as condições locais.'],
    ['exige_visita_tecnica', 'nao', 'Fica assegurado ao interessado o direito de realização de vistoria prévia.'],
    ['exige_visita_tecnica', 'nao', 'Não será necessário a realização de vistoria.'],
    ['exige_visita_tecnica', 'sim', 'A visita técnica é obrigatória e deverá ser agendada.'],
    ['exige_presencial', 'sim', 'O suporte técnico deverá ser presencial.'],
    ['exige_presencial', 'nao_identificado', 'O treinamento deverá ocorrer em modalidade presencial ou remota ao vivo.'],
    ['exige_registro_especifico', 'sim', 'Registro ou inscrição da empresa na entidade profissional competente, em plena validade.'],
    ['exige_registro_especifico', 'nao', 'O licitante apresentará declaração do titular do software, dispensado o registro no INPI.'],
    ['exige_registro_especifico', 'nao_identificado', 'Indicando número do registro ou inscrição do bem no órgão competente, quando for o caso.'],
    ['exclusivo_me_epp', 'sim', 'Para os itens, a participação é exclusiva a microempresas e empresas de pequeno porte.'],
    ['exclusivo_me_epp', 'nao', 'A participação NÃO SERÁ exclusiva a microempresas e empresas de pequeno porte.'],
    ['exclusivo_me_epp', 'nao_identificado', 'Nos itens exclusivos para participação de microempresas e empresas de pequeno porte, a assinalação do campo “não” impedirá o prosseguimento no certame.'],
    ['exclusivo_me_epp', 'nao', 'A participação na presente contratação será aberta a todos (sem exclusividade ou reserva para microempresas e empresas de pequeno porte).'],
    ['exclusivo_me_epp', 'nao', 'Exclusivo ME/EPP/Equiparadas: não.'],
    ['exclusivo_me_epp', 'nao_identificado', 'RESERVA DE COTA PRIORIDADE PARA LICITAÇÃO PARA A ME/EPP? EXCLUSIVA PARA A ME/EPP LOCAL EXIGE AMOSTRA? A ME/EPP? OU REGIONAL? NÃO NÃO NÃO SIM'],
    ['exige_presencial', 'nao_identificado', 'O módulo deverá permitir, nos canais digitais e no atendimento presencial, a negociação digital de débitos.'],
    ['exclusivo_me_epp', 'nao_identificado', 'Ainda como condição prévia à habilitação, para os itens ou grupos de participação exclusiva para ME/EPP ou equiparados, o Pregoeiro poderá consultar o portal.'],
    ['exclusivo_me_epp', 'nao', 'Não há itens de participação exclusiva nem cota reservada às ME/EPP nesta contratação.'],
    ['exige_prova_conceito', 'nao_identificado', 'Quando prevista no Termo de Referência a realização de prova de conceito, o licitante classificado em primeiro lugar deverá atender às exigências.'],
    ['exige_visita_tecnica', 'nao_identificado', 'Fica facultado ao Pregoeiro, ainda, realizar visita técnica, para verificação da adequabilidade da proposta.'],
    ['exige_registro_especifico', 'nao_identificado', 'O equipamento deverá possuir: Certificação ANATEL para interfaces sem fio (quando aplicável).'],
    ['exclusivo_me_epp', 'nao', 'Os Itens 2 e 3 não serão destinados à participação exclusiva de microempresas e empresas de pequeno porte porque integram o mesmo lote.'],
    ['exclusivo_me_epp', 'nao_identificado', 'Licitação Ampla Concorrência? Exige amostra? ( ) sim (x) sim (x) não ( ) não Exclusiva ME/EPP? Reserva Cota ME/EPP? ( ) sim (x) não'],
    ['beneficio_me_epp_local', 'nao_identificado', 'Quando aplicado o benefício de prioridade de contratação para ME/EPP sediadas local ou regionalmente, até o limite de 10%, será observado o seguinte.'],
    ['beneficio_me_epp_local', 'nao_identificado', 'Poderá ser concedida prioridade de contratação às microempresas e empresas de pequeno porte sediadas local ou regionalmente.'],
    ['exige_presencial', 'nao_identificado', 'Permitir que o cidadão realize solicitações de serviços de forma autônoma, sem necessidade de atendimento presencial.'],
    ['exige_presencial', 'nao_identificado', 'A contratada deverá assegurar suporte, incluindo atendimento remoto e presencial sempre que necessário.'],
    ['exige_registro_especifico', 'nao_identificado', 'A subcontratada deverá possuir registro no conselho profissional quando exigível.'],
    ['margem_preferencia', 'nao', 'Nã o será aplicada margem de preferência na presente contrataçã o.'],
    ['margem_preferencia', 'nao_identificado', 'O critério de desempate será aplicado exclusivamente entre as propostas que fizerem jus às margens de preferência.'],
    ['margem_preferencia', 'nao', 'Não se aplicam a esta licitação as margens de preferência.'],
    ['margem_preferencia', 'sim', 'Será aplicado o benefício da margem de preferência. Será aplicada margem de preferência de 10%.'],
]);

it('frases que se contradizem ficam sem conclusão', function () {
    expect(achado(detectar('A visita técnica é obrigatória.', 'A visita técnica é facultativa.'), 'exige_visita_tecnica')['valor'])->toBe('nao_identificado');
});

it('devolve o trecho original com documento e página', function () {
    expect(achado(detectar('Capa', "7.1 Introdução. A licitante deverá apresentar\natestado de capacidade técnica. Outro assunto."), 'exige_atestado'))
        ->toMatchArray(['trecho' => 'A licitante deverá apresentar atestado de capacidade técnica.', 'documento' => 'edital.pdf', 'pagina' => 2]);
});

it('lê prazo, sessão e tempo de experiência', function () {
    $lido = detectar('DATA DA SESSÃO PÚBLICA Dia 29/12/2026 às 09:00h (horário de Brasília). O prazo de execução será de 24 (vinte e quatro) meses. Atestado que comprove experiência mínima de 2 (dois) anos.');

    expect(achado($lido, 'data_sessao')['detalhe'])->toBe('29/12/2026 as 09:00h')
        ->and(achado($lido, 'prazo_execucao')['detalhe'])->toBe('24 (vinte e quatro) meses')
        ->and(achado($lido, 'tempo_experiencia')['detalhe'])->toBe('2 (dois) anos');
});

it('não confunde antecedência de aviso com prazo de execução', function () {
    expect(achado(detectar('Caso haja impossibilidade de cumprimento do prazo de entrega, o contratado deverá comunicar com antecedência mínima de 5 (cinco) dias úteis.'), 'prazo_execucao'))->toBeNull();
});

it('une visita e atendimento presencial na coluna usada pela nota', function (string $texto, string $valor) {
    expect(detectar($texto)['exigencias']['exige_visita_presencial'])->toBe($valor);
})->with([
    ['A vistoria prévia é facultativa. O suporte deverá ser presencial.', 'sim'],
    ['A vistoria prévia é facultativa.', 'nao_identificado'],
    ['A vistoria prévia é facultativa. O suporte será exclusivamente remoto, sem atendimento presencial.', 'nao'],
]);

it('lista os documentos de habilitação citados', function () {
    $lido = detectar('Certificado de Regularidade do FGTS. Certidão negativa de débitos trabalhistas (CNDT). Certidão negativa de falência. Consulta ao SICAF.');

    expect(array_column($lido['documentos'], 'tipo'))->toBe(['sicaf', 'fgts', 'cndt', 'falencia']);
});

it('texto vazio ou sem relação não vira exigência', function () {
    expect(detectar('', 'Aquisição de merenda escolar.')['achados'])->toBe([]);
});

it('localiza trecho que atravessa a página', function () {
    $t = new Trechos([new Documento('a.pdf', ['o prazo será de', 'dez dias úteis'])]);

    expect($t->localizar('prazo será de dez dias'))->toBe(['documento' => 'a.pdf', 'pagina' => 1])
        ->and($t->localizar('não existe'))->toBeNull();
});

it('lê primeiro o edital e ignora o que não traz exigência', function () {
    $arquivos = [['Outros Documentos', 'Parecer.pdf'], ['Termo de Referência', 'TR.pdf'], ['Outros Documentos', 'Extrato'], ['Edital', 'x.pdf'], ['Outros Documentos', 'Anexo_I_Especificacoes.pdf']];
    $ordem = SelecaoDeArquivos::escolher($arquivos, fn (array $a) => SelecaoDeArquivos::prioridade(...$a), 5);

    expect(array_column($ordem, 1))->toBe(['x.pdf', 'TR.pdf', 'Anexo_I_Especificacoes.pdf'])
        ->and(SelecaoDeArquivos::escolher([$arquivos[0]], fn (array $a) => SelecaoDeArquivos::prioridade(...$a), 5))->toHaveCount(1);
});
