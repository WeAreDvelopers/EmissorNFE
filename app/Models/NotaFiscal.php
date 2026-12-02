<?php

namespace App\Models;

use App\Enums\StatusNota;
use App\Models\Concerns\PertenceAConta;
use App\Models\Concerns\PertenceAoEmitente;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class NotaFiscal extends Model
{
    use PertenceAConta, PertenceAoEmitente;

    protected $table = 'notas_fiscais';

    protected $fillable = [
        'conta_id', 'emitente_id', 'importacao_id', 'origem', 'linha_planilha', 'status',
        'ciclo_credito', 'serie_dps', 'numero_dps',
        'tomador_id', 'duplicidade_de_id', 'duplicidade_aprovada', 'tomador_documento', 'tomador_nome', 'tomador_email', 'sem_tomador',
        'codigo_servico', 'codigo_nbs', 'descricao', 'parametros_dps', 'valor', 'data_competencia',
        'chave_acesso', 'numero_nfse', 'xml_dps', 'xml_nfse', 'erros',
        'tentativas', 'emitida_em', 'conciliada_em',
        'substitui_nota_id', 'substituida_por_id', 'chave_substituida', 'substituicao_motivo', 'substituicao_texto',
    ];

    protected $casts = [
        'status'           => StatusNota::class,
        'valor'            => 'decimal:2',
        'data_competencia' => 'date',
        'erros'            => 'array',
        'parametros_dps'   => 'array',
        'emitida_em'       => 'datetime',
        'cancelada_em'     => 'datetime',
        'conciliada_em'    => 'datetime',
        'email_enviado_em' => 'datetime',
        'sem_tomador'      => 'boolean',
        'duplicidade_aprovada' => 'boolean',
    ];

    protected static function booted(): void
    {
        // Toda nota nasce no ambiente (teste/produção) da empresa; ao reservar o número da DPS ele é reafirmado.
        static::creating(function (NotaFiscal $nota) {
            if (! $nota->ambiente && $nota->emitente_id) {
                $nota->ambiente = (int) Emitente::semIsolamento()->whereKey($nota->emitente_id)->value('ambiente') ?: 2;
            }
        });
    }

    /** Só as notas do ambiente informado (1 produção | 2 teste). Sem ambiente (null), não filtra. */
    public function scopeDoAmbiente($q, ?int $ambiente)
    {
        return $ambiente ? $q->where($q->getModel()->qualifyColumn('ambiente'), $ambiente) : $q;
    }

    /**
     * Dá para excluir? Só nota que nunca foi emitida (emitida e cancelada existem de verdade na SEFIN e ficam guardadas).
     * "Não saiu" com número de DPS só depois de "Conferir": a SEFIN pode ter autorizado e a resposta se perdeu.
     */
    public function podeExcluir(): bool
    {
        if (! in_array($this->status, [StatusNota::Invalida, StatusNota::Rascunho, StatusNota::Rejeitada, StatusNota::Falhou], true)) {
            return false;
        }

        // Rascunho de lote já enviado pode estar no meio do envio: só sai enquanto o lote aguarda conferência
        if ($this->status === StatusNota::Rascunho && $this->importacao && $this->importacao->status !== 'conferir') {
            return false;
        }

        return ! ($this->status === StatusNota::Falhou && $this->numero_dps && ! $this->conciliada_em);
    }

    public function importacao(): BelongsTo
    {
        return $this->belongsTo(Importacao::class);
    }

    /** Nota que esta linha parece repetir (só um alerta; ver DetectorDuplicidade). */
    public function duplicadaDe(): BelongsTo
    {
        return $this->belongsTo(self::class, 'duplicidade_de_id');
    }

    /** Linhas que parecem repetidas e o usuário ainda não decidiu. */
    public function scopeComDuplicidadePendente($q)
    {
        return $q->whereNotNull('duplicidade_de_id')->where('duplicidade_aprovada', false)->where('status', StatusNota::Rascunho);
    }

    /** A nota que esta substitui (quando é uma NFS-e substituta). */
    public function substitui(): BelongsTo
    {
        return $this->belongsTo(self::class, 'substitui_nota_id');
    }

    /** A nota que substituiu esta (quando esta está "substituída"). */
    public function substituidaPor(): BelongsTo
    {
        return $this->belongsTo(self::class, 'substituida_por_id');
    }

    public function tomador(): BelongsTo
    {
        return $this->belongsTo(Tomador::class);
    }

    /** Nome para exibir: nota sem tomador identificado não tem nome de cliente. */
    public function getTomadorRotuloAttribute(): string
    {
        return $this->sem_tomador ? 'Sem destinatário informado' : (string) $this->tomador_nome;
    }

    /** "Linha 12" para nota de planilha; "Nota manual" para a digitada na tela. */
    public function getOrigemRotuloAttribute(): string
    {
        return $this->linha_planilha ? "Linha {$this->linha_planilha}" : "Nota manual #{$this->id}";
    }

    public function emitente(): BelongsTo
    {
        return $this->belongsTo(Emitente::class);
    }

    /**
     * Reserva o número da DPS (empresa + série + ambiente), com trava no banco.
     * O número é atribuído uma vez só: em reenvio, reaproveita o mesmo (E0014).
     */
    public function reservarNumeroDps(): int
    {
        return app(\App\Services\Nfse\NumeracaoDps::class)->reservar($this);
    }
}
