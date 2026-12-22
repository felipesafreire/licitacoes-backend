<?php

namespace App\Modules\Editais\Application\Jobs;

use App\Modules\Classificacoes\Application\Jobs\ClassificarContratacao;
use App\Modules\Contratacoes\Models\Arquivo;
use App\Modules\Contratacoes\Models\Contratacao;
use App\Modules\Editais\Application\TextoDoEdital;
use App\Modules\Editais\Domain\ArquivoIlegivel;
use App\Modules\Editais\Domain\DetectorDeExigencias;
use App\Modules\Editais\Domain\SelecaoDeArquivos;
use App\Modules\Editais\Infrastructure\ExtratorDeTexto;
use App\Modules\Editais\Models\LeituraEdital;
use App\Modules\Monitoramento\Domain\FontePncp;
use App\Modules\Monitoramento\Domain\PncpIndisponivel;
use App\Modules\Monitoramento\Domain\PncpRequisicaoInvalida;
use App\Modules\Participacoes\Application\MontarChecklist;
use DateTimeInterface;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

/** Baixa, guarda e lê os documentos da licitação. Arquivo já lido não é baixado de novo. */
final class LerEdital implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $timeout = 900;

    public int $maxExceptions = 3;

    public int $uniqueFor = 7200;

    public function __construct(public readonly int $contratacaoId)
    {
        $this->onConnection('leitura');
    }

    public function uniqueId(): string
    {
        return (string) $this->contratacaoId;
    }

    /** Prazo em vez de contagem: a pausa do PNCP não pode esgotar as tentativas. */
    public function retryUntil(): DateTimeInterface
    {
        return now()->addDay();
    }

    public function handle(FontePncp $pncp, ExtratorDeTexto $extrator, DetectorDeExigencias $detector, TextoDoEdital $texto, MontarChecklist $checklist): void
    {
        $contratacao = Contratacao::with('arquivos')->findOrFail($this->contratacaoId);
        $escolhidos = SelecaoDeArquivos::escolher($contratacao->arquivos, fn (Arquivo $a) => SelecaoDeArquivos::prioridade($a->tipo, $a->titulo), config('radar.editais.max_arquivos'));

        try {
            foreach ($escolhidos as $arquivo) {
                $this->ler($arquivo, $pncp, $extrator);
            }
        } catch (PncpIndisponivel $e) {
            if (! $this->job) {
                throw $e;
            }
            $this->release($e->espera($this->attempts()));

            return;
        }

        $documentos = $texto->documentos($contratacao->id);
        $lido = $detector->detectar($texto->trechos($contratacao->id));
        LeituraEdital::updateOrCreate(['contratacao_id' => $contratacao->id], [
            'status' => $documentos === [] ? LeituraEdital::SEM_TEXTO : LeituraEdital::OK,
            'achados' => $lido['achados'],
            'documentos_exigidos' => $lido['documentos'],
            ...$lido['exigencias'],
        ]);
        $checklist->completar($contratacao->id);
        ClassificarContratacao::dispatch($contratacao->id);
    }

    /** Sem a leitura, a oportunidade ainda precisa de nota e alerta. */
    public function failed(): void
    {
        ClassificarContratacao::dispatch($this->contratacaoId);
    }

    /** @throws PncpIndisponivel */
    private function ler(Arquivo $arquivo, FontePncp $pncp, ExtratorDeTexto $extrator): void
    {
        if ($arquivo->leitura === Arquivo::LENDO) {
            // A tentativa anterior morreu neste arquivo: insistir derrubaria o leitor de novo.
            $arquivo->update(['leitura' => Arquivo::FALHOU, 'leitura_erro' => 'A leitura foi interrompida.']);
        }
        if ($arquivo->leitura !== null) {
            return;
        }

        $disco = Storage::disk('local');
        $caminho = "editais/{$arquivo->contratacao_id}/{$arquivo->sequencial}";
        $disco->makeDirectory(dirname($caminho));
        $parcial = $disco->path($caminho).'.parcial';
        try {
            $nome = $pncp->baixar($arquivo->url, $parcial);
            File::move($parcial, $disco->path($caminho));
            $arquivo->update([
                'leitura' => Arquivo::LENDO, 'leitura_erro' => null, 'caminho' => $caminho,
                'tamanho' => $disco->size($caminho), 'sha256' => hash_file('sha256', $disco->path($caminho)),
            ]);
            $documentos = $extrator->extrair($disco->path($caminho), $nome);
        } catch (PncpRequisicaoInvalida|ArquivoIlegivel $e) {
            $arquivo->documentos()->delete();
            $arquivo->update(['leitura' => Arquivo::FALHOU, 'leitura_erro' => $e->getMessage()]);

            return;
        } finally {
            File::delete($parcial);
        }

        DB::transaction(function () use ($arquivo, $documentos) {
            $arquivo->documentos()->delete();
            foreach ($documentos as $d) {
                $arquivo->documentos()->create([
                    'nome' => $d->nome, 'paginas' => $d->paginas, 'paginado' => $d->paginado,
                    'paginas_ocr' => $d->paginasOcr, 'paginas_sem_texto' => $d->paginasSemTexto,
                ]);
            }
            $arquivo->update(['leitura' => Arquivo::LIDO]);
        });
    }
}
