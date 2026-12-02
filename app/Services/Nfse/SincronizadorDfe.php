<?php

namespace App\Services\Nfse;

use App\Enums\StatusNota;
use App\Models\DfeSincronizacao;
use App\Models\Emitente;
use App\Models\NfseRecebida;
use App\Models\NotaFiscal;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use SimpleXMLElement;

/**
 * Traz para o sistema o que o ADN (distribuição de DF-e) tem da empresa, de qualquer origem (portal nacional, outros sistemas, o nosso):
 *  - NFS-e emitidas pela empresa  → notas_fiscais (origem "portal"), já com XML para baixar e gerar o DANFSE;
 *  - NFS-e recebidas (tomadora)    → nfse_recebidas, à parte do faturamento;
 *  - cancelamentos                 → atualizam a nota ou a recebida correspondente.
 * Só lê do ADN. Guarda o último NSU por empresa/ambiente: cada rodada continua de onde parou e nunca duplica (chave de acesso única).
 */
class SincronizadorDfe
{
    /**
     * @return array{lotes:int, lidos:int, emitidas:int, recebidas:int, cancelamentos:int, ja_existiam:int, ignorados:int, ultimo_nsu:int, completo:bool}
     */
    public function sincronizar(Emitente $emitente, ?DistribuicaoDfeClient $cliente = null, int $maxLotes = 200, bool $recomecar = false): array
    {
        $ambiente = (int) $emitente->ambiente;
        $ctl = DfeSincronizacao::firstOrCreate(['emitente_id' => $emitente->id, 'ambiente' => $ambiente]);
        if ($recomecar) {
            $ctl->ultimo_nsu = 0;
        }
        $cliente ??= DistribuicaoDfeClient::para($emitente);

        $r = ['lotes' => 0, 'lidos' => 0, 'emitidas' => 0, 'recebidas' => 0, 'cancelamentos' => 0, 'ja_existiam' => 0, 'ignorados' => 0, 'ultimo_nsu' => (int) $ctl->ultimo_nsu, 'completo' => false];
        $cnpj = preg_replace('/\D/', '', (string) $emitente->cnpj);

        try {
            while ($r['lotes'] < $maxLotes) {
                $lote = $cliente->lote($r['ultimo_nsu']);
                $status = (string) ($lote['json']['StatusProcessamento'] ?? '');

                if ($lote['http'] === 404 || $status === 'NENHUM_DOCUMENTO_LOCALIZADO' || ($lote['http'] === 200 && ! $lote['documentos'])) {
                    $r['completo'] = true;
                    break;
                }
                if ($lote['http'] !== 200) {
                    throw new \RuntimeException("ADN respondeu HTTP {$lote['http']}: ".mb_substr($lote['texto'], 0, 200));
                }

                DB::transaction(function () use ($lote, $emitente, $ambiente, $cnpj, &$r, $ctl) {
                    foreach ($lote['documentos'] as $d) {
                        $r['lidos']++;
                        $r['ultimo_nsu'] = max($r['ultimo_nsu'], $d['nsu']);
                        $this->processar($d, $emitente, $ambiente, $cnpj, $r);
                    }
                    $ctl->forceFill(['ultimo_nsu' => $r['ultimo_nsu'], 'total_lidos' => $ctl->total_lidos + count($lote['documentos'])])->save();
                });
                $r['lotes']++;
            }
            $ctl->forceFill(['sincronizado_em' => now(), 'ultimo_erro' => null])->save();
        } catch (\Throwable $e) {
            $ctl->forceFill(['ultimo_erro' => mb_substr($e->getMessage(), 0, 500)])->save();
            throw $e;
        }

        return $r;
    }

