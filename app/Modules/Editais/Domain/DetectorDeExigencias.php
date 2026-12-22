<?php

namespace App\Modules\Editais\Domain;

use App\Modules\Classificacoes\Domain\Exigencia;
use App\Modules\Participacoes\Domain\TipoDocumento;

/**
 * Lê exigências por regras, sem IA. Só afirma "sim" ou "não" quando a frase diz isso;
 * uma menção sem obrigação clara, ou frases que se contradizem, ficam como "não identificado" com o trecho à mostra.
 */
final class DetectorDeExigencias
{
    private const string CONDICIONAL = '/quando for o caso|se for o caso|quando couber|se couber|caso (seja|haja|houver|a administracao)|se houver|quando (exigi|necessari|solicitad|requisitad|previst|aplica)|se (exigi|necessari)|sempre que necessari|eventual|podera (ser )?(exigi|solicita|convoca|requer|requisita|concedid|estabelec)|estrangeir/';

    private const string DISPENSA = '/\bnao (se )?(e|sera|serao|ha|havera|aplica\w*|aplicavel|exig\w*|necessit\w*|haver\w*)\b.{0,60}(exig|necess|obrigat|solicit|aplic|realiz|previst)|nao (ha|haver\w*)\b.{0,40}(prova|visita|vistoria|margem|exclusiv|atestad|preferencia)|nao (se aplica|exigid|necessari|obrigatori|aplicavel)|dispensad[ao]s?\b|dispensa-se|\bsem (a )?(necessidade|exigencia|obrigatoriedade)|inaplicavel/';

    private const string OBRIGA = '/\bdever|obrigatori|exig|necessari|comprova|apresenta|sera (realizad|submetid|convocad|aplicad)|convocad|indispensavel|requisito|mediante|habilitacao/';

    /** Descreve função do sistema ("o módulo deverá permitir agendar vistorias"), não obrigação de quem participa. */
    private const string FUNCAO = '/(modulo|sistema|solucao|software|plataforma|ferramenta|aplicativo)s? (deve\w*|precisa\w*|permit\w*)[^.;]{0,40}(permitir|possibilitar|dispor|conter|contar|oferecer|prever|registrar|gerenciar|controlar)/';

