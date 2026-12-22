<?php

namespace App\Modules\Monitoramento\Infrastructure;

use App\Modules\Monitoramento\Domain\ChaveCompra;
use App\Modules\Monitoramento\Domain\Consulta;
use App\Modules\Monitoramento\Domain\FontePncp;
use App\Modules\Monitoramento\Domain\PaginaPncp;
use App\Modules\Monitoramento\Domain\PncpIndisponivel;
use App\Modules\Monitoramento\Domain\PncpRequisicaoInvalida;
use App\Modules\Monitoramento\Domain\PncpRespostaInvalida;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;

final class PncpHttpClient implements FontePncp
{
    private const string PAUSA = 'pncp:pausa-ate';

    private const string ULTIMA = 'pncp:ultima-requisicao';

    private const int ITENS_POR_PAGINA = 500;

    public function consultar(Consulta $consulta): PaginaPncp
    {
        $data = $consulta->data->format('Ymd');
        $corpo = $this->get(config('radar.pncp.consulta_url').$consulta->tipo->caminho(), array_filter([
            'dataInicial' => $consulta->tipo->value === 'proposta' ? null : $data,
            'dataFinal' => $data,
            'codigoModalidadeContratacao' => $consulta->modalidade,
            'pagina' => $consulta->pagina,
            'tamanhoPagina' => $consulta->tipo->tamanhoPagina(),
        ], fn ($v) => $v !== null));

        if ($corpo === null) {
            return new PaginaPncp([], 0);
        }
        if (! is_array($corpo['data'] ?? null) || ! array_is_list($corpo['data']) || ! is_int($corpo['totalPaginas'] ?? null)) {
            throw new PncpRespostaInvalida('Página do PNCP fora do formato esperado.');
        }

        return new PaginaPncp($corpo['data'], $corpo['totalPaginas']);
    }

    public function itens(ChaveCompra $chave): array
    {
        $itens = [];
        for ($pagina = 1; ; $pagina++) {
            $lote = $this->lista($chave, 'itens', ['pagina' => $pagina, 'tamanhoPagina' => self::ITENS_POR_PAGINA]);
            $itens = [...$itens, ...$lote];
            if (count($lote) < self::ITENS_POR_PAGINA) {
                return $itens;
            }
        }
    }

    public function arquivos(ChaveCompra $chave): array
    {
        return $this->lista($chave, 'arquivos', []);
    }

    public function baixar(string $url, string $destino): string
    {
        // O endereço vem de dados publicados por terceiros: só o próprio PNCP é aceito, sem seguir redirecionamento.
        if (parse_url($url, PHP_URL_SCHEME) !== 'https' || parse_url($url, PHP_URL_HOST) !== parse_url((string) config('radar.pncp.api_url'), PHP_URL_HOST)) {
            throw new PncpRequisicaoInvalida('Endereço de arquivo fora do PNCP.');
        }
        $limite = config('radar.editais.max_bytes');
        $grande = false;
        try {
            $resposta = $this->conferir($this->requisitar($url, [], [
                'sink' => $destino,
                'allow_redirects' => false,
                // Retorno diferente de zero faz o cURL interromper o download.
                'progress' => function (int|float $total, int|float $baixado) use ($limite, &$grande): int {
                    return (int) ($grande = $grande || max($total, $baixado) > $limite);
                },
            ]));
        } catch (PncpIndisponivel $e) {
            throw $grande ? new PncpRequisicaoInvalida('Arquivo maior que o limite de '.intdiv($limite, 1024 * 1024).' MB.') : $e;
        }
        if ($resposta->status() !== 200) {
            throw new PncpRequisicaoInvalida("PNCP não entregou o arquivo ({$resposta->status()}).");
        }
        preg_match('/filename="?([^";]+)/i', $resposta->header('Content-Disposition'), $m);

        return mb_substr(basename(str_replace('\\', '/', mb_scrub(urldecode($m[1] ?? 'documento')))), 0, 200);
    }

