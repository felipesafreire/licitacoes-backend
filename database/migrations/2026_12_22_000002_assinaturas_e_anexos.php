<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('planos', function (Blueprint $t) {
            $t->id();
            $t->string('nome')->unique();
            $t->decimal('preco', 10, 2);
            $t->unsignedInteger('limite_usuarios')->nullable();
            $t->boolean('ativo')->default(true);
            $t->timestamps();
        });
        Schema::create('configuracoes_comerciais', function (Blueprint $t) {
            $t->id();
            $t->boolean('cadastro_aberto')->default(false);
            $t->unsignedSmallInteger('dias_teste');
            $t->string('url_termos', 500)->nullable();
            $t->timestamps();
        });
        Schema::table('empresas', function (Blueprint $t) {
            $t->foreignId('plano_id')->nullable()->constrained('planos')->restrictOnDelete();
            // null é acesso sem prazo, o caso das empresas que já existem.
            $t->date('acesso_ate')->nullable();
            $t->string('gateway_cliente')->nullable()->unique();
            $t->string('gateway_assinatura')->nullable()->unique();
        });
        Schema::create('pagamentos', function (Blueprint $t) {
            $t->id();
            $t->foreignId('empresa_id')->constrained()->cascadeOnDelete();
            $t->string('gateway_id')->unique();
            $t->string('status', 15);
            $t->decimal('valor', 10, 2);
            $t->date('vencimento');
            $t->date('pago_em')->nullable();
            $t->text('url')->nullable();
            $t->timestamps();
            $t->index(['empresa_id', 'vencimento']);
        });
        Schema::table('users', fn (Blueprint $t) => $t->timestamp('termos_aceitos_em')->nullable());
        Schema::create('password_reset_tokens', function (Blueprint $t) {
            $t->string('email')->primary();
            $t->string('token');
            $t->timestamp('created_at')->nullable();
        });
        foreach (['documentos_empresa', 'atestados_empresa'] as $tabela) {
            Schema::table($tabela, function (Blueprint $t) {
                $t->string('arquivo_caminho')->nullable();
                $t->string('arquivo_nome')->nullable();
            });
        }
    }

    public function down(): void
    {
        foreach (['documentos_empresa', 'atestados_empresa'] as $tabela) {
            Schema::table($tabela, fn (Blueprint $t) => $t->dropColumn(['arquivo_caminho', 'arquivo_nome']));
        }
        Schema::dropIfExists('password_reset_tokens');
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('termos_aceitos_em'));
        Schema::dropIfExists('pagamentos');
        Schema::table('empresas', function (Blueprint $t) {
            $t->dropConstrainedForeignId('plano_id');
            $t->dropColumn(['acesso_ate', 'gateway_cliente', 'gateway_assinatura']);
        });
        Schema::dropIfExists('configuracoes_comerciais');
        Schema::dropIfExists('planos');
    }
};
