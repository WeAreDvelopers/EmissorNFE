<?php

namespace App\Http\Controllers;

use App\Enums\StatusNota;
use App\Models\Importacao;
use App\Models\NotaFiscal;
use App\Services\Creditos\CarteiraService;
use App\Support\PeriodoRelatorio;
use App\Support\Tenancy\ContaAtual;
use App\Support\Tenancy\EmitenteAtual;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * Tela inicial: primeiro "o que preciso fazer agora?" (avisos, créditos, fila) e, logo abaixo,
 * o painel do negócio no período escolhido (por data de competência): faturamento, evolução, clientes, serviços e saúde das emissões.
 */
class InicioController extends Controller
{
    public function __invoke(Request $request, ContaAtual $contaAtual, CarteiraService $creditos)
    {
        $this->authorize('consultar');

        $emitenteAtual = app(EmitenteAtual::class)->emitente();
        $ambiente = ((int) $emitenteAtual?->ambiente) ?: null;

        $porStatus = NotaFiscal::selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
        $n = fn (StatusNota $s) => (int) ($porStatus[$s->value] ?? 0);

        $carteira = $creditos->saldo($contaAtual->id());
        $recentes = Importacao::with('emitente')->doAmbiente($ambiente)->latest()->limit(5)->get();

        $resumos = NotaFiscal::whereIn('importacao_id', $recentes->pluck('id'))
            ->selectRaw('importacao_id, status, count(*) as total')->groupBy('importacao_id', 'status')->get()
            ->groupBy('importacao_id')
            ->map(fn ($l) => collect(StatusNota::cases())->mapWithKeys(fn ($s) => [$s->value => (int) ($l->firstWhere('status', $s->value)->total ?? 0)])->all());

        $periodo = PeriodoRelatorio::daRequisicao($request);

        return view('inicio', [
            'carteira'   => $carteira,
            'andamento'  => $n(StatusNota::Pendente) + $n(StatusNota::Enviando) + $n(StatusNota::AguardandoCredito),
            'aguardandoCredito' => $n(StatusNota::AguardandoCredito),
            'recusadas'  => $n(StatusNota::Rejeitada),
            'invalidas'  => $n(StatusNota::Invalida),
            'falhas'     => $n(StatusNota::Falhou),
            'recentes'   => $recentes,
            'resumos'    => $resumos,
            'temEmitente' => \App\Models\Emitente::exists(),
            'periodo'    => $periodo,
            'painel'     => $this->painel($periodo, $ambiente),
        ]);
    }