    /**
     * @param  array<string, int>  $parametros
     * @return list<array<string, mixed>>
     */
    private function lista(ChaveCompra $chave, string $recurso, array $parametros): array
    {
        $url = config('radar.pncp.api_url')."/v1/orgaos/{$chave->cnpj}/compras/{$chave->ano}/{$chave->sequencial}/{$recurso}";
        $corpo = $this->get($url, $parametros) ?? [];
        if (! array_is_list($corpo)) {
            throw new PncpRespostaInvalida("Lista de {$recurso} fora do formato esperado.");
        }

        return $corpo;
    }

    /**
     * @param  array<string, mixed>  $parametros
     * @return array<mixed>|null null quando o PNCP responde sem conteúdo
     */
    private function get(string $url, array $parametros): ?array
    {
        $resposta = $this->conferir($this->requisitar($url, $parametros));
        if ($resposta->status() === 204) {
            return null;
        }

        // O PostgreSQL não aceita o caractere nulo em texto nem em jsonb.
        $corpo = json_decode(str_replace('\u0000', '', $resposta->body()), true);
        if (! is_array($corpo)) {
            throw new PncpRespostaInvalida('PNCP devolveu um corpo que não é JSON.');
        }

        return $corpo;
    }

    private function conferir(Response $resposta): Response
    {
        $status = $resposta->status();
        if ($status === 429) {
            // O PNCP não envia Retry-After; a pausa vale para todos os workers.
            $pausa = (int) $resposta->header('Retry-After') ?: config('radar.pncp.pausa_429');
            Cache::put(self::PAUSA, now()->addSeconds($pausa)->timestamp, $pausa);
            throw new PncpIndisponivel('PNCP limitou as requisições (429).', $pausa);
        }
        if ($resposta->serverError()) {
            throw new PncpIndisponivel("PNCP respondeu {$status}.");
        }
        if ($resposta->failed()) {
            throw new PncpRequisicaoInvalida("PNCP recusou a requisição ({$status}): ".mb_substr((string) ($resposta->json('message') ?? $resposta->body()), 0, 300));
        }

        return $resposta;
    }

    /**
     * Uma requisição por vez em todos os workers, com intervalo contado a partir do fim da anterior.
     * Limitar por janela de tempo deixa passar duas chamadas coladas na virada, e o PNCP responde 429.
     *
     * @param  array<string, mixed>  $parametros
     * @param  array<string, mixed>  $opcoes  do cliente HTTP
     */
    private function requisitar(string $url, array $parametros, array $opcoes = []): Response
    {
        $timeout = config('radar.pncp.timeout');
        $trava = Cache::lock('pncp:requisicao', $timeout + 20);
        try {
            $trava->block(20);
        } catch (LockTimeoutException) {
            throw new PncpIndisponivel('Fila de requisições ao PNCP cheia.', 10);
        }

        try {
            $restante = (int) Cache::get(self::PAUSA, 0) - now()->timestamp;
            if ($restante > 0) {
                throw new PncpIndisponivel('Aguardando a pausa pedida pelo PNCP.', $restante);
            }
            $falta = (float) Cache::get(self::ULTIMA, 0) + config('radar.pncp.intervalo_segundos') - microtime(true);
            if ($falta > 0) {
                Sleep::for((int) ceil($falta * 1000))->milliseconds();
            }

            return Http::accept($opcoes === [] ? 'application/json' : '*/*')
                ->withOptions($opcoes)
                ->withUserAgent('RadarLicitacoes/1.0')
                ->connectTimeout(10)
                ->timeout($timeout)
                ->get($url, $parametros);
        } catch (ConnectionException $e) {
            throw new PncpIndisponivel('Falha de conexão com o PNCP: '.$e->getMessage());
        } finally {
            Cache::put(self::ULTIMA, microtime(true), 60);
            $trava->release();
        }
    }
}
