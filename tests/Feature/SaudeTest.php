<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;

it('informa que banco e redis respondem', function () {
    $this->getJson('/api/v1/health')->assertOk()->assertExactJson(['database' => 'ok', 'redis' => 'ok']);
});

it('responde 503 quando o redis falha, sem expor o erro', function () {
    Redis::shouldReceive('ping')->andThrow(new RuntimeException('senha secreta'));

    $this->getJson('/api/v1/health')
        ->assertStatus(503)
        ->assertExactJson(['database' => 'ok', 'redis' => 'falha']);
});

it('responde 503 quando o banco falha', function () {
    DB::shouldReceive('select')->andThrow(new RuntimeException('fora do ar'));

    $this->getJson('/api/v1/health')->assertStatus(503)->assertJson(['database' => 'falha']);
});