    /** Números e séries do painel no período, comparados ao período imediatamente anterior (mesmo tamanho). */
    private function painel(PeriodoRelatorio $p, ?int $ambiente): array
    {
        $totais = function (PeriodoRelatorio $per) use ($ambiente) {
            $linhas = $this->base($per, $ambiente)->where('status', '!=', StatusNota::Rascunho)
                ->selectRaw('status, count(*) as qtd, sum(valor) as total')->groupBy('status')->get()->keyBy(fn ($l) => $l->status->value);
            $q = fn (StatusNota $s) => (int) ($linhas[$s->value]->qtd ?? 0);
            $v = fn (StatusNota $s) => (float) ($linhas[$s->value]->total ?? 0);

            $emitidas = $q(StatusNota::Emitida);
            $canceladas = $q(StatusNota::Cancelada);
            $problemas = $q(StatusNota::Rejeitada) + $q(StatusNota::Invalida) + $q(StatusNota::Falhou);
            $substituidas = $q(StatusNota::Substituida);
            $concluidas = $emitidas + $canceladas + $substituidas + $problemas;

            return [
                'emitidas'   => $emitidas,
                'valor'      => $v(StatusNota::Emitida),
                'ticket'     => $emitidas ? $v(StatusNota::Emitida) / $emitidas : 0.0,
                'canceladas' => $canceladas,
                'valorCanceladas' => $v(StatusNota::Cancelada),
                'recusadas'  => $q(StatusNota::Rejeitada),
                'invalidas'  => $q(StatusNota::Invalida),
                'falhas'     => $q(StatusNota::Falhou),
                'andamento'  => $q(StatusNota::AguardandoCredito) + $q(StatusNota::Pendente) + $q(StatusNota::Enviando),
                // De tudo que teve desfecho, quanto saiu certo (emitida, mesmo que cancelada depois)
                'aprovacao'  => $concluidas ? round(($emitidas + $canceladas + $substituidas) / $concluidas * 100, 1) : null,
                'funil'      => collect(StatusNota::cases())->reject(fn ($s) => $s === StatusNota::Rascunho)
                    ->mapWithKeys(fn ($s) => [$s->value => $q($s)])->all(),
            ];
        };

        $atual = $totais($p);
        $anterior = $totais($p->anterior());

        $emitidas = fn () => $this->base($p, $ambiente)->where('status', StatusNota::Emitida);

        // Evolução: por dia até ~2 meses; acima disso, por mês (barras legíveis)
        $porMes = $p->dias() > 62;
        $acum = [];
        foreach ($emitidas()->selectRaw('data_competencia as dia, count(*) as qtd, sum(valor) as total')->groupBy('data_competencia')->get() as $l) {
            $dia = Carbon::parse($l->dia);
            $chave = $porMes ? $dia->format('Y-m') : $dia->format('Y-m-d');
            $acum[$chave] = [($acum[$chave][0] ?? 0) + (int) $l->qtd, ($acum[$chave][1] ?? 0) + (float) $l->total];
        }
        $serie = [];
        for ($d = $porMes ? $p->inicio->copy()->startOfMonth() : $p->inicio->copy(); $d->lte($p->fim); $porMes ? $d->addMonthNoOverflow() : $d->addDay()) {
            $chave = $d->format($porMes ? 'Y-m' : 'Y-m-d');
            $serie[] = [
                'rotulo' => $porMes ? ucfirst($d->translatedFormat('M/y')) : $d->format('d/m'),
                'cheio'  => $porMes ? ucfirst($d->translatedFormat('F \d\e Y')) : $d->format('d/m/Y'),
                'qtd'    => $acum[$chave][0] ?? 0,
                'valor'  => $acum[$chave][1] ?? 0.0,
            ];
        }

        $clientes = $emitidas()->selectRaw('sem_tomador, tomador_documento, max(tomador_nome) as nome, count(*) as qtd, sum(valor) as total')
            ->groupBy('sem_tomador', 'tomador_documento')->orderByDesc('total')->limit(8)->get();
        $totalClientes = (int) $emitidas()->selectRaw('count(distinct tomador_documento) as c')->value('c');

        $servicos = $emitidas()->selectRaw('codigo_servico, count(*) as qtd, sum(valor) as total')
            ->groupBy('codigo_servico')->orderByDesc('total')->limit(6)->get();

        $origens = $emitidas()->selectRaw('origem, count(*) as qtd, sum(valor) as total')->groupBy('origem')->get()->keyBy('origem');

        return [
            'atual'    => $atual,
            'anterior' => $anterior,
            'anteriorRotulo' => $p->anterior()->rotulo(),
            'serie'    => $serie,
            'porMes'   => $porMes,
            'clientes' => $clientes,
            'totalClientes' => $totalClientes,
            'servicos' => $servicos,
            'planilha' => ['qtd' => (int) ($origens['planilha']->qtd ?? 0), 'valor' => (float) ($origens['planilha']->total ?? 0)],
            'manual'   => ['qtd' => (int) ($origens['web']->qtd ?? 0), 'valor' => (float) ($origens['web']->total ?? 0)],
            'portal'   => ['qtd' => (int) ($origens['portal']->qtd ?? 0), 'valor' => (float) ($origens['portal']->total ?? 0)],
            'recebidas' => [
                'qtd'   => (int) $this->recebidas($p, $ambiente)->where('status', 'ativa')->count(),
                'valor' => (float) $this->recebidas($p, $ambiente)->where('status', 'ativa')->sum('valor'),
            ],
            'semDestinatario' => (float) $emitidas()->where('sem_tomador', true)->sum('valor'),
        ];
    }

    private function recebidas(PeriodoRelatorio $p, ?int $ambiente)
    {
        return \App\Models\NfseRecebida::query()->doAmbiente($ambiente)->whereBetween('data_competencia', [$p->inicio->toDateString(), $p->fim->toDateString()]);
    }

    private function base(PeriodoRelatorio $p, ?int $ambiente)
    {
        return NotaFiscal::query()->doAmbiente($ambiente)->whereBetween('data_competencia', [$p->inicio->toDateString(), $p->fim->toDateString()]);
    }
}
