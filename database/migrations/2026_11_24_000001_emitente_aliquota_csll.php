<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('emitentes', function (Blueprint $table) {
            // Alíquota da CSLL retida: obrigatória nos tipos de retenção em que a CSLL é retida (E0724);
            // o valor retido de cada nota é o valor do serviço × esta alíquota.
            $table->decimal('aliquota_csll', 5, 2)->nullable()->after('aliquota_cofins');
        });
    }

    public function down(): void
    {
        Schema::table('emitentes', fn (Blueprint $table) => $table->dropColumn('aliquota_csll'));
    }
};
