<?php

namespace App\Console\Commands;

use App\Models\Emitente;
use App\Services\Nfse\DistribuicaoDfeClient;
use Illuminate\Console\Command;

/** Sonda de leitura da distribuição de DF-e do ADN: mostra o que a API devolve, sem gravar nada no banco. */
class DistribuicaoDfeTeste extends Command
{
    protected $signature = 'nfse:distribuicao-teste {emitente : id do emitente} {--nsu=0 : último NSU já conhecido} {--resumo : percorre os lotes e conta por papel da empresa, série e tipo (sem listar dados de clientes)} {--paginas=40 : máximo de lotes no --resumo}';

    protected $description = 'Consulta (só leitura) a distribuição de DF-e do ADN com o certificado do emitente e resume o retorno';

    public function handle(): int
    {
        $e = Emitente::semIsolamento()->findOrFail($this->argument('emitente'));
        $this->line("Empresa #{$e->id} · ambiente ".($e->ambiente == 1 ? 'PRODUÇÃO' : 'restrita (homologação)').' · host '.config('nfse.urls.'.$e->ambiente.'.adn'));

        if ($this->option('resumo')) {
            return $this->resumo($e);
        }

        try {
            $r = DistribuicaoDfeClient::para($e)->lote((int) $this->option('nsu'));
        } catch (\Throwable $t) {
            $this->error(class_basename($t).': '.mb_substr($t->getMessage(), 0, 400));

            return self::FAILURE;
        }

        $this->line("HTTP {$r['http']}");
        if ($r['json'] === null) {
            $this->line('Corpo (não é JSON): '.$r['texto']);

            return self::SUCCESS;
        }
        $this->line('Campos da resposta: '.implode(', ', array_keys($r['json'])));
        foreach (['StatusProcessamento', 'TipoAmbiente', 'VersaoAplicativo', 'Erros', 'Alertas'] as $k) {
            if (isset($r['json'][$k]) && $r['json'][$k] !== []) {
                $this->line("{$k}: ".json_encode($r['json'][$k], JSON_UNESCAPED_UNICODE));
            }
        }
        $this->line(count($r['documentos']).' documento(s) no lote');
        foreach (array_slice($r['documentos'], 0, 15) as $d) {
            $this->line(sprintf('  NSU %d · %s%s · %s · xml=%s', $d['nsu'], $d['tipo'], $d['evento'] ? '/'.$d['evento'] : '', $d['chave'] ?: '-', $d['xml'] ? strlen($d['xml']).'B' : 'não'));
        }

        return self::SUCCESS;
    }

    /** Pagina por NSU e resume: quantas notas a empresa emitiu (prestador) ou recebeu (tomador), por série da DPS, e os eventos. */
    private function resumo(Emitente $e): int
    {
        $cnpj = preg_replace('/\D/', '', (string) $e->cnpj);
        $cliente = DistribuicaoDfeClient::para($e);
        $nsu = (int) $this->option('nsu');
        $conta = [];
        $total = 0;
        $minData = $maxData = null;

        for ($pag = 0; $pag < (int) $this->option('paginas'); $pag++) {
            $r = $cliente->lote($nsu);
            if ($r['http'] !== 200 || ! $r['documentos']) {
                $this->line("Parou no lote ".($pag + 1).": HTTP {$r['http']} · ".($r['json']['StatusProcessamento'] ?? mb_substr($r['texto'], 0, 120)));
                break;
            }
            foreach ($r['documentos'] as $d) {
                $nsu = max($nsu, $d['nsu']);
                $total++;
                $papel = $serie = '?';
                $tipo = ($d['tipo'] ?? '?').($d['evento'] ? '/'.$d['evento'] : '');
                if ($d['xml'] && ($x = @simplexml_load_string($d['xml']))) {
                    $v = fn (string $xp) => (string) (($x->xpath($xp)[0] ?? '') ?: '');
                    $prest = $v('//*[local-name()="prest"]/*[local-name()="CNPJ"]') ?: $v('//*[local-name()="emit"]/*[local-name()="CNPJ"]');
                    $toma = $v('//*[local-name()="toma"]/*[local-name()="CNPJ"]');
                    $papel = $prest === $cnpj ? 'prestador (emitida)' : ($toma === $cnpj ? 'tomador (recebida)' : 'outro/evento');
                    $serie = $v('//*[local-name()="infDPS"]/*[local-name()="serie"]') ?: '-';
                    $data = substr($v('//*[local-name()="infDPS"]/*[local-name()="dhEmi"]') ?: $v('//*[local-name()="dhProc"]'), 0, 10);
                    if ($data) {
                        $minData = $minData === null || $data < $minData ? $data : $minData;
                        $maxData = $maxData === null || $data > $maxData ? $data : $maxData;
                    }
                }
                $chave = "{$tipo} · {$papel} · série {$serie}";
                $conta[$chave] = ($conta[$chave] ?? 0) + 1;
            }
            $this->output->write('.');
        }

        $this->newLine();
        $this->line("{$total} documentos lidos (último NSU {$nsu}) · datas de {$minData} a {$maxData}");
        arsort($conta);
        foreach ($conta as $k => $n) {
            $this->line(sprintf('  %5d  %s', $n, $k));
        }

        return self::SUCCESS;
    }
}
