<?php

namespace App\Services\Nfse;

use App\Models\Emitente;
use App\Models\StatusServicoCheck;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/**
 * Monitor próprio do Emissor Nacional: sonda a SEFIN e o ADN com o certificado de uma empresa da plataforma e
 * cruza com o resultado real das emissões. Consultas leves, só leitura, sem custo (a SEFIN responde 404 a uma DPS que não existe).
 */
class MonitorServicoNacional
{
    public const OPERANDO = 'operando';
    public const INSTAVEL = 'instavel';
    public const FORA = 'fora';
    public const SEM_DADOS = 'sem_dados';

    /** Resposta acima disso (ms) conta como lenta. */
    public const LENTO_MS = 4000;

    /** Sonda os dois serviços de um ambiente e grava o resultado. Sem empresa com certificado, não faz nada. */
    public function sondar(int $ambiente): int
    {
        $emitente = $this->emitente($ambiente);
        if (! $emitente) {
            return 0;
        }

        $pem = Certificado::doEmitente($emitente)->arquivosPem();
        $cnpj = preg_replace('/\D/', '', (string) $emitente->cnpj);
        $opcoes = ['cert' => $pem['cert'], 'ssl_key' => $pem['key']];

        $this->registrar($ambiente, 'sefin', config('nfse.urls.'.$ambiente.'.sefin'), '/dps/DPS'.str_repeat('0', 42), [], $opcoes);
        $this->registrar($ambiente, 'adn', config('nfse.urls.'.$ambiente.'.adn'), '/DFe/999999999999', ['cnpjConsulta' => $cnpj, 'lote' => 'true'], $opcoes);

        return 2;
    }

    private function registrar(int $ambiente, string $servico, string $base, string $caminho, array $query, array $opcoes): void
    {
        $inicio = microtime(true);
        $http = null;
        $erro = null;
        try {
            $http = Http::baseUrl($base)->acceptJson()->timeout(15)->withOptions($opcoes)->get($caminho, $query)->status();
        } catch (ConnectionException $e) {
            $erro = mb_substr($e->getMessage(), 0, 190);
        } catch (\Throwable $e) {
            $erro = mb_substr($e->getMessage(), 0, 190);
        }
        $ms = (int) round((microtime(true) - $inicio) * 1000);

        // Responder (200, 400, 404...) é estar no ar; 5xx, 429 e falha de conexão contam como problema
        StatusServicoCheck::create([
            'ambiente' => $ambiente, 'servico' => $servico, 'ok' => $http !== null && $http < 500 && $http !== 429,
            'http' => $http, 'ms' => $erro ? null : $ms, 'erro' => $erro, 'verificado_em' => now(),
        ]);
    }

    /** Empresa cujo certificado faz a sondagem: a indicada em NFSE_MONITOR_EMITENTE_{ambiente} ou a primeira ativa com certificado. */
    private function emitente(int $ambiente): ?Emitente
    {
        $id = config('nfse.monitor.emitente.'.$ambiente);
        $q = Emitente::semIsolamento()->where('ativo', true)->whereNotNull('certificado_arquivo')->where('ambiente', $ambiente);

        return $id ? (clone $q)->whereKey($id)->first() : $q->orderBy('id')->first();
    }

    /**
     * Situação atual de um ambiente: sondagens recentes da SEFIN + emissões reais da última hora.
     *
     * @return array{estado:string, titulo:string, detalhe:string, ms:?int, verificado_em:?Carbon, adn_ok:?bool, historico:array, falhas:int, tentativas:int}
     */
    public function situacao(int $ambiente): array
    {
        $recentes = StatusServicoCheck::where('ambiente', $ambiente)->where('servico', 'sefin')->where('verificado_em', '>=', now()->subMinutes(30))->orderByDesc('verificado_em')->limit(4)->get();
        $ultima = $recentes->first();
        $adn = StatusServicoCheck::where('ambiente', $ambiente)->where('servico', 'adn')->orderByDesc('verificado_em')->first();

        $trafego = DB::table('notas_fiscais')->where('ambiente', $ambiente)->where('updated_at', '>=', now()->subHour())->whereIn('status', ['emitida', 'falhou'])
            ->selectRaw("sum(status = 'emitida') as ok, sum(status = 'falhou') as falhas")->first();
        $falhas = (int) ($trafego->falhas ?? 0);
        $tentativas = $falhas + (int) ($trafego->ok ?? 0);
        $taxaAlta = $tentativas >= 3 && $falhas / $tentativas >= 0.3;

        $fora = $recentes->take(2)->count() === 2 && $recentes->take(2)->every(fn ($c) => ! $c->ok);
        $lenta = $ultima && $ultima->ok && ($ultima->ms ?? 0) > self::LENTO_MS;

        $estado = match (true) {
            ! $ultima => self::SEM_DADOS,
            $fora => self::FORA,
            ! $ultima->ok || $lenta || $taxaAlta => self::INSTAVEL,
            default => self::OPERANDO,
        };

        [$titulo, $detalhe] = match ($estado) {
            self::OPERANDO => ['Operando normalmente', 'O Emissor Nacional está respondendo. As notas saem e voltam sem demora.'],
            self::INSTAVEL => ['Instável', 'O Emissor Nacional está lento ou falhando em parte das tentativas. As notas podem demorar; as que falham por instabilidade são reenviadas sozinhas, sem custo extra.'],
            self::FORA => ['Fora do ar', 'O Emissor Nacional não está respondendo. Notas enviadas agora ficam na fila e saem quando ele voltar; você não precisa reenviar.'],
            default => ['Aguardando a primeira verificação', 'A verificação automática roda a cada 5 minutos.'],
        };

        return [
            'estado' => $estado, 'titulo' => $titulo, 'detalhe' => $detalhe, 'ms' => $ultima?->ms, 'verificado_em' => $ultima?->verificado_em,
            'adn_ok' => $adn?->ok, 'historico' => $this->historico($ambiente), 'falhas' => $falhas, 'tentativas' => $tentativas,
        ];
    }

    /** Últimas 24 horas em 48 blocos de 30 minutos: o pior estado das sondagens da SEFIN em cada um (null = sem sondagem). */
    private function historico(int $ambiente): array
    {
        $fim = now()->startOfMinute();
        $fim->minute($fim->minute >= 30 ? 30 : 0);
        $inicio = $fim->copy()->subMinutes(30 * 47);
        $porBloco = [];
        foreach (StatusServicoCheck::where('ambiente', $ambiente)->where('servico', 'sefin')->where('verificado_em', '>=', $inicio)->get() as $c) {
            $min = $c->verificado_em->copy()->startOfMinute();
            $min->minute($min->minute >= 30 ? 30 : 0);
            $k = $min->format('Y-m-d H:i');
            $nivel = ! $c->ok ? 2 : (($c->ms ?? 0) > self::LENTO_MS ? 1 : 0);
            $porBloco[$k] = max($porBloco[$k] ?? 0, $nivel);
        }

        $blocos = [];
        for ($d = $inicio->copy(); $d->lte($fim); $d->addMinutes(30)) {
            $nivel = $porBloco[$d->format('Y-m-d H:i')] ?? null;
            $blocos[] = ['hora' => $d->copy()->timezone('America/Sao_Paulo')->format('d/m H:i'), 'estado' => $nivel === null ? self::SEM_DADOS : [self::OPERANDO, self::INSTAVEL, self::FORA][$nivel]];
        }

        return $blocos;
    }

    /** Apaga o histórico com mais de 30 dias. */
    public function limpar(): int
    {
        return StatusServicoCheck::where('verificado_em', '<', now()->subDays(30))->delete();
    }
}
