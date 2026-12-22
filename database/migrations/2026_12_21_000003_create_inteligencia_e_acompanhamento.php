<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('regras_classificacao', function (Blueprint $t) {
            $t->id();
            $t->string('grupo', 20);
            $t->string('termo');
            $t->smallInteger('peso');
            $t->boolean('ativo')->default(true);
            $t->timestamps();
            $t->unique(['grupo', 'termo']);
        });
        Schema::create('classificacoes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('contratacao_id')->constrained('contratacoes')->cascadeOnDelete();
            $t->boolean('atual')->default(false);
            $t->string('status', 15);
            $t->string('categoria', 40)->nullable();
            $t->text('resumo')->nullable();
            foreach (['exige_atestado', 'exige_prova_conceito', 'exige_visita_presencial', 'exige_registro_especifico', 'beneficio_me_epp_local', 'cabe_me'] as $campo) {
                $t->string($campo, 20)->default('nao_identificado');
            }
            $t->text('atestado_detalhe')->nullable();
            $t->text('registro_detalhe')->nullable();
            $t->string('complexidade_estimada', 20)->nullable();
            $t->unsignedSmallInteger('score_aderencia')->nullable();
            $t->text('motivo_score')->nullable();
            $t->jsonb('evidencias')->nullable();
            $t->string('modelo')->nullable();
            $t->string('versao_prompt', 20)->nullable();
            $t->text('texto_analisado')->nullable();
            $t->char('hash_entrada', 64)->nullable();
            $t->jsonb('resposta')->nullable();
            $t->unsignedInteger('tokens_entrada')->default(0);
            $t->unsignedInteger('tokens_saida')->default(0);
            $t->decimal('custo_usd', 12, 6)->default(0);
            $t->text('erro')->nullable();
            $t->timestamps();
            $t->index(['contratacao_id', 'id']);
            $t->index('created_at');
        });
        DB::statement('CREATE UNIQUE INDEX classificacoes_uma_atual ON classificacoes (contratacao_id) WHERE atual');

        Schema::create('perfis_busca', function (Blueprint $t) {
            $t->id();
            $t->foreignId('empresa_id')->unique()->constrained()->cascadeOnDelete();
            $t->string('nome');
            $t->boolean('brasil_todo')->default(true);
            $t->jsonb('municipios');
            $t->unsignedSmallInteger('raio_km')->default(0);
            $t->decimal('valor_min', 18, 2)->nullable();
            $t->decimal('valor_max', 18, 2)->nullable();
            $t->jsonb('categorias');
            $t->jsonb('modalidades');
            $t->boolean('somente_abertas')->default(true);
            $t->boolean('ocultar_atestado')->default(false);
            $t->boolean('ocultar_prova_conceito')->default(false);
            $t->boolean('ocultar_presencial')->default(false);
            $t->unsignedSmallInteger('score_minimo_alerta')->default(60);
            $t->jsonb('pesos');
            $t->timestamps();
        });
        Schema::create('avaliacoes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('perfil_busca_id')->constrained('perfis_busca')->cascadeOnDelete();
            $t->foreignId('contratacao_id')->constrained('contratacoes')->cascadeOnDelete();
            $t->unsignedSmallInteger('score');
            $t->jsonb('parcelas');
            $t->boolean('compativel');
            $t->timestamps();
            $t->unique(['perfil_busca_id', 'contratacao_id']);
            $t->index(['perfil_busca_id', 'score']);
        });
        Schema::create('atestados_empresa', function (Blueprint $t) {
            $t->id();
            $t->foreignId('empresa_id')->constrained()->cascadeOnDelete();
            $t->string('descricao', 500);
            $t->string('cliente');
            $t->unsignedSmallInteger('meses')->nullable();
            $t->jsonb('categorias');
            $t->softDeletes();
            $t->timestamps();
        });
        Schema::create('interesses', function (Blueprint $t) {
            $t->id();
            $t->foreignId('empresa_id')->constrained()->cascadeOnDelete();
            $t->foreignId('contratacao_id')->constrained('contratacoes')->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('status', 15);
            $t->timestamps();
            $t->unique(['empresa_id', 'contratacao_id']);
        });
        Schema::create('favoritos', function (Blueprint $t) {
            $t->id();
            $t->foreignId('empresa_id')->constrained()->cascadeOnDelete();
            $t->foreignId('contratacao_id')->constrained('contratacoes')->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->timestamps();
            $t->unique(['empresa_id', 'contratacao_id']);
        });
        Schema::create('anotacoes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('empresa_id')->constrained()->cascadeOnDelete();
            $t->foreignId('contratacao_id')->constrained('contratacoes')->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->text('texto');
            $t->softDeletes();
            $t->timestamps();
            $t->index(['empresa_id', 'contratacao_id']);
        });
        Schema::create('configuracoes_notificacao', function (Blueprint $t) {
            $t->id();
            $t->foreignId('empresa_id')->unique()->constrained()->cascadeOnDelete();
            $t->boolean('email_ativo')->default(false);
            $t->jsonb('emails');
            $t->boolean('telegram_ativo')->default(false);
            $t->string('telegram_chat_id', 40)->nullable();
            $t->boolean('alerta_imediato')->default(true);
            $t->boolean('resumo_diario')->default(true);
            $t->timestamps();
        });
        Schema::create('alertas_enviados', function (Blueprint $t) {
            $t->id();
            $t->foreignId('empresa_id')->constrained()->cascadeOnDelete();
            $t->foreignId('contratacao_id')->nullable()->constrained('contratacoes')->cascadeOnDelete();
            $t->string('canal', 15);
            $t->string('tipo', 15);
            $t->string('chave', 120);
            $t->string('status', 15);
            $t->text('erro')->nullable();
            $t->timestamp('enviado_em')->nullable();
            $t->timestamps();
            $t->unique(['empresa_id', 'canal', 'chave']);
        });
        Schema::create('configuracoes_ia', function (Blueprint $t) {
            $t->id();
            $t->boolean('ativa')->default(true);
            $t->string('modelo');
            $t->decimal('limite_diario_usd', 8, 2);
            $t->decimal('limite_mensal_usd', 8, 2);
            $t->timestamps();
        });
        Schema::create('fornecedores', function (Blueprint $t) {
            $t->id();
            $t->string('documento', 30)->unique();
            $t->string('tipo_pessoa', 2)->nullable();
            $t->text('nome');
            $t->timestamps();
        });
        Schema::create('contratos', function (Blueprint $t) {
            $t->id();
            $t->string('numero_controle_pncp', 60)->unique();
            // Sem FK: o contrato pode chegar antes da contratação ou ser anterior à carga inicial.
            $t->string('numero_controle_compra', 60)->nullable()->index();
            $t->foreignId('orgao_id')->constrained('orgaos');
            $t->foreignId('fornecedor_id')->constrained('fornecedores');
            $t->text('objeto');
            $t->string('categoria', 40)->nullable()->index();
            $t->char('uf', 2)->nullable()->index();
            $t->string('municipio_nome')->nullable();
            $t->decimal('valor', 18, 4)->nullable();
            $t->date('data_assinatura')->nullable()->index();
            $t->date('vigencia_inicio')->nullable();
            $t->date('vigencia_fim')->nullable();
            $t->jsonb('raw');
            $t->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['contratos', 'fornecedores', 'configuracoes_ia', 'alertas_enviados', 'configuracoes_notificacao', 'anotacoes', 'favoritos', 'interesses', 'atestados_empresa', 'avaliacoes', 'perfis_busca', 'classificacoes', 'regras_classificacao'] as $tabela) {
            Schema::dropIfExists($tabela);
        }
    }
};
