<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Substituição de NFS-e: a nota nova aponta para a original (que passa a "substituída" quando a nova é autorizada). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('notas_fiscais', function (Blueprint $t) {
            $t->unsignedBigInteger('substitui_nota_id')->nullable()->after('duplicidade_aprovada');   // nesta nota: a que ela substitui
            $t->unsignedBigInteger('substituida_por_id')->nullable()->after('substitui_nota_id');     // na original: a que a substituiu
            $t->string('chave_substituida', 50)->nullable()->after('substituida_por_id');             // chave da NFS-e substituída (vai na DPS)
            $t->string('substituicao_motivo', 2)->nullable()->after('chave_substituida');             // 01-05 ou 99
            $t->string('substituicao_texto', 255)->nullable()->after('substituicao_motivo');
            $t->index('substitui_nota_id');
            $t->index('substituida_por_id');
        });
    }

    public function down(): void
    {
        Schema::table('notas_fiscais', function (Blueprint $t) {
            $t->dropIndex(['substitui_nota_id']);
            $t->dropIndex(['substituida_por_id']);
            $t->dropColumn(['substitui_nota_id', 'substituida_por_id', 'chave_substituida', 'substituicao_motivo', 'substituicao_texto']);
        });
    }
};
