<?php

namespace App\Models;

use App\Models\Concerns\PertenceAConta;
use App\Models\Concerns\PertenceAoEmitente;
use Illuminate\Database\Eloquent\Model;

/** NFS-e em que a empresa é a tomadora, vinda da distribuição de DF-e do ADN. Não entra no faturamento. */
class NfseRecebida extends Model
{
    use PertenceAConta, PertenceAoEmitente;

    protected $table = 'nfse_recebidas';

    protected $guarded = [];

    protected $casts = ['valor' => 'decimal:2', 'data_competencia' => 'date', 'emitida_em' => 'datetime', 'cancelada_em' => 'datetime'];

    public function scopeDoAmbiente($q, ?int $ambiente)
    {
        return $ambiente ? $q->where($q->getModel()->qualifyColumn('ambiente'), $ambiente) : $q;
    }

    public function emitente()
    {
        return $this->belongsTo(Emitente::class);
    }
}
