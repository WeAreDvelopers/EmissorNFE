<?php

namespace App\Console\Commands;

use App\Services\Nfse\MonitorServicoNacional;
use Illuminate\Console\Command;

/** Sonda a SEFIN e o ADN (produção e homologação) e guarda o resultado para o card "Situação do Emissor Nacional". */
class MonitorarServicoNacional extends Command
{
    protected $signature = 'nfse:monitorar';

    protected $description = 'Sonda a SEFIN e o ADN e registra se estão respondendo';

    public function handle(MonitorServicoNacional $monitor): int
    {
        foreach ([1, 2] as $ambiente) {
            try {
                $n = $monitor->sondar($ambiente);
                $this->line("Ambiente {$ambiente}: ".($n ? "{$n} sondagens gravadas." : 'sem empresa ativa com certificado.'));
            } catch (\Throwable $e) {
                report($e);
                $this->error("Ambiente {$ambiente}: {$e->getMessage()}");
            }
        }
        $monitor->limpar();

        return self::SUCCESS;
    }
}