    /** Campo => [termo, o que torna a frase um "sim" (null = OBRIGA), o que a torna um "não" além da dispensa, o que a deixa sem conclusão]. */
    private const array REGRAS = [
        'exige_atestado' => ['/(atestad|declarac|certida)\w*[^.;]{0,60}(capacidade|aptidao|capacitacao)[^.;]{0,25}tecnic\w*|atestad\w* (tecnic|de desempenho|de fornecimento)\w*|comprovacao de (aptidao|capacidade tecnica)/', '/\bdever|obrigatori|exig|necessari|comprov|apresenta|emitid|expedid|fornecid|qualificacao tecnic/', null],
        'exige_prova_conceito' => ['/prova\w* de conceito|\bpoc\b|(demonstracao|amostra|teste de conformidade) (tecnica )?d[aoe] (sistema|solucao|software|aplica)\w*/', '/\bdever|obrigatori|sera (realizad|submetid|convocad|aplicad|exigid)|serao (realizad|submetid|convocad|exigid)|convocad|submeter|desclassific|reprovad|aprovad/', null],
        'exige_visita_tecnica' => ['/(visita|vistoria)s? (tecnica|previa|in loco|ao local|as instalacoes|facultativa|obrigatoria)|(realizacao|atestado|declaracao|termo) d[ae] (visita|vistoria)/', '/(visita|vistoria)[^.;]{0,80}(obrigatori|indispensavel|imprescindivel)|obrigatori\w*[^.;]{0,60}(visita|vistoria)|devera[^.;]{0,40}(realizar|efetuar|fazer|agendar)[^.;]{0,30}(visita|vistoria)/', '/facultativ|facultad|opcional|\bpodera|nao obrigatori|se (assim )?(desejar|quiser|entender)|caso (queira|deseje|opte|entenda)|assegurad|direito de|declaracao[^.;]{0,60}(conheciment|dispens|renunci|nao realiz)/', '/facultad\w* (ao|a) (pregoeir|agente|administra|comissao|contratante)/'],
        'exige_presencial' => ['/(atendimento|suporte|treinamento|capacitacao|implantacao|manutencao|servicos?|visitas?|comparecimento|avaliacao tecnica)[^.;]{0,60}\b(presencia\w+|in loco)\b/', '/\bdever|obrigatori|sera\b|serao\b|exig|necessari/', '/exclusivamente (de forma )?remot|100% remot|integralmente remot/', '/presencia\w+[^.;]{0,20}\b(ou|e\/ou)\b[^.;]{0,20}(remot|distancia|on-?line|virtua|ead)|(remot\w*|distancia|on-?line|virtua\w*|ead)[^.;]{0,20}\b(ou|e\/ou)\b[^.;]{0,20}presencia|cidada|autoatendimento|presencia\w+ (e )?permitid/'],
        'exige_registro_especifico' => ['/\b(crea|cau|cra|crq|cft|inpi)\b|(registro|homologa\w*|certifica\w*)[^.;]{0,60}\banatel\b|(registro|inscricao)[^.;]{0,40}(entidade|conselho|orgao)[^.;]{0,20}(profissional|classe|competente)/', '/\bdever|obrigatori|exig|necessari|comprova|apresent|plena validade|requisito|mediante/', null],
        'exclusivo_me_epp' => [
            '/exclusiv\w*[^.;]{0,90}(microempresa|micro empresa|\bme ?(\/|e|-) ?epp|pequeno porte)|(microempresa|\bme ?(\/|e|-) ?epp|pequeno porte)[^.;]{0,60}\bexclusiv\w*/',
            '/(participacao|licitacao|certame|disputa|contratacao|pregao|dispensa)[^.;]{0,40}\bexclusiv|destinad\w+ exclusiv/',
            '/ampla (concorrencia|participacao|disputa)|\bsem exclusividade|\bexclusiv[^.;:]{0,60}: ?nao\b|\bnao (e|sera|serao|ha|havera|sendo|esta)\b[^.;]{0,50}exclusiv/',
            // Instruções padrão de preenchimento, que valem para qualquer edital.
            '/n?os? ite(m|ns) (nao )?(exclusiv|em que)|para os? (item|itens|lotes?|grupos?)( ou (grupos?|lotes?|itens))? de participacao exclusiva|itens nao exclusiv|assinalacao|hipoteses|nao for exclusiv/',
        ],
        'beneficio_me_epp_local' => ['/(microempresa|me ?[\/e] ?epp|pequeno porte)[^.;]{0,160}(sediad\w+|ambito) (local|regional|n[oa] (municipio|regiao))|(sediad\w+|ambito) (local|regional|n[oa] (municipio|regiao))[^.;]{0,120}(microempresa|me ?[\/e] ?epp|pequeno porte)/', '/prioridade|preferencia|exclusiv|assegurad|dever|sera\b/', null],
        'margem_preferencia' => ['/marge\w* de preferencia/', '/sera (aplicad|concedid|assegurad|observad)|aplica-se|fica estabelecid|havera/', null, '/desempate|fizerem jus/'],
    ];

    /** Dados que não são sim ou não: o valor lido vai em "detalhe". */
    private const array DADOS = [
        'prazo_execucao' => '/prazo[^.;]{0,14}\b(?:execucao|entrega|conclusao|implantacao|implementacao)\b[^.;]{0,110}?\b(?<detalhe>\d{1,4} ?(?:\([^)]{1,40}\) ?)?(?:dias?(?: (?:uteis|corridos))?|mes(?:es)?|semanas?|anos?))\b/',
        'data_sessao' => '/(?:sessao(?: publica)?|abertura (?:da sessao|das propostas|do certame)|data da disputa|inicio da disputa)[^;]{0,80}?(?<detalhe>\d{1,2}[\/.]\d{1,2}[\/.]20\d{2}(?:.{0,25}?\b\d{1,2} ?[:h](?:\d{2})?h?)?)/',
        'tempo_experiencia' => '/(?:experiencia|atestad\w*|comprova\w*)[^.;]{0,140}?(?:minim\w*|pelo menos|no minimo|nao inferior a|igual ou superior a)[^.;]{0,40}?\b(?<detalhe>\d{1,3} ?(?:\([^)]{1,40}\) ?)?(?:anos?|mes(?:es)?))\b/',
    ];

