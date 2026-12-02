<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Uma sondagem da SEFIN ou do ADN. Dado da plataforma (sem conta). */
class StatusServicoCheck extends Model
{
    public $timestamps = false;

    protected $fillable = ['ambiente', 'servico', 'ok', 'http', 'ms', 'erro', 'verificado_em'];

    protected $casts = ['ok' => 'boolean', 'verificado_em' => 'datetime'];
}
