<?php

namespace App\Modules\Participacoes\Application;

use App\Modules\Contratacoes\Models\Item;
use App\Modules\Empresas\Models\Atestado;
use App\Modules\Participacoes\Domain\Declaracao;
use App\Modules\Participacoes\Domain\TipoDocumento;
use App\Modules\Participacoes\Models\ChecklistItem;
use App\Modules\Participacoes\Models\DocumentoEmpresa;
use App\Modules\Participacoes\Models\Participacao;
use Dompdf\Dompdf;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use NumberFormatter;
use RuntimeException;
use ZipArchive;

/** Monta a proposta em PDF e o ZIP com tudo o que a pessoa leva para o portal. */
final class PacoteDaProposta
{
    /** @return list<array{numero: int, descricao: string, quantidade: string, unidade: string|null, estimado: float|null, preco: string|null, total: string|null}> */
    public function itens(Participacao $p): array
    {
        $precos = $p->proposta['precos'] ?? [];

        return array_values($p->contratacao->itens->sortBy('numero')->map(function (Item $i) use ($precos) {
            // Item sem quantidade no PNCP é um serviço único.
            $quantidade = (string) ($i->quantidade ?: '1');
            $preco = $precos[$i->numero] ?? null;

            return [
                'numero' => (int) $i->numero,
                'descricao' => $i->descricao,
                'quantidade' => $quantidade,
                'unidade' => $i->unidade_medida,
                'estimado' => (float) $i->valor_unitario_estimado ?: null,
                'preco' => $preco,
                'total' => $preco === null ? null : bcround(bcmul($quantidade, $preco, 8), 2),
            ];
        })->all());
    }

    /** @param list<array{total: string|null}> $itens */
    public function total(array $itens): string
    {
        return array_reduce($itens, fn (string $soma, array $i) => bcadd($soma, $i['total'] ?? '0', 2), '0.00');
    }

    public function pdf(Participacao $p): string
    {
        $itens = array_values(array_filter($this->itens($p), fn (array $i) => $i['preco'] !== null));
        $total = $this->total($itens);

        return $this->renderizar('propostas.proposta', $p, ['itens' => $itens, 'total' => $total, 'extenso' => $this->porExtenso($total), 'proposta' => $p->proposta]);
    }