    private function processar(array $d, Emitente $emitente, int $ambiente, string $cnpj, array &$r): void
    {
        $xml = $d['xml'] ? @simplexml_load_string($d['xml']) : false;
        if (! $xml) {
            $r['ignorados']++;

            return;
        }
        $tipo = strtoupper((string) $d['tipo']);

        if (str_contains($tipo, 'EVENTO')) {
            if (str_contains(strtoupper((string) $d['evento']), 'CANCEL') || str_contains(strtoupper((string) $d['evento']), 'SUBSTIT')) {
                $this->cancelar($xml, $d, $r);
            } else {
                $r['ignorados']++;   // confirmação do tomador etc.: não muda nada para nós
            }

            return;
        }
        if ($tipo !== 'NFSE' || ! $d['chave']) {
            $r['ignorados']++;

            return;
        }

        $v = fn (string $xp): string => trim((string) ($xml->xpath($xp)[0] ?? ''));
        $prest = preg_replace('/\D/', '', $v('//*[local-name()="infDPS"]/*[local-name()="prest"]/*[local-name()="CNPJ"]') ?: $v('//*[local-name()="infNFSe"]/*[local-name()="emit"]/*[local-name()="CNPJ"]'));
        $tomaDoc = preg_replace('/\D/', '', $v('//*[local-name()="infDPS"]/*[local-name()="toma"]/*[local-name()="CNPJ"]') ?: $v('//*[local-name()="infDPS"]/*[local-name()="toma"]/*[local-name()="CPF"]'));
        $dados = [
            'chave'       => $d['chave'],
            'numero'      => $v('//*[local-name()="infNFSe"]/*[local-name()="nNFSe"]') ?: null,
            'serie'       => $v('//*[local-name()="infDPS"]/*[local-name()="serie"]'),
            'ndps'        => (int) $v('//*[local-name()="infDPS"]/*[local-name()="nDPS"]'),
            'competencia' => substr($v('//*[local-name()="infDPS"]/*[local-name()="dCompet"]'), 0, 10) ?: null,
            'emitida_em'  => $this->data($v('//*[local-name()="infNFSe"]/*[local-name()="dhProc"]') ?: $v('//*[local-name()="infDPS"]/*[local-name()="dhEmi"]')),
            'valor'       => (float) ($v('//*[local-name()="infDPS"]/*[local-name()="valores"]/*[local-name()="vServPrest"]/*[local-name()="vServ"]') ?: $v('//*[local-name()="infNFSe"]/*[local-name()="valores"]/*[local-name()="vLiq"]')),
            'codigo'      => substr($v('//*[local-name()="cServ"]/*[local-name()="cTribNac"]'), 0, 6) ?: null,
            'nbs'         => substr($v('//*[local-name()="cServ"]/*[local-name()="cNBS"]'), 0, 9) ?: null,
            'descricao'   => $v('//*[local-name()="cServ"]/*[local-name()="xDescServ"]'),
            'prest_doc'   => $prest,
            'prest_nome'  => $v('//*[local-name()="infNFSe"]/*[local-name()="emit"]/*[local-name()="xNome"]'),
            'toma_doc'    => $tomaDoc,
            'toma_nome'   => $v('//*[local-name()="infDPS"]/*[local-name()="toma"]/*[local-name()="xNome"]'),
            'toma_email'  => $v('//*[local-name()="infDPS"]/*[local-name()="toma"]/*[local-name()="email"]') ?: null,
            'tem_toma'    => $xml->xpath('//*[local-name()="infDPS"]/*[local-name()="toma"]') !== [],
            'xml'         => $d['xml'],
        ];

        if ($prest === $cnpj) {
            $this->emitida($dados, $d, $emitente, $ambiente, $r);
        } elseif ($tomaDoc === $cnpj) {
            $this->recebida($dados, $d, $emitente, $ambiente, $r);
        } else {
            $r['ignorados']++;
        }
    }

    private function emitida(array $x, array $d, Emitente $emitente, int $ambiente, array &$r): void
    {
        // Já temos (emitida por nós, ou importada antes): não duplica
        if (NotaFiscal::semIsolamento()->where('chave_acesso', $x['chave'])->exists()) {
            $r['ja_existiam']++;

            return;
        }

        $serie = ctype_digit($x['serie']) ? str_pad(substr($x['serie'], -5), 5, '0', STR_PAD_LEFT) : substr($x['serie'], 0, 5);
        $numero = $x['ndps'] > 0 ? $x['ndps'] : null;
        // Mesmo DPS já registrado por outro caminho: não cria de novo (a unicidade série+número é do banco)
        if ($numero && NotaFiscal::semIsolamento()->where(['emitente_id' => $emitente->id, 'serie_dps' => $serie, 'ambiente' => $ambiente, 'numero_dps' => $numero])->exists()) {
            $r['ja_existiam']++;

            return;
        }

        (new NotaFiscal)->forceFill([
            'conta_id' => $emitente->conta_id, 'emitente_id' => $emitente->id, 'origem' => 'portal', 'status' => StatusNota::Emitida,
            'serie_dps' => $serie, 'ambiente' => $ambiente, 'numero_dps' => $numero,
            'tomador_documento' => $x['toma_doc'], 'tomador_nome' => $x['toma_nome'], 'tomador_email' => $x['toma_email'], 'sem_tomador' => ! $x['tem_toma'],
            'codigo_servico' => $x['codigo'] ?: '000000', 'codigo_nbs' => $x['nbs'], 'descricao' => $x['descricao'] ?: 'Serviço (importado do portal nacional)',
            'valor' => $x['valor'], 'data_competencia' => $x['competencia'] ?: ($x['emitida_em']?->toDateString() ?: now()->toDateString()),
            'chave_acesso' => $x['chave'], 'numero_nfse' => $x['numero'], 'xml_nfse' => $x['xml'], 'emitida_em' => $x['emitida_em'],
            'conciliada_em' => now(),
        ])->save();
        $r['emitidas']++;
    }