    private const array DOCUMENTOS = [
        TipoDocumento::ContratoSocial->value => '/contrato social|ato constitutivo|estatuto social/',
        TipoDocumento::Cnpj->value => '/(inscricao|comprovante|prova|cartao)[^.;]{0,50}(\bcnpj\b|cadastro nacional d[ae] pessoas? juridicas?)/',
        TipoDocumento::Sicaf->value => '/\bsicaf\b/',
        TipoDocumento::CndFederal->value => '/fazenda (publica )?(nacional|federal)|tributos federais|tributarios federais|divida ativa da uniao/',
        TipoDocumento::CndEstadual->value => '/(regularidade|certida\w+|debitos)[^.;]{0,120}(fazendas?[^.;]{0,40}estadua|tributos estaduais|secretaria da fazenda do estado|\bicms\b)/',
        TipoDocumento::CndMunicipal->value => '/(regularidade|certida\w+|debitos)[^.;]{0,140}(fazendas?[^.;]{0,60}municipa|tributos municipais|\biss\b|\bissqn\b)/',
        TipoDocumento::Fgts->value => '/(regularidade|certificado|certida\w+)[^.;]{0,100}(\bfgts\b|fundo de garantia)/',
        TipoDocumento::Cndt->value => '/\bcndt\b|debitos trabalhistas|(regularidade|debitos|certida\w+)[^.;]{0,80}justica do trabalho/',
        TipoDocumento::Falencia->value => '/certida\w+[^.;]{0,80}(falencia|recuperacao judicial|concordata)/',
        TipoDocumento::Balanco->value => '/balancos? patrimonia/',
        TipoDocumento::Atestado->value => self::REGRAS['exige_atestado'][0],
        TipoDocumento::DeclaracaoMenor->value => '/menor(es)? de (18|dezoito|16|dezesseis)|xxxiii do art/',
    ];

    /**
     * @return array{exigencias: array<string, string>, achados: list<array{campo: string, valor: string|null, detalhe: string|null, trecho: string, documento: string, pagina: int|null}>, documentos: list<array{tipo: string, trecho: string, documento: string, pagina: int|null}>}
     */
    public function detectar(Trechos $trechos): array
    {
        $achados = [];
        foreach (self::REGRAS as $campo => $regra) {
            if ($achado = $this->exigencia($trechos, ...$regra)) {
                $achados[] = ['campo' => $campo] + $achado;
            }
        }
        foreach (self::DADOS as $campo => $padrao) {
            foreach ($trechos->procurar($padrao) as $t) {
                if (preg_match('/consorc|antecedencia|impossibilidade/', $t['frase'])) {
                    continue; // Prazo do consórcio ou de aviso, não do serviço.
                }
                $achados[] = ['campo' => $campo, 'valor' => null, 'detalhe' => trim($t['casamento']['detalhe'])] + $this->origem($t);
                break;
            }
        }
        $valores = array_column($achados, 'valor', 'campo');
        $nada = Exigencia::NaoIdentificado->value;
        $presenca = [$valores['exige_visita_tecnica'] ?? $nada, $valores['exige_presencial'] ?? $nada];

        $documentos = [];
        foreach (self::DOCUMENTOS as $tipo => $padrao) {
            if ($tipo === TipoDocumento::Atestado->value && ($valores['exige_atestado'] ?? null) === Exigencia::Nao->value) {
                continue;
            }
            foreach ($trechos->procurar($padrao) as $t) {
                $documentos[] = ['tipo' => $tipo] + $this->origem($t);
                break;
            }
        }
        if (($valores['exige_registro_especifico'] ?? null) === Exigencia::Sim->value) {
            $registro = $achados[array_search('exige_registro_especifico', array_column($achados, 'campo'), true)];
            $documentos[] = ['tipo' => TipoDocumento::RegistroConselho->value] + $this->origem($registro);
        }

        return [
            'exigencias' => [
                'exige_atestado' => $valores['exige_atestado'] ?? $nada,
                'exige_prova_conceito' => $valores['exige_prova_conceito'] ?? $nada,
                // A coluna une visita e atendimento: "não" só quando o edital descarta os dois.
                'exige_visita_presencial' => match (true) {
                    in_array(Exigencia::Sim->value, $presenca, true) => Exigencia::Sim->value,
                    $presenca === [Exigencia::Nao->value, Exigencia::Nao->value] => Exigencia::Nao->value,
                    default => $nada,
                },
                'exige_registro_especifico' => $valores['exige_registro_especifico'] ?? $nada,
                'beneficio_me_epp_local' => $valores['beneficio_me_epp_local'] ?? $nada,
            ],
            'achados' => $achados,
            'documentos' => $documentos,
        ];
    }

