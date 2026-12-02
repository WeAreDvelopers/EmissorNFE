<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Controle da distribuição de DF-e do ADN: até que NSU já lemos, por empresa e ambiente
        Schema::create('dfe_sincronizacoes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('emitente_id')->constrained('emitentes')->cascadeOnDelete();
            $t->unsignedTinyInteger('ambiente');
            $t->unsignedBigInteger('ultimo_nsu')->default(0);
            $t->unsignedInteger('total_lidos')->default(0);
            $t->timestamp('sincronizado_em')->nullable();
            $t->string('ultimo_erro', 500)->nullable();
            $t->timestamps();
            $t->unique(['emitente_id', 'ambiente']);
        });

        // NFS-e em que a empresa é a tomadora (recebidas): ficam à parte do faturamento
        Schema::create('nfse_recebidas', function (Blueprint $t) {
            $t->id();
            $t->foreignId('conta_id')->constrained('contas')->cascadeOnDelete();
            $t->foreignId('emitente_id')->constrained('emitentes')->cascadeOnDelete();
            $t->unsignedTinyInteger('ambiente');
            $t->string('chave_acesso', 50)->unique();
            $t->unsignedBigInteger('nsu')->nullable();
            $t->string('numero_nfse')->nullable();
            $t->string('serie', 10)->nullable();
            $t->string('prestador_documento', 14)->default('');
            $t->string('prestador_nome', 300)->default('');
            $t->decimal('valor', 15, 2)->default(0);
            $t->date('data_competencia')->nullable();
            $t->timestamp('emitida_em')->nullable();
            $t->string('codigo_servico', 6)->nullable();
            $t->text('descricao')->nullable();
            $t->longText('xml_nfse')->nullable();
            $t->string('status', 20)->default('ativa');          // ativa | cancelada
            $t->timestamp('cancelada_em')->nullable();
            $t->string('cancelamento_motivo')->nullable();
            $t->timestamps();
            $t->index(['emitente_id', 'ambiente', 'data_competencia']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('nfse_recebidas');
        Schema::dropIfExists('dfe_sincronizacoes');
    }
};
