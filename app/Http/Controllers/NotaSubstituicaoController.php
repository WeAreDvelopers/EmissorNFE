<?php

namespace App\Http\Controllers;

use App\Enums\StatusNota;
use App\Models\NotaFiscal;

/**
 * Substituição de NFS-e: abre o formulário de Nota Rápida já preenchido com os dados da nota original.
 * A nota nova sai com o grupo subst na DPS; quando a SEFIN a autoriza, a original passa a "substituída".
 */
class NotaSubstituicaoController extends Controller
{
    public const MOTIVOS = [
        '01' => 'Desenquadramento do Simples Nacional',
        '02' => 'Enquadramento no Simples Nacional',
        '03' => 'Inclusão retroativa de imunidade ou isenção',
        '04' => 'Exclusão retroativa de imunidade ou isenção',
        '05' => 'Rejeição da nota pelo cliente (responsável pelo recolhimento)',
        '99' => 'Outros (descreva abaixo)',
    ];

    public function form(NotaFiscal $nota)
    {
        $this->authorize('emitir');

        if ($nota->status !== StatusNota::Emitida || ! $nota->chave_acesso) {
            return redirect()->route('notas.index', ['q' => $nota->numero_nfse ?: null])->with('ok', 'Só dá para substituir uma NFS-e que está emitida.');
        }
        if ($nota->sem_tomador) {
            return redirect()->route('notas.index', ['q' => $nota->numero_nfse])->with('ok', 'Uma NFS-e sem destinatário informado não pode ser substituída (E0056). Se precisar, cancele e emita de novo.');
        }

        $t = $nota->tomador;

        return redirect()->route('notas.manual')->withInput([
            'emitente_id'        => $nota->emitente_id,
            'substitui_nota_id'  => $nota->id,
            'usar_padrao'        => '',
            'tomador_documento'  => \App\Support\Documento::formatar($nota->tomador_documento),
            'tomador_nome'       => $nota->tomador_nome,
            'tomador_nome_fantasia' => (string) $t?->nome_fantasia,
            'tomador_email'      => $nota->tomador_email ?: (string) $t?->emailPrincipal(),
            'codigo_servico'     => $nota->codigo_servico,
            'codigo_nbs'         => (string) $nota->codigo_nbs,
            'descricao'          => $nota->descricao,
            'valor'              => number_format((float) $nota->valor, 2, ',', '.'),
            'data_competencia'   => $nota->data_competencia?->toDateString(),
            'cep'                => $t?->cep ? substr($t->cep, 0, 5).'-'.substr($t->cep, 5) : '',
            'logradouro'         => (string) $t?->logradouro,
            'numero'             => (string) $t?->numero,
            'complemento'        => (string) $t?->complemento,
            'bairro'             => (string) $t?->bairro,
            'municipio'          => (string) $t?->municipio,
            'uf'                 => (string) $t?->uf,
        ]);
    }
}
