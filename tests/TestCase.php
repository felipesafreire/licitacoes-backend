<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    /** RefreshDatabase apaga tudo: a trava roda antes dos traits, para nunca atingir outro banco. */
    protected function setUpTraits(): array
    {
        $banco = (string) config('database.connections.pgsql.database');
        if (! app()->environment('testing') || ! str_starts_with($banco, 'radar_test')) {
            throw new RuntimeException("Testes bloqueados: banco '{$banco}' não é de teste.");
        }

        return parent::setUpTraits();
    }
}
