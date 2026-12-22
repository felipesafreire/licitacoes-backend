<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('configuracoes_notificacao', function (Blueprint $t) {
            $t->dropColumn(['telegram_ativo', 'telegram_chat_id']);
            $t->boolean('lembretes')->default(true);
        });
        DB::table('alertas_enviados')->where('canal', 'telegram')->delete();

        Schema::table('arquivos', function (Blueprint $t) {
            $t->string('leitura', 15)->nullable();
            $t->text('leitura_erro')->nullable();
            $t->string('caminho')->nullable();
            $t->unsignedBigInteger('tamanho')->nullable();
            $t->char('sha256', 64)->nullable();
        });
        // Um arquivo do PNCP pode ser um ZIP com vários documentos.
        Schema::create('documentos_lidos', function (Blueprint $t) {
            $t->id();
            $t->foreignId('arquivo_id')->constrained('arquivos')->cascadeOnDelete();
            $t->text('nome');
            $t->jsonb('paginas');
            $t->boolean('paginado');
            $t->unsignedInteger('paginas_ocr')->default(0);
            $t->unsignedInteger('paginas_sem_texto')->default(0);
            $t->timestamps();
            $t->index('arquivo_id');
        });
        Schema::create('leituras_edital', function (Blueprint $t) {
            $t->id();
            $t->foreignId('contratacao_id')->unique()->constrained('contratacoes')->cascadeOnDelete();
            $t->string('status', 15);
            foreach (['exige_atestado', 'exige_prova_conceito', 'exige_visita_presencial', 'exige_registro_especifico', 'beneficio_me_epp_local'] as $campo) {
                $t->string($campo, 20)->default('nao_identificado');
            }
            $t->jsonb('achados');
            $t->jsonb('documentos_exigidos');
            $t->timestamps();
        });
        Schema::table('classificacoes', fn (Blueprint $t) => $t->jsonb('analise')->nullable());

        Schema::table('empresas', fn (Blueprint $t) => $t->boolean('ativa')->default(true));
        Schema::table('users', function (Blueprint $t) {
            $t->boolean('ativo')->default(true);
            $t->boolean('operador')->default(false);
        });
        // Até aqui só o comando de instalação criava administradores.
        DB::table('users')->where('admin', true)->update(['operador' => true]);

        Schema::create('documentos_empresa', function (Blueprint $t) {
            $t->id();
            $t->foreignId('empresa_id')->constrained()->cascadeOnDelete();
            $t->string('tipo', 30);
            $t->string('descricao')->nullable();
            $t->date('validade')->nullable();
            $t->timestamps();
            $t->index(['empresa_id', 'tipo']);
        });
        Schema::create('participacoes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('empresa_id')->constrained()->cascadeOnDelete();
            $t->foreignId('contratacao_id')->constrained('contratacoes')->cascadeOnDelete();
            $t->foreignId('responsavel_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('etapa', 15);
            $t->decimal('valor_proposta', 18, 2)->nullable();
            $t->text('observacao')->nullable();
            $t->timestamps();
            $t->unique(['empresa_id', 'contratacao_id']);
        });
        Schema::create('checklist_itens', function (Blueprint $t) {
            $t->id();
            $t->foreignId('participacao_id')->constrained('participacoes')->cascadeOnDelete();
            $t->string('tipo', 30);
            $t->string('descricao');
            $t->string('origem', 10);
            $t->boolean('concluido')->default(false);
            $t->date('prazo')->nullable();
            $t->text('trecho')->nullable();
            $t->text('documento')->nullable();
            $t->unsignedInteger('pagina')->nullable();
            $t->timestamps();
        });
        // Itens escritos à mão podem se repetir; os gerados, não.
        DB::statement("CREATE UNIQUE INDEX checklist_itens_um_por_tipo ON checklist_itens (participacao_id, tipo) WHERE tipo <> 'outro'");
    }

    public function down(): void
    {
        foreach (['checklist_itens', 'participacoes', 'documentos_empresa', 'leituras_edital', 'documentos_lidos'] as $tabela) {
            Schema::dropIfExists($tabela);
        }
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn(['ativo', 'operador']));
        Schema::table('empresas', fn (Blueprint $t) => $t->dropColumn('ativa'));
        Schema::table('classificacoes', fn (Blueprint $t) => $t->dropColumn('analise'));
        Schema::table('arquivos', fn (Blueprint $t) => $t->dropColumn(['leitura', 'leitura_erro', 'caminho', 'tamanho', 'sha256']));
        Schema::table('configuracoes_notificacao', function (Blueprint $t) {
            $t->dropColumn('lembretes');
            $t->boolean('telegram_ativo')->default(false);
            $t->string('telegram_chat_id', 40)->nullable();
        });
    }
};