    /** @return array{valor: string, detalhe: null, trecho: string, documento: string, pagina: int|null}|null */
    private function exigencia(Trechos $trechos, string $termo, ?string $sim, ?string $nao, ?string $neutro = null): ?array
    {
        $primeiros = [];
        foreach ($trechos->procurar($termo) as $t) {
            $valor = match (true) {
                // Várias perguntas na mesma linha de um formulário: não dá para saber de qual é a caixa marcada.
                substr_count($t['frase'], '?') > 1 => Exigencia::NaoIdentificado,
                (bool) preg_match('/\( ?x? ?\)/', $t['frase']) => $this->marcada($t['frase']),
                // Pergunta de formulário sem caixa marcada: a resposta está em outro ponto da página.
                str_contains($t['frase'], '?'), (bool) preg_match(self::FUNCAO, $t['frase']) => Exigencia::NaoIdentificado,
                $neutro && preg_match($neutro, $t['frase']) => Exigencia::NaoIdentificado,
                (bool) preg_match(self::CONDICIONAL, $t['frase']) && ! ($nao && preg_match($nao, $t['frase'])) => Exigencia::NaoIdentificado,
                (bool) preg_match(self::DISPENSA, $t['frase']), $nao && preg_match($nao, $t['frase']) => Exigencia::Nao,
                (bool) preg_match($sim ?? self::OBRIGA, $t['frase']) => Exigencia::Sim,
                default => Exigencia::NaoIdentificado,
            };
            $primeiros[$valor->value] ??= $t;
        }
        if ($primeiros === []) {
            return null;
        }
        $claros = array_diff(array_keys($primeiros), [Exigencia::NaoIdentificado->value]);
        $valor = count($claros) === 1 ? reset($claros) : Exigencia::NaoIdentificado->value;

        return ['valor' => $valor, 'detalhe' => null] + $this->origem($primeiros[$valor] ?? $primeiros[Exigencia::Sim->value]);
    }

    /** Formulário com caixas "( ) Não ( X ) Sim": vale a marcada. Sem sim ou não ao lado do X, não dá para afirmar. */
    private function marcada(string $frase): Exigencia
    {
        return preg_match('/\( ?x ?\) ?(sim|nao)\b/', $frase, $m) ? Exigencia::from($m[1]) : Exigencia::NaoIdentificado;
    }

    /**
     * @param  array<string, mixed>  $t
     * @return array{trecho: string, documento: string, pagina: int|null}
     */
    private function origem(array $t): array
    {
        return ['trecho' => $t['trecho'], 'documento' => $t['documento'], 'pagina' => $t['pagina']];
    }
}
