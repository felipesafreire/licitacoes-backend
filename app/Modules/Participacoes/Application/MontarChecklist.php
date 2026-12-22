<?php

namespace App\Modules\Participacoes\Application;

use App\Modules\Editais\Models\LeituraEdital;
use App\Modules\Participacoes\Domain\TipoDocumento;
use App\Modules\Participacoes\Models\ChecklistItem;
use App\Modules\Participacoes\Models\Participacao;

final class MontarChecklist
{
    /** O que o edital pede, com a origem, mais os documentos que a lei costuma pedir e não foram localizados nele. */
    public function criar(Participacao $participacao): void
    {
        $this->doEdital($participacao);
        foreach (TipoDocumento::padrao() as $tipo) {
            $this->incluir($participacao, $tipo, 'padrao');
        }
    }

    /** O edital foi lido depois que a participação começou. */
    public function completar(int $contratacaoId): void
    {
        Participacao::where('contratacao_id', $contratacaoId)->get()->each($this->doEdital(...));
    }

    private function doEdital(Participacao $participacao): void
    {
        $leitura = LeituraEdital::where('contratacao_id', $participacao->contratacao_id)->first();
        foreach ($leitura->documentos_exigidos ?? [] as $d) {
            $origem = ['trecho' => $d['trecho'], 'documento' => $d['documento'], 'pagina' => $d['pagina']];
            $this->incluir($participacao, TipoDocumento::from($d['tipo']), 'edital', $origem);
            ChecklistItem::where('participacao_id', $participacao->id)->where('tipo', $d['tipo'])->update(['origem' => 'edital'] + $origem);
        }
    }

    /** @param array<string, mixed> $origem */
    private function incluir(Participacao $participacao, TipoDocumento $tipo, string $de, array $origem = []): void
    {
        $agora = now();
        // O índice único por tipo torna a repetição inofensiva e preserva o que já foi marcado.
        ChecklistItem::insertOrIgnore([
            'participacao_id' => $participacao->id, 'tipo' => $tipo->value, 'descricao' => $tipo->nome(), 'origem' => $de,
            'created_at' => $agora, 'updated_at' => $agora,
        ] + $origem);
    }
}
