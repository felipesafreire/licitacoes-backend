<?php

namespace App\Modules\Classificacoes\Application\Jobs;

use App\Modules\Classificacoes\Application\ControleDeOrcamento;
use App\Modules\Classificacoes\Domain\ClassificadorIA;
use App\Modules\Classificacoes\Domain\IaIndisponivel;
use App\Modules\Classificacoes\Domain\RespostaInvalida;
use App\Modules\Classificacoes\Domain\ValidadorDaResposta;
use App\Modules\Classificacoes\Models\Classificacao;
use App\Modules\Classificacoes\Models\ConfiguracaoIa;
use App\Modules\Contratacoes\Models\Contratacao;
use App\Modules\Editais\Application\TextoDoEdital;
use App\Modules\Editais\Domain\Documento;
use App\Modules\Editais\Domain\Trechos;
use App\Modules\PerfisDeBusca\Application\AvaliarContratacao;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;

final class ClassificarContratacao implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    private const int MAX_CARACTERES = 200_000;

    /** Depois disso, a mesma entrada só é tentada de novo por pedido explícito. */
    private const int MAX_ERROS = 3;

    public int $tries = 5;

    public int $timeout = 110;

    public int $uniqueFor = 3600;

    public function __construct(public readonly int $contratacaoId, public readonly bool $forcar = false) {}

    public function uniqueId(): string
    {
        return (string) $this->contratacaoId;
    }

    /** @return list<int> */
    public function backoff(): array
    {
        return [30, 120, 600, 1800];
    }

    public function handle(ClassificadorIA $ia, ControleDeOrcamento $orcamento, ValidadorDaResposta $validador, AvaliarContratacao $avaliar, TextoDoEdital $edital): void
    {
        $contratacao = Contratacao::with('itens')->findOrFail($this->contratacaoId);

        try {
            if ($orcamento->impedimento() === null) {
                $this->classificar($contratacao, $ia, $orcamento, $validador, $edital->documentos($contratacao->id));
            }
        } finally {
            // Sem IA a oportunidade ainda aparece, pontuada pela triagem.
            $avaliar->executar($contratacao);
        }
    }

    /**
     * @param  list<Documento>  $documentos
     *
     * @throws IaIndisponivel
     */
    private function classificar(Contratacao $contratacao, ClassificadorIA $ia, ControleDeOrcamento $orcamento, ValidadorDaResposta $validador, array $documentos): void
    {
        $modelo = ConfiguracaoIa::atual()->modelo;
        $texto = $this->texto($contratacao, $documentos);
        $hash = hash('sha256', implode('|', [$modelo, $ia->versaoPrompt(), $texto]));
        $anteriores = Classificacao::where('contratacao_id', $contratacao->id)->where('hash_entrada', $hash);
        if (! $this->forcar && ((clone $anteriores)->where('atual', true)->exists() || (clone $anteriores)->where('status', Classificacao::ERRO)->count() >= self::MAX_ERROS)) {
            return;
        }

        $resposta = $ia->classificar($texto, $modelo);
        $registro = [
            'contratacao_id' => $contratacao->id,
            'modelo' => $resposta->modelo,
            'versao_prompt' => $ia->versaoPrompt(),
            'texto_analisado' => $texto,
            'hash_entrada' => $hash,
            'resposta' => $resposta->dados,
            'tokens_entrada' => $resposta->tokensEntrada,
            'tokens_saida' => $resposta->tokensSaida,
            'custo_usd' => $orcamento->custo($modelo, $resposta->tokensEntrada, $resposta->tokensSaida),
        ];

        try {
            if ($resposta->dados === null) {
                throw new RespostaInvalida((string) $resposta->problema);
            }
            $registro += $this->comOrigem($validador->validar($resposta->dados, $texto), new Trechos($documentos));
        } catch (RespostaInvalida $e) {
            report($e);
            Classificacao::create($registro + ['status' => Classificacao::ERRO, 'erro' => $e->getMessage()]);

            return;
        }

        DB::transaction(function () use ($contratacao, $registro) {
            Contratacao::whereKey($contratacao->id)->lockForUpdate()->first(['id']);
            Classificacao::where('contratacao_id', $contratacao->id)->where('atual', true)->update(['atual' => false]);
            Classificacao::create($registro + ['status' => Classificacao::OK, 'atual' => true]);
        });
    }

    /**
     * A IA cita o trecho; quem aponta documento e página é a busca no texto.
     *
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    private function comOrigem(array $dados, Trechos $trechos): array
    {
        $dados['analise']['origens'] = array_filter(array_map($trechos->localizar(...), $dados['evidencias']));
        $dados['analise']['requisitos_eliminatorios'] = array_map(
            fn (array $r) => $r + ($trechos->localizar($r['trecho']) ?? ['documento' => null, 'pagina' => null]),
            $dados['analise']['requisitos_eliminatorios'],
        );

        return $dados;
    }

    /** @param list<Documento> $documentos */
    private function texto(Contratacao $c, array $documentos): string
    {
        $itens = $c->itens->map(fn ($i) => "- {$i->descricao}")->implode("\n");

        return mb_substr(trim(implode("\n\n", array_filter([
            "Modalidade: {$c->modalidade_nome}",
            "Objeto: {$c->objeto}",
            $c->informacao_complementar ? "Informações complementares: {$c->informacao_complementar}" : null,
            $itens !== '' ? "Itens:\n{$itens}" : null,
            ...array_map(fn (Documento $d) => "Documento \"{$d->nome}\":\n".trim(implode("\n", $d->paginas)), $documentos),
        ]))), 0, self::MAX_CARACTERES);
    }
}
