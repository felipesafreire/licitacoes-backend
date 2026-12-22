<?php

// grupo => [peso padrão, termos]; "termo => peso" muda o peso de um termo que sozinho não basta (corte: 10 pontos).
$grupos = [
    'ruido' => [0, [
        'sistema unico de saude', 'sistema de gerenciamento da tabela', 'sistema unico de assistencia social', 'sistema de registro de preco*', 'sistema registro de preco*',
        'portal de compras publicas', 'portal nacional de contratacoes publicas', 'portal de compras', 'portal da transparencia do',
        'disponivel no site', 'atraves do site', 'pelo site', 'no site', 'no portal', 'no sitio eletronico', 'atraves do sitio eletronico', 'pelo sitio eletronico', 'por meio do sitio eletronico', 'do sitio eletronico www', 'site www', 'no sitio oficial', 'sistema de som', 'sistemas de som', 'por meio da plataforma', 'plataforma elevatoria*',
        'por meio de sistema eletronico', 'por meio do sistema', 'aplicativo de mensagens',
    ]],
    'software' => [10, ['software', 'sistema informatizado', 'sistema de informacao', 'sistema computacional', 'solucao tecnologica', 'solucao digital', 'sistema de gestao', 'sistema integrado de gestao', 'sistema de informatica', 'sistema on-line', 'sistema online', 'sistema de gerenciamento', 'solucao web', 'fabrica de software', 'inteligencia artificial', 'chatbot', 'tecnologia da informacao', 'sistema web', 'plataforma digital', 'plataforma web', 'plataforma informatizada', 'plataforma tecnologica', 'plataforma online', 'plataforma integrada', 'prontuario eletronico']],
    'desenvolvimento' => [20, [
        'desenvolvimento de software', 'desenvolvimento de sistema', 'desenvolvimento de solucao', 'desenvolvimento de solucoes', 'desenvolvimento de aplicativo', 'desenvolvimento de aplicacao', 'desenvolvimento de aplicacoes',
        'desenvolvimento de plataforma', 'desenvolvimento de ferramenta', 'desenvolvimento de chatbot', 'desenvolvimento e manutencao de sistema', 'desenvolvimento e implantacao de sistema', 'criacao de aplicativo', 'criacao de sistema',
        'fabrica de software', 'software sob medida', 'sistema sob medida', 'sistema personalizado', 'sistema web', 'aplicativo movel', 'aplicativo mobile', 'aplicativo para android', 'customizacao de sistema', 'customizacao de software',
        'desenvolver sistema', 'desenvolver software', 'chatbot', 'manutencao evolutiva', 'evolutiva', 'ponto de funcao', 'pontos de funcao', 'integracao de sistema',
    ]],
    'site' => [20, [
        'website' => 9, 'web site' => 9, 'web-site' => 9, 'site institucional', 'sites institucionais', 'site oficial' => 9, 'sitio eletronico' => 9, 'sitio oficial' => 9, 'criacao de site', 'criacao do site', 'desenvolvimento de site', 'desenvolvimento do site', 'desenvolvimento de portal', 'desenvolvimento do portal',
        'portal institucional', 'portal web', 'portal eletronico' => 9, 'portal da transparencia' => 9, 'hospedagem de site', 'hospedagem do site', 'hospedagem de portal', 'manutencao de site', 'manutencao do site', 'landing page', 'pagina na internet', 'portal oficial',
    ]],
    'saas' => [15, [
        'locacao de software', 'locacao de sistema', 'licenciamento de uso', 'licenca de uso', 'licenca de direito de uso', 'cessao de direito de uso', 'cessao de uso', 'direito de uso de software', 'sistema integrado de gestao', 'sistema de gestao', 'software de gestao', 'sistema ja desenvolvido',
        'provimento de sistema', 'software como servico', 'saas', 'gestao publica municipal', 'locacao de licenca',
    ]],
    'revenda' => [15, ['microsoft', 'office 365', 'windows', 'adobe', 'autocad', 'antivirus', 'aquisicao de licenca', 'fornecimento de licenca', 'renovacao de licenca', 'subscricao', 'subscricoes', 'creative cloud', 'corel*']],
    'exclusao' => [12, ['computador', 'computadores', 'notebook', 'impressora', 'equipamento de informatica', 'cabeamento', 'telefonia', 'link de internet', 'acesso a internet', 'fibra optica', 'outsourcing de impressao' => 40, 'toner', 'videomonitoramento', 'estacao de trabalho', 'estacoes de trabalho', 'workstation', 'servidores fisicos', 'publicidade', 'publicidade e propaganda' => 40, 'combustivel', 'combustiveis', 'abastecimento', 'inscricao', 'inscricoes', 'curso', 'exame', 'vale-alimentacao', 'microcomputador', 'equipamentos de tecnologia da informacao', 'suprimento', 'material de consumo', 'materiais de consumo', 'emissora', 'radio', 'jornal', 'jornais', 'espaco fisico', 'imovel', 'imoveis', 'servicos medicos', 'voip', 'sigtap', 'drone', 'medicamento', 'material de construcao', 'pavimentacao']],
    'contexto' => [3, ['desenvolvimento', 'site', 'portal', 'portais', 'aplicativo', 'plataforma', 'customizacao', 'implantacao', 'hospedagem', 'manutencao', 'whatsapp', 'api', 'integracao', 'sistema', 'web', 'digital']],
];

$regras = [];
foreach ($grupos as $grupo => [$peso, $termos]) {
    foreach ($termos as $termo => $proprio) {
        $regras[] = is_int($termo)
            ? ['grupo' => $grupo, 'termo' => $proprio, 'peso' => $peso]
            : ['grupo' => $grupo, 'termo' => $termo, 'peso' => $proprio];
    }
}

return $regras;
