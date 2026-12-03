<?php

namespace App\Services\Nfse;

use App\Models\Auditoria;
use App\Models\NotaFiscal;
use App\Services\Creditos\CarteiraService;
use App\Support\Tenancy\ContaAtual;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/** Fecha uma nota como autorizada (emissão normal ou recuperada pela conciliação) e consome o crédito. */
class FinalizadorNota
{
    public function __construct(private CarteiraService $creditos) {}

    /**
     * @param bool $cobrarSeNecessario  nota que já tinha o crédito devolvido (falha definitiva) mas a SEFIN autorizou:
     *                                  tenta reservar de novo antes de consumir (sem saldo, fica sem cobrança)
     */
    public function emitida(NotaFiscal $nota, array $retorno, bool $cobrarSeNecessario = false): bool
    {
        // A SEFIN devolveu (consulta da DPS após timeout) uma chave que já está em outra nota nossa. Gravar derrubaria
        // o job com "Duplicate entry ... chave_acesso_unique" em toda tentativa.
        $outra = NotaFiscal::semIsolamento()->where('chave_acesso', $retorno['chave_acesso'])->whereKeyNot($nota->id)->first();
        if ($outra) {
            if (! $this->ehCopiaImportada($nota, $outra)) {
                $this->dpsJaUsada($nota, $outra);

                return false;
            }
            // É esta mesma NFS-e, trazida antes pela distribuição do ADN: fica só a nossa (com crédito e histórico)
            $outra->delete();
        }

        $nota->update([
            'status'       => \App\Enums\StatusNota::Emitida,
            'chave_acesso' => $retorno['chave_acesso'],
            'numero_nfse'  => $retorno['numero_nfse'] ?? $nota->numero_nfse,
            'xml_nfse'     => $retorno['xml_nfse'] ?? $nota->xml_nfse,
            'erros'        => null,
            'emitida_em'   => $nota->emitida_em ?? now(),
        ]);

        $this->marcarSubstituida($nota);

        if ($cobrarSeNecessario) {
            $this->creditos->reservar($nota);   // idempotente: se a reserva já existe, não cobra duas vezes
        }
        $this->creditos->consumir($nota);

        $this->enviarEmailAutomatico($nota);

        return true;
    }

    /** A outra nota é a cópia desta mesma NFS-e que a sincronização com o ADN importou (mesma empresa, cliente e valor)? */
    private function ehCopiaImportada(NotaFiscal $nota, NotaFiscal $outra): bool
    {
        return $outra->origem === 'portal'
            && (int) $outra->emitente_id === (int) $nota->emitente_id
            && preg_replace('/\D/', '', (string) $outra->tomador_documento) === preg_replace('/\D/', '', (string) $nota->tomador_documento)
            && abs((float) $outra->valor - (float) $nota->valor) < 0.005;
    }

    /**
     * O identificador da DPS (CNPJ + série + número) já pertence a outra NFS-e: esta nota NÃO foi emitida.
     * Acontece quando a numeração do app ficou atrás da usada antes para o mesmo CNPJ (outro cadastro da empresa,
     * outro sistema ou o portal). Fica recusada com o motivo, devolve o crédito e libera o número para o reenvio.
     */
    private function dpsJaUsada(NotaFiscal $nota, NotaFiscal $outra): void
    {
        $msg = "E0014 O número {$nota->numero_dps} da DPS (série {$nota->serie_dps}) deste CNPJ já foi usado na NFS-e "
            ."de chave {$outra->chave_acesso} (nota #{$outra->id}). Esta nota não foi emitida. Em Emitentes, ajuste o próximo "
            .'número da DPS para um número maior que o último já usado e reenvie.';

        Log::warning('DPS já usada por outra NFS-e', ['nota' => $nota->id, 'outra' => $outra->id, 'chave' => $outra->chave_acesso]);
        $nota->forceFill(['status' => \App\Enums\StatusNota::Rejeitada, 'erros' => [$msg], 'numero_dps' => null])->save();
        $this->creditos->estornar($nota);
    }

    /** NFS-e substituta autorizada: a original passa a "substituída" e as duas ficam ligadas. */
    private function marcarSubstituida(NotaFiscal $nota): void
    {
        if (! $nota->substitui_nota_id) {
            return;
        }

        NotaFiscal::semIsolamento()->whereKey($nota->substitui_nota_id)->update([
            'status' => \App\Enums\StatusNota::Substituida->value, 'substituida_por_id' => $nota->id, 'cancelada_em' => now(),
        ]);
    }

    /**
     * Empresa com "enviar ao cliente ao emitir" ligado: manda o PDF e o XML por e-mail.
     * Só em produção (em teste o envio é manual) e nunca derruba a emissão se o e-mail falhar.
     */
    private function enviarEmailAutomatico(NotaFiscal $nota): void
    {
        try {
            app(ContaAtual::class)->como($nota->conta_id, function () use ($nota) {
                $nota = NotaFiscal::with(['emitente', 'tomador'])->find($nota->id);
                $emitente = $nota?->emitente;

                if (! $nota || ! $emitente?->enviar_email_automatico || $emitente->ehHomologacao() || ! $nota->xml_nfse || $nota->email_enviado_em) {
                    return;
                }

                $destinos = \App\Http\Controllers\NotaDocumentoController::destinatarios($nota);
                if ($destinos === []) {
                    return;
                }

                Mail::to($destinos)->cc(\App\Http\Controllers\NotaDocumentoController::copia($nota, $destinos))->queue(new \App\Mail\NfseEmitidaMail($nota));
                $nota->forceFill(['email_enviado_em' => now()])->save();
                Auditoria::registrar('email_enviado', "NFS-e nº {$nota->numero_nfse} enviada por e-mail (automático).", ['nota' => $nota->id, 'destinatarios' => $destinos, 'automatico' => true], $nota->conta_id);
            });
        } catch (\Throwable $e) {
            Log::warning('E-mail automático da NFS-e falhou', ['nota' => $nota->id, 'erro' => $e->getMessage()]);
        }
    }
}
