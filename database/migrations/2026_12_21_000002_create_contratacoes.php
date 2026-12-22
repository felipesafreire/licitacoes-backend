<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('municipios', function (Blueprint $t) {
            $t->unsignedInteger('codigo_ibge')->primary();
            $t->string('nome');
            $t->char('uf', 2)->index();
            $t->decimal('latitude', 8, 5)->nullable();
            $t->decimal('longitude', 8, 5)->nullable();
        });
        Schema::create('orgaos', function (Blueprint $t) {
            $t->id();
            $t->string('cnpj', 14)->unique();
            $t->text('razao_social');
            $t->char('esfera', 1)->nullable();
            $t->char('poder', 1)->nullable();
            $t->timestamps();
        });
        Schema::create('contratacoes', function (Blueprint $t) {
            $t->id();
            $t->string('numero_controle_pncp', 60)->unique();
            $t->foreignId('orgao_id')->constrained('orgaos');
            $t->unsignedSmallInteger('ano');
            $t->unsignedInteger('sequencial');
            $t->text('unidade_nome')->nullable();
            $t->char('uf', 2)->nullable()->index();
            // Sem FK: o PNCP pode publicar um município antes de ele entrar na nossa carga do IBGE.
            $t->unsignedInteger('municipio_ibge')->nullable()->index();
            $t->string('municipio_nome')->nullable();
            $t->unsignedSmallInteger('modalidade_id')->index();
            $t->string('modalidade_nome');
            $t->unsignedSmallInteger('situacao_id');
            $t->string('situacao_nome');
            $t->text('processo')->nullable();
            $t->text('objeto');
            $t->text('informacao_complementar')->nullable();
            $t->decimal('valor_estimado', 18, 4)->nullable()->index();
            $t->decimal('valor_homologado', 18, 4)->nullable();
            $t->boolean('srp')->default(false);
            $t->timestamp('data_publicacao')->nullable()->index();
            $t->timestamp('data_abertura')->nullable();
            $t->timestamp('data_encerramento')->nullable();
            $t->timestamp('data_atualizacao_pncp')->nullable();
            $t->text('link_origem')->nullable();
            $t->boolean('candidata')->default(false);
            $t->string('triagem_categoria', 40)->nullable();
            $t->jsonb('triagem_termos')->nullable();
            $t->timestamp('enriquecida_em')->nullable();
            $t->char('hash_conteudo', 64);
            $t->jsonb('raw');
            $t->timestamps();
            $t->unique(['orgao_id', 'ano', 'sequencial']);
            $t->index(['situacao_id', 'data_encerramento']);
            $t->index(['candidata', 'data_publicacao']);
        });
        // translate() é imutável e dispensa a extensão unaccent. O dicionário não une "portais" a "portal", daí o ajuste do plural.
        // Texto::paraBusca() faz o mesmo na consulta.
        DB::statement(<<<'SQL'
            ALTER TABLE contratacoes ADD COLUMN busca tsvector GENERATED ALWAYS AS (
                to_tsvector('portuguese', regexp_replace(translate(lower(objeto || ' ' || coalesce(informacao_complementar, '')),
                    'áàâãäéèêëíìîïóòôõöúùûüç', 'aaaaaeeeeiiiiooooouuuuc'), 'ais\M', 'al', 'g'))
            ) STORED
        SQL);
        DB::statement('CREATE INDEX contratacoes_busca_gin ON contratacoes USING gin (busca)');

        Schema::create('contratacao_alteracoes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('contratacao_id')->constrained('contratacoes')->cascadeOnDelete();
            $t->string('campo', 40);
            $t->text('de')->nullable();
            $t->text('para')->nullable();
            $t->timestamp('detectada_em');
        });
        Schema::create('itens', function (Blueprint $t) {
            $t->id();
            $t->foreignId('contratacao_id')->constrained('contratacoes')->cascadeOnDelete();
            $t->unsignedInteger('numero');
            $t->text('descricao');
            $t->char('tipo', 1)->nullable();
            $t->decimal('quantidade', 18, 4)->nullable();
            $t->string('unidade_medida')->nullable();
            $t->decimal('valor_unitario_estimado', 18, 4)->nullable();
            $t->decimal('valor_total', 18, 4)->nullable();
            $t->string('beneficio')->nullable();
            $t->jsonb('raw');
            $t->timestamps();
            $t->unique(['contratacao_id', 'numero']);
        });
        Schema::create('arquivos', function (Blueprint $t) {
            $t->id();
            $t->foreignId('contratacao_id')->constrained('contratacoes')->cascadeOnDelete();
            $t->unsignedInteger('sequencial');
            $t->text('titulo');
            $t->string('tipo')->nullable();
            $t->text('url');
            $t->jsonb('raw');
            $t->timestamps();
            $t->unique(['contratacao_id', 'sequencial']);
        });
        Schema::create('sync_logs', function (Blueprint $t) {
            $t->id();
            $t->string('tipo', 20);
            $t->date('data_ref');
            $t->unsignedSmallInteger('modalidade_id')->default(0);
            $t->string('status', 15);
            $t->unsignedInteger('proxima_pagina')->default(1);
            $t->unsignedInteger('total_paginas')->nullable();
            $t->unsignedInteger('registros')->default(0);
            $t->unsignedInteger('novos')->default(0);
            $t->unsignedInteger('alterados')->default(0);
            $t->text('erro')->nullable();
            $t->timestamp('iniciado_em')->nullable();
            $t->timestamp('terminado_em')->nullable();
            $t->timestamps();
            $t->index(['tipo', 'data_ref', 'modalidade_id']);
            $t->index('status');
        });
    }

    public function down(): void
    {
        foreach (['sync_logs', 'arquivos', 'itens', 'contratacao_alteracoes', 'contratacoes', 'orgaos', 'municipios'] as $tabela) {
            Schema::dropIfExists($tabela);
        }
    }
};
