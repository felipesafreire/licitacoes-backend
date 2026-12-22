<?php

namespace App\Modules\Contratacoes\Application;

use App\Modules\Classificacoes\Application\Triagem;
use App\Modules\Contratacoes\Models\Contratacao;
use App\Modules\Contratacoes\Models\Orgao;
use App\Modules\Monitoramento\Application\Jobs\EnriquecerContratacao;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class GravarContratacao
{
    private const array CAMPOS_ACOMPANHADOS = ['situacao_nome', 'data_abertura', 'data_encerramento', 'valor_estimado', 'valor_homologado', 'objeto'];

    public function __construct(private readonly Triagem $triagem) {}

    /** @param array<string, mixed> $raw */
    public function executar(array $raw): ResultadoGravacao
    {
        foreach (['numeroControlePNCP', 'objetoCompra', 'anoCompra', 'sequencialCompra', 'modalidadeId', 'situacaoCompraId', 'orgaoEntidade.cnpj'] as $campo) {
            if (blank(Arr::get($raw, $campo))) {
                throw new RegistroInvalido('Contratação '.($raw['numeroControlePNCP'] ?? 'sem número')." sem {$campo}");
            }
        }

        try {
            return $this->gravar($raw);
        } catch (UniqueConstraintViolationException) {
            // Outro worker inseriu a mesma contratação entre a leitura e a gravação.
            return $this->gravar($raw);
        }
    }

    /** @param array<string, mixed> $raw */
    private function gravar(array $raw): ResultadoGravacao
    {
        return DB::transaction(function () use ($raw) {
            $atual = Contratacao::where('numero_controle_pncp', $raw['numeroControlePNCP'])->lockForUpdate()->first();
            $atualizadaEm = $this->data($raw['dataAtualizacaoGlobal'] ?? $raw['dataAtualizacao'] ?? null);
            $hash = $this->hash($raw);

            if ($atual && $atual->hash_conteudo === $hash) {
                return ResultadoGravacao::Igual;
            }
            if ($atual && $atualizadaEm && $atual->data_atualizacao_pncp?->gt($atualizadaEm)) {
                return ResultadoGravacao::Igual;
            }

            $dados = $this->mapear($raw) + ['hash_conteudo' => $hash, 'data_atualizacao_pncp' => $atualizadaEm];
            $triagem = $this->triagem->avaliar(trim($dados['objeto'].' '.$dados['informacao_complementar']));
            $dados += [
                'candidata' => $triagem->candidata,
                'triagem_categoria' => $triagem->categoria->value,
                'triagem_termos' => $triagem->termos,
            ];

            if ($atual) {
                $this->registrarAlteracoes($atual, $dados);
                $atual->update($dados);
                $contratacao = $atual;
            } else {
                $contratacao = Contratacao::create($dados);
            }
            if ($contratacao->candidata) {
                EnriquecerContratacao::dispatch($contratacao->id)->afterCommit();
            }

            return $atual ? ResultadoGravacao::Alterada : ResultadoGravacao::Nova;
        });
    }

    /**
     * @param  array<string, mixed>  $raw
     * @return array<string, mixed>
     */
    private function mapear(array $raw): array
    {
        $orgao = $raw['orgaoEntidade'];
        $unidade = $raw['unidadeOrgao'] ?? [];

        return [
            'numero_controle_pncp' => $raw['numeroControlePNCP'],
            'orgao_id' => Orgao::updateOrCreate(['cnpj' => $orgao['cnpj']], [
                'razao_social' => $orgao['razaoSocial'] ?? $orgao['cnpj'],
                'esfera' => $orgao['esferaId'] ?? null,
                'poder' => $orgao['poderId'] ?? null,
            ])->id,
            'ano' => $raw['anoCompra'],
            'sequencial' => $raw['sequencialCompra'],
            'unidade_nome' => $unidade['nomeUnidade'] ?? null,
            'uf' => $unidade['ufSigla'] ?? null,
            'municipio_ibge' => isset($unidade['codigoIbge']) ? (int) $unidade['codigoIbge'] : null,
            'municipio_nome' => $unidade['municipioNome'] ?? null,
            'modalidade_id' => $raw['modalidadeId'],
            'modalidade_nome' => $raw['modalidadeNome'] ?? "Modalidade {$raw['modalidadeId']}",
            'situacao_id' => (int) $raw['situacaoCompraId'],
            'situacao_nome' => $raw['situacaoCompraNome'] ?? "Situação {$raw['situacaoCompraId']}",
            'processo' => $raw['processo'] ?? null,
            'objeto' => $raw['objetoCompra'],
            'informacao_complementar' => $raw['informacaoComplementar'] ?? null,
            'valor_estimado' => $raw['valorTotalEstimado'] ?? null,
            'valor_homologado' => $raw['valorTotalHomologado'] ?? null,
            'srp' => (bool) ($raw['srp'] ?? false),
            'data_publicacao' => $this->data($raw['dataPublicacaoPncp'] ?? null),
            'data_abertura' => $this->data($raw['dataAberturaProposta'] ?? null),
            'data_encerramento' => $this->data($raw['dataEncerramentoProposta'] ?? null),
            'link_origem' => $raw['linkSistemaOrigem'] ?? null,
            'raw' => $raw,
        ];
    }

    /** @param array<string, mixed> $dados */
    private function registrarAlteracoes(Contratacao $atual, array $dados): void
    {
        foreach (self::CAMPOS_ACOMPANHADOS as $campo) {
            $de = $atual->getAttribute($campo);
            $para = $dados[$campo];
            if ($de != $para) {
                $atual->alteracoes()->create(['campo' => $campo, 'de' => $de, 'para' => $para, 'detectada_em' => now()]);
            }
        }
    }

    private function data(?string $valor): ?Carbon
    {
        return blank($valor) ? null : Carbon::parse($valor);
    }

    /** @param array<string, mixed> $raw */
    private function hash(array $raw): string
    {
        return hash('sha256', (string) json_encode(Arr::sortRecursive(Arr::except($raw, ['dataAtualizacao', 'dataAtualizacaoGlobal']))));
    }
}
