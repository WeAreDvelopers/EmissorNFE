<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Histórico das sondagens da SEFIN e do ADN (monitor "Situação do Emissor Nacional"). Da plataforma, não de uma conta. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('status_servico_checks', function (Blueprint $t) {
            $t->id();
            $t->unsignedTinyInteger('ambiente');          // 1 produção | 2 homologação
            $t->string('servico', 10);                    // sefin | adn
            $t->boolean('ok');                            // respondeu (HTTP abaixo de 500) sem estourar o tempo
            $t->unsignedSmallInteger('http')->nullable();
            $t->unsignedInteger('ms')->nullable();
            $t->string('erro', 200)->nullable();
            $t->timestamp('verificado_em')->useCurrent();
            $t->index(['ambiente', 'servico', 'verificado_em']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('status_servico_checks');
    }
};
