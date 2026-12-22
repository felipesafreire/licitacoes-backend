<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Texto, e não json: o conteúdo é cifrado (tem CPF e conta bancária).
        Schema::table('empresas', fn (Blueprint $t) => $t->text('dados_proposta')->nullable());
        Schema::table('participacoes', fn (Blueprint $t) => $t->jsonb('proposta')->nullable());
    }

    public function down(): void
    {
        Schema::table('empresas', fn (Blueprint $t) => $t->dropColumn('dados_proposta'));
        Schema::table('participacoes', fn (Blueprint $t) => $t->dropColumn('proposta'));
    }
};