    private function recebida(array $x, array $d, Emitente $emitente, int $ambiente, array &$r): void
    {
        if (NfseRecebida::semIsolamento()->where('chave_acesso', $x['chave'])->exists()) {
            $r['ja_existiam']++;

            return;
        }
        (new NfseRecebida)->forceFill([
            'conta_id' => $emitente->conta_id, 'emitente_id' => $emitente->id, 'ambiente' => $ambiente, 'chave_acesso' => $x['chave'], 'nsu' => $d['nsu'],
            'numero_nfse' => $x['numero'], 'serie' => $x['serie'] ?: null, 'prestador_documento' => $x['prest_doc'], 'prestador_nome' => $x['prest_nome'],
            'valor' => $x['valor'], 'data_competencia' => $x['competencia'], 'emitida_em' => $x['emitida_em'], 'codigo_servico' => $x['codigo'],
            'descricao' => $x['descricao'], 'xml_nfse' => $x['xml'], 'status' => 'ativa',
        ])->save();
        $r['recebidas']++;
    }

    private function cancelar(SimpleXMLElement $xml, array $d, array &$r): void
    {
        $v = fn (string $xp): string => trim((string) ($xml->xpath($xp)[0] ?? ''));
        $chave = $v('//*[local-name()="chNFSe"]') ?: (string) $d['chave'];
        $quando = $this->data($v('//*[local-name()="infPedReg"]/*[local-name()="dhEvento"]') ?: $v('//*[local-name()="infEvento"]/*[local-name()="dhProc"]')) ?: now();
        $motivo = mb_substr($v('//*[local-name()="xMotivo"]') ?: $v('//*[local-name()="xDesc"]'), 0, 255) ?: null;
        $codigo = substr($v('//*[local-name()="cMotivo"]'), 0, 1) ?: null;

        $nota = NotaFiscal::semIsolamento()->where('chave_acesso', $chave)->first();
        if ($nota) {
            if ($nota->status === StatusNota::Emitida && ($substituta = $v('//*[local-name()="chSubstituta"]'))) {
                // Cancelamento por substituição (105102): a original fica "substituída" e aponta para a nota nova, se ela já está aqui
                $nota->forceFill([
                    'status' => StatusNota::Substituida, 'cancelada_em' => $quando, 'cancelamento_motivo' => $motivo, 'cancelamento_codigo' => $codigo,
                    'xml_cancelamento' => $d['xml'], 'substituida_por_id' => NotaFiscal::semIsolamento()->where('chave_acesso', $substituta)->value('id'),
                ])->save();
                $r['cancelamentos']++;
            } elseif ($nota->status === StatusNota::Emitida) {
                $nota->forceFill(['status' => StatusNota::Cancelada, 'cancelada_em' => $quando, 'cancelamento_motivo' => $motivo, 'cancelamento_codigo' => $codigo, 'xml_cancelamento' => $d['xml']])->save();
                $r['cancelamentos']++;
            }

            return;
        }
        $rec = NfseRecebida::semIsolamento()->where('chave_acesso', $chave)->first();
        if ($rec && $rec->status !== 'cancelada') {
            $rec->forceFill(['status' => 'cancelada', 'cancelada_em' => $quando, 'cancelamento_motivo' => $motivo])->save();
            $r['cancelamentos']++;
        }
    }

    private function data(string $texto): ?Carbon
    {
        try {
            return $texto !== '' ? Carbon::parse($texto) : null;
        } catch (\Throwable) {
            return null;
        }
    }
}
