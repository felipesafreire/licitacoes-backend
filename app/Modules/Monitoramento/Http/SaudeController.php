<?php

namespace App\Modules\Monitoramento\Http;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Throwable;

final class SaudeController
{
    public function __invoke(): JsonResponse
    {
        $estado = [
            'database' => $this->verificar(fn () => DB::select('select 1')),
            'redis' => $this->verificar(fn () => Redis::ping()),
        ];

        return response()->json($estado, in_array('falha', $estado, true) ? 503 : 200);
    }

    private function verificar(callable $teste): string
    {
        try {
            $teste();

            return 'ok';
        } catch (Throwable $e) {
            report($e);

            return 'falha';
        }
    }
}
