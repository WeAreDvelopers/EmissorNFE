<x-app-layout titulo="Início">
    @php $atencao = $recusadas + $invalidas + $falhas; @endphp

    <div class="max-w-[1680px] mx-auto px-4 sm:px-6 lg:px-8 py-6 space-y-5">

        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <h1 class="text-2xl font-semibold">Início</h1>
                <p class="text-[15px] text-ink-700">O que precisa de você agora e como o seu negócio está indo.</p>
            </div>
            @can('emitir')
                @if ($temEmitente)
                    <a href="{{ route('importacoes.criar') }}" class="btn btn-primary">
                        <svg class="w-[18px] h-[18px]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 16V4M7 9l5-5 5 5M5 20h14"/></svg>
                        Importar planilha
                    </a>
                @endif
            @endcan
        </div>

        @unless ($temEmitente)
            <div class="card p-6 border-2 border-brand-600">
                <h2 class="text-lg font-semibold">Falta só cadastrar a empresa que vai emitir as notas</h2>
                <p class="mt-1 text-[15px] text-ink-700">Você envia o certificado digital e a gente preenche o resto. Leva uns 5 minutos e é uma vez só.</p>
                @can('gerenciar-emitentes')<a href="{{ route('emitentes.criar') }}" class="btn btn-primary mt-4">Cadastrar empresa</a>@endcan
            </div>
        @endunless

        <div class="grid grid-cols-1 lg:grid-cols-2 gap-4 empty:hidden">
        @if ($atencao > 0)
            <div class="card bg-warn-50 border-warn-200 p-4 sm:px-5 flex flex-wrap items-center gap-4">
                <span class="w-10 h-10 rounded-full bg-warn-100 flex items-center justify-center shrink-0" aria-hidden="true"><svg class="w-5 h-5 text-warn-800" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="M12 8v5M12 17h.01"/></svg></span>
                <div class="flex-1 min-w-[200px]">
                    <div class="text-lg font-semibold text-warn-900">{{ $atencao }} {{ $atencao === 1 ? 'nota precisa' : 'notas precisam' }} de você</div>
                    <div class="text-sm text-warn-800 mt-0.5">@cobranca Nenhuma delas gastou crédito. @endcobranca Resolva por grupo, em poucos cliques.</div>
                </div>
                <a href="{{ route('pendencias') }}" class="btn btn-atencao">Resolver agora</a>
            </div>
        @endif

        @if ($aguardandoCredito > 0 && ! app(\App\Support\Tenancy\EmitenteAtual::class)->semCobranca())
            <div class="card bg-amber-50 border-amber-200 p-4 sm:px-5 flex flex-wrap items-center gap-4">
                <div class="flex-1 min-w-[200px]">
                    <div class="text-lg font-semibold text-amber-900">{{ $aguardandoCredito }} {{ $aguardandoCredito === 1 ? 'nota está aguardando' : 'notas estão aguardando' }} crédito</div>
                    <div class="text-sm text-amber-900 mt-0.5">Assim que você recarregar, elas voltam para a fila sozinhas.</div>
                </div>
                @can('comprar-creditos')<a href="{{ route('creditos.index') }}" class="btn btn-primary">Recarregar créditos</a>@endcan
            </div>
        @endif
        </div>

        <x-status-nacional />

        @php $semCreditos = app(\App\Support\Tenancy\EmitenteAtual::class)->semCobranca(); @endphp
        @php
            $a = $painel['atual']; $b = $painel['anterior'];
            $f = fn ($n) => number_format($n, 0, ',', '.');
            $brl = fn ($v) => 'R$ '.number_format($v, 2, ',', '.');
            $brlK = fn ($v) => $v >= 1000000 ? 'R$ '.number_format($v / 1000000, 1, ',', '.').' mi' : ($v >= 10000 ? 'R$ '.number_format($v / 1000, 0, ',', '.').' mil' : 'R$ '.number_format($v, 0, ',', '.'));
            // Variação contra o período anterior (null quando não há base de comparação)
            $delta = fn ($atual, $ant) => $ant > 0 ? round(($atual - $ant) / $ant * 100, 1) : null;
            $rotuloDelta = function ($d, $inverso = false) {
                if ($d === null) return '<span class="text-ink-600">sem base de comparação</span>';
                if ($d == 0) return '<span class="text-ink-600">igual ao período anterior</span>';
                $bom = $inverso ? $d < 0 : $d > 0;
                return '<span class="font-medium '.($bom ? 'text-ok-800' : 'text-warn-800').'">'.($d > 0 ? '▲' : '▼').' '.number_format(abs($d), 1, ',', '.').'%</span> <span class="text-ink-600">vs período anterior</span>';
            };
            $maxSerie = max(1, collect($painel['serie'])->max('valor'));
            $passo = max(1, (int) ceil(count($painel['serie']) / 12));
            $barra = fn ($v, $max) => $max > 0 ? max($v > 0 ? 2 : 0, round($v / $max * 100, 1)) : 0;
            $totalValor = max(0.01, $a['valor']);
            $statusRotulo = ['emitida' => 'Emitidas', 'cancelada' => 'Canceladas', 'substituida' => 'Substituídas', 'rejeitada' => 'Recusadas pela prefeitura', 'invalida' => 'Dado inválido', 'falhou' => 'Não saíram (instabilidade)', 'aguardando_credito' => 'Aguardando crédito', 'pendente' => 'Na fila', 'enviando' => 'Enviando'];
            $statusCor = ['emitida' => 'bg-brand-600', 'cancelada' => 'bg-perigo-600', 'rejeitada' => 'bg-warn-600', 'invalida' => 'bg-warn-600', 'falhou' => 'bg-warn-600', 'aguardando_credito' => 'bg-info-500', 'pendente' => 'bg-info-500', 'enviando' => 'bg-info-500'];
            $maxFunil = max(1, max($a['funil']));
            $csvQuery = ['de' => $periodo->inicio->toDateString(), 'ate' => $periodo->fim->toDateString()];
        @endphp

        <section class="space-y-4" aria-labelledby="painel-titulo">
            <div class="card p-4 flex flex-wrap gap-x-6 gap-y-3 items-end justify-between">
                <div class="min-w-[260px]">
                    <h2 id="painel-titulo" class="text-xl font-semibold">Painel do negócio</h2>
                    <p class="text-sm text-ink-700">Por data de competência · <b>{{ $periodo->rotulo() }}</b> · compara com {{ $painel['anteriorRotulo'] }}</p>
                </div>
                <form method="GET" action="{{ route('inicio') }}" class="flex flex-wrap gap-x-3 gap-y-2 items-end">
                    <div>
                        <label for="de" class="campo-rotulo">De</label>
                        <input id="de" name="de" type="date" value="{{ $periodo->inicio->toDateString() }}" class="campo-entrada !mt-0.5">
                    </div>
                    <div>
                        <label for="ate" class="campo-rotulo">Até</label>
                        <input id="ate" name="ate" type="date" value="{{ $periodo->fim->toDateString() }}" class="campo-entrada !mt-0.5">
                    </div>
                    <button class="btn btn-primary">Aplicar</button>
                    <div class="flex flex-wrap gap-2" role="group" aria-label="Atalhos de período">
                        @foreach (\App\Support\PeriodoRelatorio::atalhos() as $nome => [$de, $ate])
                            @php $ativo = $de->isSameDay($periodo->inicio) && $ate->isSameDay($periodo->fim); @endphp
                            <a href="{{ route('inicio', ['de' => $de->toDateString(), 'ate' => $ate->toDateString()]) }}" @if ($ativo) aria-current="true" @endif class="btn btn-sm {{ $ativo ? 'btn-primary' : '' }}">{{ $nome }}</a>
                        @endforeach
                        <a href="{{ route('relatorios.planilha', $csvQuery) }}" class="btn btn-sm" title="Baixar as notas emitidas do período em planilha do Excel (.xlsx)">Planilha (Excel)</a>
                    </div>
                </form>
            </div>

            <div class="grid grid-cols-2 md:grid-cols-3 {{ $semCreditos ? 'xl:grid-cols-5' : 'xl:grid-cols-6' }} gap-3">
                <div class="card p-4">
                    <div class="text-sm text-ink-600">Faturamento emitido</div>
                    <div class="text-2xl font-semibold font-mono text-ok-800 mt-1">{{ $brl($a['valor']) }}</div>
                    <div class="text-xs mt-1">{!! $rotuloDelta($delta($a['valor'], $b['valor'])) !!}</div>
                </div>
                <div class="card p-4">
                    <div class="text-sm text-ink-600">Notas emitidas</div>
                    <div class="text-2xl font-semibold font-mono mt-1">{{ $f($a['emitidas']) }}</div>
                    <div class="text-xs mt-1">{!! $rotuloDelta($delta($a['emitidas'], $b['emitidas'])) !!}</div>
                </div>
                <div class="card p-4">
                    <div class="text-sm text-ink-600">Ticket médio</div>
                    <div class="text-2xl font-semibold font-mono mt-1">{{ $brl($a['ticket']) }}</div>
                    <div class="text-xs mt-1">{!! $rotuloDelta($delta($a['ticket'], $b['ticket'])) !!}</div>
                </div>
                <div class="card p-4">
                    <div class="text-sm text-ink-600">Taxa de aprovação</div>
                    <div class="text-2xl font-semibold font-mono mt-1 {{ $a['aprovacao'] !== null && $a['aprovacao'] < 90 ? 'text-warn-800' : '' }}">{{ $a['aprovacao'] === null ? '—' : number_format($a['aprovacao'], 1, ',', '.').'%' }}</div>
                    <div class="text-xs text-ink-600 mt-1">{{ $f($a['recusadas'] + $a['invalidas'] + $a['falhas']) }} com problema · {{ $f($a['canceladas']) }} {{ $a['canceladas'] == 1 ? 'cancelada' : 'canceladas' }}</div>
                </div>
                @unless ($semCreditos)
                <div class="card p-4">
                    <div class="text-sm text-ink-600">Créditos disponíveis</div>
                    <div class="text-2xl font-semibold font-mono mt-1 {{ $carteira->disponivel <= 0 ? 'text-warn-800' : '' }}">{{ $f($carteira->disponivel) }}</div>
                    <div class="text-xs text-ink-600 mt-1">{{ $f($carteira->reservado) }} reservados na fila</div>
                </div>
                @endunless
                <div class="card p-4">
                    <div class="text-sm text-ink-600">Em andamento agora</div>
                    <div class="text-2xl font-semibold font-mono mt-1">{{ $f($andamento) }}</div>
                    <div class="text-xs text-ink-600 mt-1">{{ $andamento ? 'Você não precisa fazer nada.' : 'Nada na fila.' }}</div>
                </div>
            </div>

            <div class="grid grid-cols-1 xl:grid-cols-3 gap-4 items-stretch">
                <section class="card p-4 sm:p-5 xl:col-span-2">
                    <div class="flex flex-wrap items-baseline justify-between gap-2 mb-3">
                        <h3 class="text-lg font-semibold">Faturamento {{ $painel['porMes'] ? 'por mês' : 'por dia' }}</h3>
                        <span class="text-xs text-ink-600">Valor das notas emitidas · pico {{ $brl(collect($painel['serie'])->max('valor')) }}</span>
                    </div>
                    @if ($a['emitidas'] === 0)
                        <p class="py-10 text-center text-ink-700">Nenhuma nota emitida neste período.</p>
                    @else
                        <div class="flex items-end gap-[3px] h-48 border-b border-linha" role="img" aria-label="Gráfico de barras do faturamento {{ $painel['porMes'] ? 'mensal' : 'diário' }} de {{ $periodo->rotulo() }}">
                            @foreach ($painel['serie'] as $s)
                                <div class="flex-1 min-w-0 h-full flex items-end group" title="{{ $s['cheio'] }}: {{ $brl($s['valor']) }} em {{ $f($s['qtd']) }} {{ $s['qtd'] == 1 ? 'nota' : 'notas' }}">
                                    <div class="w-full rounded-t bg-brand-500 group-hover:bg-brand-700 transition-colors" style="height: {{ $barra($s['valor'], $maxSerie) }}%"></div>
                                </div>
                            @endforeach
                        </div>
                        <div class="flex gap-[3px] mt-1.5 text-[11px] text-ink-600" aria-hidden="true">
                            @foreach ($painel['serie'] as $i => $s)
                                <div class="flex-1 min-w-0 text-center overflow-visible whitespace-nowrap">{{ $i % $passo === 0 ? $s['rotulo'] : '' }}</div>
                            @endforeach
                        </div>
                    @endif
                </section>

                <section class="card p-4 sm:p-5">
                    <h3 class="text-lg font-semibold">Saúde das emissões</h3>
                    <p class="text-xs text-ink-600 mb-3">Todas as notas do período, por situação.</p>
                    @foreach ($a['funil'] as $st => $qtd)
                        @continue($qtd === 0)
                        <div class="mb-2.5 last:mb-0">
                            <div class="flex justify-between text-sm"><span>{{ $statusRotulo[$st] ?? $st }}</span><span class="font-mono">{{ $f($qtd) }}</span></div>
                            <div class="h-2 mt-1 rounded-full bg-gray-100"><div class="h-2 rounded-full {{ $statusCor[$st] ?? 'bg-gray-400' }}" style="width: {{ round($qtd / $maxFunil * 100, 1) }}%"></div></div>
                        </div>
                    @endforeach
                    @if (array_sum($a['funil']) === 0)
                        <p class="py-6 text-center text-ink-700">Sem notas neste período.</p>
                    @endif
                </section>
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-3 gap-4 items-stretch">
                <section class="card p-4 sm:p-5">
                    <div class="flex items-baseline justify-between gap-2 mb-3">
                        <h3 class="text-lg font-semibold">Quem mais fatura</h3>
                        <span class="text-xs text-ink-600">{{ $f($painel['totalClientes']) }} {{ $painel['totalClientes'] == 1 ? 'cliente' : 'clientes' }}</span>
                    </div>
                    @forelse ($painel['clientes']->take(6) as $c)
                        @php $pct = $c->total / $totalValor * 100; @endphp
                        <div class="mb-2.5 last:mb-0">
                            <div class="flex justify-between gap-3 text-sm">
                                <span class="truncate">{{ $c->sem_tomador ? 'Sem destinatário informado' : $c->nome }}</span>
                                <span class="font-mono shrink-0">{{ $brl($c->total) }} <span class="text-ink-600 text-xs">({{ number_format($pct, 0, ',', '.') }}%)</span></span>
                            </div>
                            <div class="h-1.5 mt-1 rounded-full bg-gray-100"><div class="h-1.5 rounded-full bg-brand-500" style="width: {{ min(100, round($pct, 1)) }}%"></div></div>
                        </div>
                    @empty
                        <p class="py-8 text-center text-ink-700">Nenhuma nota emitida neste período.</p>
                    @endforelse
                </section>

                <section class="card p-4 sm:p-5">
                    <h3 class="text-lg font-semibold mb-3">Serviços mais emitidos</h3>
                    @forelse ($painel['servicos'] as $s)
                        @php $pct = $s->total / $totalValor * 100; @endphp
                        <div class="mb-2.5 last:mb-0">
                            <div class="flex justify-between gap-3 text-sm">
                                <span class="truncate font-mono">{{ $s->codigo_servico ?: 'Sem código' }} <span class="text-ink-600 text-xs font-sans">· {{ $f($s->qtd) }} {{ $s->qtd == 1 ? 'nota' : 'notas' }}</span></span>
                                <span class="font-mono shrink-0">{{ $brl($s->total) }} <span class="text-ink-600 text-xs">({{ number_format($pct, 0, ',', '.') }}%)</span></span>
                            </div>
                            <div class="h-1.5 mt-1 rounded-full bg-gray-100"><div class="h-1.5 rounded-full bg-info-500" style="width: {{ min(100, round($pct, 1)) }}%"></div></div>
                        </div>
                    @empty
                        <p class="py-8 text-center text-ink-700">Nenhuma nota emitida neste período.</p>
                    @endforelse
                </section>

                <section class="card p-4 sm:p-5">
                    <h3 class="text-lg font-semibold mb-3">De onde vêm as notas</h3>
                    @php $totQtdOrigem = max(1, $painel['planilha']['qtd'] + $painel['manual']['qtd'] + $painel['portal']['qtd']); @endphp
                    <div class="flex h-3 rounded-full overflow-hidden bg-gray-100" role="img" aria-label="{{ $painel['planilha']['qtd'] }} por planilha, {{ $painel['manual']['qtd'] }} emitidas na tela e {{ $painel['portal']['qtd'] }} do portal nacional">
                        <div class="bg-brand-600" style="width: {{ round($painel['planilha']['qtd'] / $totQtdOrigem * 100, 1) }}%"></div>
                        <div class="bg-info-500" style="width: {{ round($painel['manual']['qtd'] / $totQtdOrigem * 100, 1) }}%"></div>
                        <div class="bg-warn-600" style="width: {{ round($painel['portal']['qtd'] / $totQtdOrigem * 100, 1) }}%"></div>
                    </div>
                    <dl class="mt-3 space-y-2 text-sm">
                        <div class="flex justify-between gap-3"><dt><span class="inline-block w-2.5 h-2.5 rounded-sm bg-brand-600 me-2"></span>Importação de planilha</dt><dd class="font-mono">{{ $f($painel['planilha']['qtd']) }} · {{ $brl($painel['planilha']['valor']) }}</dd></div>
                        <div class="flex justify-between gap-3"><dt><span class="inline-block w-2.5 h-2.5 rounded-sm bg-info-500 me-2"></span>Emitidas na tela</dt><dd class="font-mono">{{ $f($painel['manual']['qtd']) }} · {{ $brl($painel['manual']['valor']) }}</dd></div>
                        <div class="flex justify-between gap-3"><dt><span class="inline-block w-2.5 h-2.5 rounded-sm bg-warn-600 me-2"></span>Portal nacional e outros sistemas</dt><dd class="font-mono">{{ $f($painel['portal']['qtd']) }} · {{ $brl($painel['portal']['valor']) }}</dd></div>
                        <div class="flex justify-between gap-3 pt-2 border-t border-gray-200"><dt>Sem destinatário informado</dt><dd class="font-mono">{{ $brl($painel['semDestinatario']) }}</dd></div>
                        <div class="flex justify-between gap-3"><dt>Valor cancelado</dt><dd class="font-mono {{ $a['canceladas'] ? 'text-perigo-700' : '' }}">{{ $brl($a['valorCanceladas']) }}</dd></div>
                        <div class="flex justify-between gap-3"><dt><a href="{{ route('notas.recebidas', ['de' => $periodo->inicio->toDateString(), 'ate' => $periodo->fim->toDateString()]) }}" class="link">Notas recebidas</a> <span class="text-xs text-ink-600">(fora do faturamento)</span></dt><dd class="font-mono">{{ $f($painel['recebidas']['qtd']) }} · {{ $brl($painel['recebidas']['valor']) }}</dd></div>
                    </dl>
                </section>
            </div>
        </section>

        <div class="grid grid-cols-1 xl:grid-cols-3 gap-4 items-start">

            <section class="card min-w-0 pt-4 pb-1 {{ $atencao > 0 ? 'xl:col-span-2' : 'xl:col-span-3' }}">
                <div class="flex items-center justify-between px-5 sm:px-6 pb-3">
                    <h2 class="text-lg font-semibold">Últimas importações</h2>
                    <a href="{{ route('importacoes.index') }}" class="link text-sm">Ver todas</a>
                </div>
                @forelse ($recentes as $i)
                    @php $r = $resumos[$i->id] ?? array_fill_keys(array_map(fn ($s) => $s->value, \App\Enums\StatusNota::cases()), 0); [$sit, $selo] = $i->situacao($r); @endphp
                    <x-lote-linha :importacao="$i" :resumo="$r" :situacao="$sit" :selo="$selo" />
                @empty
                    <div class="px-6 py-10 text-center border-t border-gray-200">
                        <p class="text-ink-700">Você ainda não importou nenhuma planilha.</p>
                        @if ($temEmitente)<a href="{{ route('importacoes.criar') }}" class="btn btn-primary mt-4">Importar a primeira planilha</a>@endif
                    </div>
                @endforelse
            </section>

            @if ($atencao > 0)
                <section class="card min-w-0 p-4 sm:p-5">
                    <h2 class="text-lg font-semibold">Precisa de você</h2>
                    <p class="text-[13px] text-ink-600 mb-4">Agrupado por causa. Uma ação resolve o grupo todo.</p>
                    <div class="space-y-3">
                        @if ($recusadas)
                            <div class="border border-gray-200 rounded-lg p-3.5">
                                <div class="flex justify-between gap-2"><b>{{ $recusadas }} recusadas pela prefeitura</b><span class="pill bg-warn-100 text-warn-800">{{ $recusadas }}</span></div>
                                <p class="text-[13px] text-ink-700 mt-1 mb-2.5 leading-snug">A prefeitura não aceitou algum dado. Mostramos qual e como corrigir.</p>
                                <a href="{{ route('pendencias', ['grupo' => 'recusadas']) }}" class="btn btn-sm">Ver e corrigir</a>
                            </div>
                        @endif
                        @if ($invalidas)
                            <div class="border border-gray-200 rounded-lg p-3.5">
                                <div class="flex justify-between gap-2"><b>{{ $invalidas }} {{ $invalidas === 1 ? 'linha com dado inválido' : 'linhas com dado inválido' }}</b><span class="pill bg-warn-100 text-warn-800">{{ $invalidas }}</span></div>
                                <p class="text-[13px] text-ink-700 mt-1 mb-2.5 leading-snug">CPF/CNPJ, valor ou data com problema. Dá para corrigir na tela.</p>
                                <a href="{{ route('pendencias', ['grupo' => 'invalidas']) }}" class="btn btn-sm">Corrigir linhas</a>
                            </div>
                        @endif
                        @if ($falhas)
                            <div class="border border-gray-200 rounded-lg p-3.5">
                                <div class="flex justify-between gap-2"><b>{{ $falhas }} não {{ $falhas === 1 ? 'saiu' : 'saíram' }} por instabilidade</b><span class="pill bg-warn-100 text-warn-800">{{ $falhas }}</span></div>
                                <p class="text-[13px] text-ink-700 mt-1 mb-2.5 leading-snug">A prefeitura não respondeu. Seus dados estão certos.</p>
                                <a href="{{ route('pendencias', ['grupo' => 'instabilidade']) }}" class="btn btn-primary btn-sm">Ver e reenviar</a>
                            </div>
                        @endif
                    </div>
                </section>
            @endif
        </div>
    </div>
</x-app-layout>
