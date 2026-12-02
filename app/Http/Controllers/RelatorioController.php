<?php

namespace App\Http\Controllers;

use App\Enums\StatusNota;
use App\Models\NotaFiscal;
use App\Support\PeriodoRelatorio;
use Illuminate\Http\Request;

/** Exportação em CSV das notas emitidas no período (por competência); o painel em si fica na página Início. */
class RelatorioController extends Controller
{
    /** O relatório virou o painel da página Início; esta rota só leva para lá (mantém links antigos). */
    public function index(Request $request)
    {
        return redirect()->route('inicio', $request->only('mes', 'de', 'ate'));
    }

    /** CSV das notas emitidas no período (abre direto no Excel: UTF-8 com BOM e ponto e vírgula). */
    public function csv(Request $request)
    {
        $this->authorize('consultar');
        $p = PeriodoRelatorio::daRequisicao($request);
        [$inicio, $fim] = [$p->inicio->toDateString(), $p->fim->toDateString()];
        $mes = $p->inicio->isSameDay($p->inicio->copy()->startOfMonth()) && $p->fim->isSameDay($p->inicio->copy()->endOfMonth())
            ? $p->inicio->format('Y-m') : $inicio.'_a_'.$fim;

        $notas = NotaFiscal::with('emitente')->doAmbiente($this->ambiente())->where('status', StatusNota::Emitida)->whereBetween('data_competencia', [$inicio, $fim])
            ->orderBy('data_competencia')->orderBy('id');

        return response()->streamDownload(function () use ($notas) {
            $f = fopen('php://output', 'w');
            fwrite($f, "\xEF\xBB\xBF");
            fputcsv($f, ['Competência', 'NFS-e nº', 'Emitida em', 'Cliente', 'CNPJ/CPF', 'Valor (R$)', 'Código de serviço', 'Descrição', 'Empresa', 'Chave de acesso'], ';');
            $notas->chunkById(500, function ($lote) use ($f) {
                foreach ($lote as $n) {
                    fputcsv($f, [
                        $n->data_competencia?->format('d/m/Y'), $n->numero_nfse, $n->emitida_em?->timezone('America/Sao_Paulo')->format('d/m/Y H:i'),
                        $n->sem_tomador ? 'Sem destinatário informado' : $n->tomador_nome, $n->sem_tomador ? '' : \App\Support\Documento::formatar($n->tomador_documento),
                        number_format((float) $n->valor, 2, ',', ''), $n->codigo_servico, $n->descricao, $n->emitente?->razao_social, $n->chave_acesso,
                    ], ';');
                }
            });
            fclose($f);
        }, "notas-emitidas-{$mes}.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Ambiente da empresa ativa (1 produção | 2 teste): o relatório só conta notas dele. */
    private function ambiente(): ?int
    {
        return ((int) app(\App\Support\Tenancy\EmitenteAtual::class)->emitente()?->ambiente) ?: null;
    }
}
