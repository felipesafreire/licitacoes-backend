<?php

namespace App\Modules\Contratos\Application;

use App\Modules\Classificacoes\Application\Triagem;
use App\Modules\Contratacoes\Application\RegistroInvalido;
use App\Modules\Contratacoes\Application\ResultadoGravacao;
use App\Modules\Contratacoes\Models\Contratacao;
use App\Modules\Contratacoes\Models\Orgao;
use App\Modules\Contratos\Models\Contrato;
use App\Modules\Contratos\Models\Fornecedor;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

/** Guarda só contratos de software: ligados a uma candidata ou aprovados pela triagem do próprio objeto. */
final class GravarContrato
{
    public function __construct(private readonly Triagem $triagem) {}

    /** @param array<string, mixed> $raw */
    public function executar(array $raw): ResultadoGravacao
    {
        foreach (['numeroControlePNCP', 'niFornecedor', 'objetoContrato', 'orgaoEntidade.cnpj'] as $campo) {
            if (blank(Arr::get($raw, $campo))) {
                throw new RegistroInvalido('Contrato '.($raw['numeroControlePNCP'] ?? 'sem número')." sem {$campo}");
            }
        }

        $compra = $raw['numeroControlePncpCompra'] ?? null;
        $contratacao = $compra ? Contratacao::with('classificacao')->where('numero_controle_pncp', $compra)->where('candidata', true)->first() : null;
        $triagem = $contratacao ? null : $this->triagem->avaliar($raw['objetoContrato']);
        if ($triagem && ! $triagem->candidata) {
            return ResultadoGravacao::Igual;
        }

        return DB::transaction(function () use ($raw, $compra, $contratacao, $triagem) {
            $contrato = Contrato::updateOrCreate(['numero_controle_pncp' => $raw['numeroControlePNCP']], [
                'numero_controle_compra' => $compra,
                'orgao_id' => Orgao::firstOrCreate(['cnpj' => $raw['orgaoEntidade']['cnpj']], [
                    'razao_social' => $raw['orgaoEntidade']['razaoSocial'] ?? $raw['orgaoEntidade']['cnpj'],
                    'esfera' => $raw['orgaoEntidade']['esferaId'] ?? null,
                    'poder' => $raw['orgaoEntidade']['poderId'] ?? null,
                ])->id,
                'fornecedor_id' => Fornecedor::updateOrCreate(['documento' => $raw['niFornecedor']], [
                    'tipo_pessoa' => $raw['tipoPessoa'] ?? null,
                    'nome' => $raw['nomeRazaoSocialFornecedor'] ?? 'Não informado',
                ])->id,
                'objeto' => $raw['objetoContrato'],
                'categoria' => $triagem ? $triagem->categoria->value : ($contratacao->classificacao->categoria ?? $contratacao->triagem_categoria),
                'uf' => $raw['unidadeOrgao']['ufSigla'] ?? null,
                'municipio_nome' => $raw['unidadeOrgao']['municipioNome'] ?? null,
                'valor' => $raw['valorGlobal'] ?? $raw['valorInicial'] ?? null,
                'data_assinatura' => $raw['dataAssinatura'] ?? null,
                'vigencia_inicio' => $raw['dataVigenciaInicio'] ?? null,
                'vigencia_fim' => $raw['dataVigenciaFim'] ?? null,
                'raw' => $raw,
            ]);

            return match (true) {
                $contrato->wasRecentlyCreated => ResultadoGravacao::Nova,
                $contrato->wasChanged() => ResultadoGravacao::Alterada,
                default => ResultadoGravacao::Igual,
            };
        });
    }
}
