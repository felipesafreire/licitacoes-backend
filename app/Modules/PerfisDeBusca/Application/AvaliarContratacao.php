<?php

namespace App\Modules\PerfisDeBusca\Application;

use App\Modules\Alertas\Application\AlertarOportunidade;
use App\Modules\Classificacoes\Domain\Categoria;
use App\Modules\Classificacoes\Domain\Exigencia;
use App\Modules\Contratacoes\Models\Contratacao;
use App\Modules\Empresas\Models\Atestado;
use App\Modules\Empresas\Models\Empresa;
use App\Modules\PerfisDeBusca\Domain\CalculadoraDeScore;
use App\Modules\PerfisDeBusca\Domain\DadosDoScore;
use App\Modules\PerfisDeBusca\Models\Avaliacao;
use App\Modules\PerfisDeBusca\Models\Municipio;
use App\Modules\PerfisDeBusca\Models\PerfilBusca;
use Illuminate\Support\Collection;

/** Pontua uma contratação para cada perfil. Registrada como "scoped" para reaproveitar perfis e regiões no lote. */
final class AvaliarContratacao
{
    /** @var Collection<int, PerfilBusca>|null */
    private ?Collection $perfis = null;

    /** @var array<int, array<int, true>> */
    private array $regioes = [];

    /** @var array<int, list<string>> */
    private array $atestados = [];

    public function __construct(private readonly CalculadoraDeScore $calculadora, private readonly AlertarOportunidade $alertar) {}

    public function executar(Contratacao $contratacao, bool $alertar = true): void
    {
        // Relê: o mesmo objeto pode ter acabado de ganhar classificação ou leitura.
        $contratacao->load(['classificacao', 'leitura']);
        $this->perfis ??= PerfilBusca::whereIn('empresa_id', Empresa::where('ativa', true)->select('id'))->get();
        foreach ($this->perfis as $perfil) {
            $avaliacao = $this->avaliar($perfil, $contratacao);
            if ($alertar) {
                $this->alertar->executar($perfil, $contratacao, $avaliacao);
            }
        }
    }

    private function avaliar(PerfilBusca $perfil, Contratacao $c): Avaliacao
    {
        $ia = $c->classificacao;
        $categoria = Categoria::from($ia->categoria ?? $c->triagem_categoria ?? Categoria::Outros->value);
        $valor = $c->valor_estimado ?: null; // O PNCP usa 0 para orçamento sigiloso.

        $dados = new DadosDoScore(
            categoria: $categoria,
            scoreIa: $ia?->score_aderencia,
            naRegiao: isset($this->regiao($perfil)[$c->municipio_ibge ?? 0]),
            aceitaBrasilTodo: $perfil->brasil_todo,
            valorConhecido: $valor !== null,
            valorNaFaixa: $valor !== null && $valor >= ($perfil->valor_min ?? 0) && $valor <= ($perfil->valor_max ?? INF),
            horasAteEncerrar: $c->situacao_id !== Contratacao::DIVULGADA ? 0.0 : ($c->data_encerramento ? now()->diffInHours($c->data_encerramento) : null),
            complexidade: $ia?->complexidade_estimada,
            provaConceito: $c->exigencia('exige_prova_conceito'),
            registro: $c->exigencia('exige_registro_especifico'),
            presencial: $c->exigencia('exige_visita_presencial'),
            atestado: $c->exigencia('exige_atestado'),
            temAtestadoCompativel: in_array($categoria->value, $this->atestados($perfil), true),
        );
        $score = $this->calculadora->calcular($dados, $perfil->pesos);

        return Avaliacao::updateOrCreate(
            ['perfil_busca_id' => $perfil->id, 'contratacao_id' => $c->id],
            ['score' => $score->total, 'parcelas' => $score->parcelas, 'compativel' => $this->compativel($perfil, $c, $dados)],
        );
    }

    private function compativel(PerfilBusca $perfil, Contratacao $c, DadosDoScore $d): bool
    {
        return in_array($d->categoria->value, $perfil->categorias, true)
            && ($d->naRegiao || $perfil->brasil_todo)
            && ($d->valorNaFaixa || ! $d->valorConhecido)
            && ($perfil->modalidades === [] || in_array($c->modalidade_id, $perfil->modalidades, true))
            && ! ($perfil->ocultar_atestado && $d->atestado === Exigencia::Sim && ! $d->temAtestadoCompativel)
            && ! ($perfil->ocultar_prova_conceito && $d->provaConceito === Exigencia::Sim)
            && ! ($perfil->ocultar_presencial && $d->presencial === Exigencia::Sim && ! $d->naRegiao);
    }

    /** @return array<int, true> códigos IBGE da região prioritária */
    private function regiao(PerfilBusca $perfil): array
    {
        return $this->regioes[$perfil->id] ??= (function () use ($perfil) {
            $codigos = $perfil->municipios;
            if ($perfil->raio_km > 0) {
                $centros = Municipio::findMany($codigos);
                $proximos = Municipio::whereNotNull('latitude')->get()->filter(
                    fn (Municipio $m) => $centros->contains(fn (Municipio $c) => ($d = $c->distanciaKm($m)) !== null && $d <= $perfil->raio_km),
                );
                $codigos = [...$codigos, ...$proximos->modelKeys()];
            }

            return array_fill_keys($codigos, true);
        })();
    }

    /** @return list<string> */
    private function atestados(PerfilBusca $perfil): array
    {
        return $this->atestados[$perfil->empresa_id] ??= array_values(Atestado::where('empresa_id', $perfil->empresa_id)->get()->flatMap(fn (Atestado $a) => $a->categorias)->unique()->all());
    }
}
