<?php

namespace App\Console\Commands;

use App\Models\Emitente;
use App\Services\Nfse\DistribuicaoDfeClient;
use Illuminate\Console\Command;

/** Sonda de leitura da distribuição de DF-e do ADN: mostra o que a API devolve, sem gravar nada no banco. */
class DistribuicaoDfeTeste extends Command
{
    protected $signature = 'nfse:distribuicao-teste {emitente : id do emitente} {--nsu=0 : último NSU já conhecido}';

    protected $description = 'Consulta (só leitura) a distribuição de DF-e do ADN com o certificado do emitente e resume o retorno';

    public function handle(): int
    {
        $e = Emitente::semIsolamento()->findOrFail($this->argument('emitente'));
        $this->line("Empresa #{$e->id} · ambiente ".($e->ambiente == 1 ? 'PRODUÇÃO' : 'restrita (homologação)').' · host '.config('nfse.urls.'.$e->ambiente.'.adn'));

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
}