    /** Caminho de um arquivo temporário; quem chama apaga. */
    public function zip(Participacao $p): string
    {
        $caminho = (string) tempnam(sys_get_temp_dir(), 'pacote');
        $zip = new ZipArchive;
        if ($zip->open($caminho, ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Não foi possível criar o pacote.');
        }
        $zip->addFromString('1-proposta.pdf', $this->pdf($p));
        $declaracoes = $this->declaracoes($p);
        if ($declaracoes !== []) {
            $zip->addFromString('2-declaracoes.pdf', $this->renderizar('propostas.declaracoes', $p, ['declaracoes' => $declaracoes]));
        }
        $documentos = $this->documentos($p);
        foreach ($documentos['incluidos'] as $i => $d) {
            $extensao = pathinfo($d['caminho'], PATHINFO_EXTENSION);
            $zip->addFile(Storage::disk('local')->path($d['caminho']), sprintf('documentos/%02d-%s.%s', $i + 1, Str::limit(Str::slug($d['nome']), 80, ''), $extensao));
        }
        $zip->addFromString('LEIA-ME.txt', view('propostas.leia-me', [
            'c' => $p->contratacao, 'temDeclaracoes' => $declaracoes !== [], 'faltam' => $documentos['faltam'], 'incluidos' => array_column($documentos['incluidos'], 'nome'),
        ])->render());
        if (! $zip->close()) {
            throw new RuntimeException('Não foi possível gravar o pacote.');
        }

        return $caminho;
    }

    /**
     * Os documentos do checklist que a empresa guardou e que valem até o encerramento.
     *
     * @return array{incluidos: list<array{nome: string, caminho: string}>, faltam: list<string>}
     */
    public function documentos(Participacao $p): array
    {
        $da = DocumentoEmpresa::where('empresa_id', $p->empresa_id)->whereNotNull('arquivo_caminho')->orderByRaw('validade desc nulls first')->get()
            ->filter(fn (DocumentoEmpresa $d) => $d->situacao($p->contratacao->data_encerramento) === 'valido' && Storage::disk('local')->exists((string) $d->arquivo_caminho));
        $incluidos = $faltam = [];
        foreach ($p->itens as $item) {
            /** @var ChecklistItem $item */
            $tipo = TipoDocumento::tryFrom((string) $item->getRawOriginal('tipo'));
            $achados = match ($tipo) {
                null, TipoDocumento::Outro => [],
                TipoDocumento::Atestado => Atestado::where('empresa_id', $p->empresa_id)->whereNotNull('arquivo_caminho')->get()
                    ->filter(fn (Atestado $a) => Storage::disk('local')->exists((string) $a->arquivo_caminho))
                    ->map(fn (Atestado $a) => ['nome' => "Atestado {$a->cliente}", 'caminho' => (string) $a->arquivo_caminho])->values()->all(),
                default => $da->filter(fn (DocumentoEmpresa $d) => $d->tipo === $tipo)->take(1)
                    ->map(fn (DocumentoEmpresa $d) => ['nome' => $d->nome(), 'caminho' => (string) $d->arquivo_caminho])->values()->all(),
            };
            // A declaração de menores sai pronta no PDF quando foi marcada.
            $declarada = $tipo === TipoDocumento::DeclaracaoMenor && in_array(Declaracao::Menor, $this->declaracoes($p), true);
            if ($achados === [] && ! $declarada) {
                $faltam[] = $item->descricao;
            }
            array_push($incluidos, ...$achados);
        }

        return ['incluidos' => $incluidos, 'faltam' => $faltam];
    }

    /** @return list<Declaracao> As que a empresa pode fazer: a de ME/EPP depende do porte informado. */
    public function opcoes(Participacao $p): array
    {
        return array_filter(Declaracao::cases(), fn (Declaracao $d) => $d !== Declaracao::MeEpp || ($p->empresa->dados_proposta['porte'] ?? null) !== 'demais');
    }

    /** @return list<Declaracao> */
    public function declaracoes(Participacao $p): array
    {
        return array_values(array_filter($this->opcoes($p), fn (Declaracao $d) => in_array($d->value, $p->proposta['declaracoes'] ?? [], true)));
    }

    public function porExtenso(string $valor): string
    {
        [$reais, $centavos] = array_map(intval(...), explode('.', bcadd($valor, '0', 2)));
        $f = new NumberFormatter('pt_BR', NumberFormatter::SPELLOUT);
        // "um milhão de reais", mas "um milhão e dois reais".
        $de = $reais >= 1_000_000 && $reais % 1_000_000 === 0 ? ' de' : '';
        $partes = [];
        if ($reais > 0 || $centavos === 0) {
            $partes[] = $f->format($reais).$de.($reais === 1 ? ' real' : ' reais');
        }
        if ($centavos > 0) {
            $partes[] = $f->format($centavos).($centavos === 1 ? ' centavo' : ' centavos');
        }

        return implode(' e ', $partes);
    }

    /** @param array<string, mixed> $dados */
    private function renderizar(string $modelo, Participacao $p, array $dados): string
    {
        // Sem acesso à rede; as fontes ficam na pasta temporária porque a de pacotes é só leitura em produção.
        $pdf = new Dompdf(['defaultFont' => 'DejaVu Sans', 'isRemoteEnabled' => false, 'fontCache' => sys_get_temp_dir(), 'tempDir' => sys_get_temp_dir()]);
        $pdf->loadHtml(view($modelo, $dados + ['c' => $p->contratacao, 'empresa' => $p->empresa->dados_proposta])->render(), 'UTF-8');
        $pdf->setPaper('A4');
        $pdf->render();

        return (string) $pdf->output();
    }
}
