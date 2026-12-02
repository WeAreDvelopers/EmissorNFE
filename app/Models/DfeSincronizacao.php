<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Até que NSU da distribuição de DF-e (ADN) já lemos de cada empresa/ambiente. Uso de sistema: sem filtro de conta. */
class DfeSincronizacao extends Model
{
    protected $table = 'dfe_sincronizacoes';

    protected $guarded = [];

    protected $casts = ['sincronizado_em' => 'datetime'];
}
