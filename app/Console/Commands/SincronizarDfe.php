<?php

namespace App\Console\Commands;

use App\Models\Emitente;
use App\Services\Nfse\SincronizadorDfe;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/** Traz do ADN as notas da empresa que não saíram pelo nosso sistema (portal nacional etc.), as recebidas e os cancelamentos. */
class SincronizarDfe extends Command
{
    protected $signature = 'nfse:sincronizar-dfe {emitente? : id da empresa (sem informar, todas as ativas com certificado válido)} {--recomecar : volta ao NSU 0} {--lotes=200 : máximo de lotes (50 documentos cada) por empresa}';

    protected $description = 'Sincroniza com a distribuição de DF-e do ADN: notas do portal nacional, recebidas e cancelamentos';

    public function handle(SincronizadorDfe $sync): int
    {
        $empresas = Emitente::semIsolamento()->where('ativo', true)->whereNotNull('certificado_arquivo')
            ->when($this->argument('emitente'), fn ($q, $id) => $q->whereKey($id))
            ->where(fn ($q) => $q->whereNull('certificado_validade')->orWhere('certificado_validade', '>', now()))
            ->get();

        $falhas = 0;
        foreach ($empresas as $e) {
            try {
                $r = $sync->sincronizar($e, null, (int) $this->option('lotes'), (bool) $this->option('recomecar'));
                $this->line(sprintf('#%d %s: %d lido(s) · +%d emitida(s) · +%d recebida(s) · %d cancelamento(s) · %d já existiam · %d ignorado(s) · NSU %d%s',
                    $e->id, $e->ambiente == 1 ? 'produção' : 'homologação', $r['lidos'], $r['emitidas'], $r['recebidas'], $r['cancelamentos'], $r['ja_existiam'], $r['ignorados'], $r['ultimo_nsu'], $r['completo'] ? '' : ' (há mais: rode de novo)'));
            } catch (\Throwable $t) {
                $falhas++;
                Log::warning('Sincronização DF-e falhou', ['emitente' => $e->id, 'erro' => $t->getMessage()]);
                $this->error("#{$e->id}: ".mb_substr($t->getMessage(), 0, 300));
            }
        }

        return $falhas ? self::FAILURE : self::SUCCESS;
    }
}
