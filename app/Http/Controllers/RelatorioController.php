<?php

namespace App\Http\Controllers;

use App\Enums\StatusNota;
use App\Models\NotaFiscal;
use App\Support\PeriodoRelatorio;
use Illuminate\Http\Request;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelData;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/** Exportação em planilha (Excel) das notas emitidas no período (por competência); o painel em si fica na página Início. */
class RelatorioController extends Controller
{
    /** O relatório virou o painel da página Início; esta rota só leva para lá (mantém links antigos). */
    public function index(Request $request)
    {
        return redirect()->route('inicio', $request->only('mes', 'de', 'ate'));
    }

    /** Link antigo do CSV: leva para a planilha em Excel (o CSV abria com acento quebrado e números em notação científica). */
    public function csv(Request $request)
    {
        return redirect()->route('relatorios.planilha', $request->only('mes', 'de', 'ate'));
    }

    /**
     * Planilha em Excel (.xlsx) das notas emitidas no período (por competência). Formato real de planilha, sem os problemas do CSV:
     * acentos corretos, datas como data, valor em R$ com separador de milhar e a chave de acesso como texto (sem notação científica).
     */
    public function planilha(Request $request)
    {
        $this->authorize('consultar');
        $p = PeriodoRelatorio::daRequisicao($request);
        [$inicio, $fim] = [$p->inicio->toDateString(), $p->fim->toDateString()];
        $mes = $p->inicio->isSameDay($p->inicio->copy()->startOfMonth()) && $p->fim->isSameDay($p->inicio->copy()->endOfMonth())
            ? $p->inicio->format('Y-m') : $inicio.'_a_'.$fim;

        $notas = NotaFiscal::with('emitente')->doAmbiente($this->ambiente())->where('status', StatusNota::Emitida)->whereBetween('data_competencia', [$inicio, $fim])
            ->orderBy('data_competencia')->orderBy('id');

        $livro = new Spreadsheet;
        $aba = $livro->getActiveSheet()->setTitle('Notas emitidas');
        $titulos = ['Competência', 'NFS-e nº', 'Emitida em', 'Cliente', 'CNPJ/CPF', 'Valor (R$)', 'Código de serviço', 'Descrição', 'Empresa', 'Chave de acesso'];
        $aba->fromArray($titulos, null, 'A1');

        $linha = 2;
        $texto = DataType::TYPE_STRING;
        $notas->chunkById(500, function ($lote) use ($aba, &$linha, $texto) {
            foreach ($lote as $n) {
                $aba->setCellValue("A{$linha}", $n->data_competencia ? ExcelData::PHPToExcel($n->data_competencia->copy()->startOfDay()->toDateTime()) : null);
                $aba->setCellValueExplicit("B{$linha}", (string) $n->numero_nfse, $texto);
                $aba->setCellValue("C{$linha}", $n->emitida_em ? ExcelData::PHPToExcel($n->emitida_em->timezone('America/Sao_Paulo')->toDateTimeString()) : null);
                $aba->setCellValueExplicit("D{$linha}", $n->sem_tomador ? 'Sem destinatário informado' : (string) $n->tomador_nome, $texto);
                $aba->setCellValueExplicit("E{$linha}", $n->sem_tomador ? '' : \App\Support\Documento::formatar($n->tomador_documento), $texto);
                $aba->setCellValue("F{$linha}", (float) $n->valor);
                $aba->setCellValueExplicit("G{$linha}", (string) $n->codigo_servico, $texto);
                $aba->setCellValueExplicit("H{$linha}", (string) $n->descricao, $texto);
                $aba->setCellValueExplicit("I{$linha}", (string) $n->emitente?->razao_social, $texto);
                $aba->setCellValueExplicit("J{$linha}", (string) $n->chave_acesso, $texto);   // 50 dígitos: como texto, para o Excel não virar 3,55E+49
                $linha++;
            }
        });

        $ultima = max($linha - 1, 2);
        $aba->getStyle("A2:A{$ultima}")->getNumberFormat()->setFormatCode('dd/mm/yyyy');
        $aba->getStyle("C2:C{$ultima}")->getNumberFormat()->setFormatCode('dd/mm/yyyy hh:mm');
        $aba->getStyle("F2:F{$ultima}")->getNumberFormat()->setFormatCode('"R$" #,##0.00');
        $aba->getStyle('A1:J1')->getFont()->setBold(true);
        $aba->getStyle('A1:J1')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('E7EFEA');
        $aba->freezePane('A2');
        $aba->setAutoFilter("A1:J{$ultima}");
        foreach (range('A', 'J') as $col) {
            $aba->getColumnDimension($col)->setAutoSize(true);
        }

        $arquivo = tempnam(sys_get_temp_dir(), 'nfse');
        (new Xlsx($livro))->save($arquivo);
        $livro->disconnectWorksheets();

        return response()->download($arquivo, "notas-emitidas-{$mes}.xlsx", ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'])->deleteFileAfterSend(true);
    }

    /** Ambiente da empresa ativa (1 produção | 2 teste): o relatório só conta notas dele. */
    private function ambiente(): ?int
    {
        return ((int) app(\App\Support\Tenancy\EmitenteAtual::class)->emitente()?->ambiente) ?: null;
    }
}
