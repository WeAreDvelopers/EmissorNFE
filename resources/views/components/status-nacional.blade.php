@php
    $e = $s['estado'];
    $cor = ['operando' => ['bg-ok-100', 'text-ok-800', 'bg-ok-800'], 'instavel' => ['bg-amber-100', 'text-amber-900', 'bg-amber-500'], 'fora' => ['bg-perigo-50', 'text-perigo-700', 'bg-perigo-600'], 'sem_dados' => ['bg-gray-100', 'text-ink-700', 'bg-gray-400']][$e];
    $bloco = ['operando' => 'bg-ok-800', 'instavel' => 'bg-amber-500', 'fora' => 'bg-perigo-600', 'sem_dados' => 'bg-gray-200'];
    $quando = $s['verificado_em']?->timezone('America/Sao_Paulo')->format('H:i');
@endphp
@if ($compacto)
    @if (in_array($e, ['instavel', 'fora'], true))
        <div role="status" class="rounded-xl border px-4 py-3 text-sm {{ $cor[0] }} {{ $cor[1] }}">
            <b>Emissor Nacional {{ mb_strtolower($s['titulo']) }}.</b> {{ $s['detalhe'] }}
            <a href="{{ route('inicio') }}#situacao-nacional" class="underline ms-1">Ver situação</a>
        </div>
    @endif
@else
    <section id="situacao-nacional" class="card p-5 sm:p-6" aria-labelledby="titulo-situacao-nacional">
        <div class="flex flex-wrap items-start justify-between gap-x-6 gap-y-3">
            <div class="flex items-start gap-3 min-w-0">
                <span class="mt-1.5 inline-block h-3 w-3 shrink-0 rounded-full {{ $cor[2] }}" aria-hidden="true"></span>
                <div class="min-w-0">
                    <div class="text-[13px] text-ink-600" id="titulo-situacao-nacional">Situação do Emissor Nacional</div>
                    <div class="text-lg font-semibold {{ $cor[1] }}">{{ $s['titulo'] }}</div>
                    <p class="mt-0.5 text-sm text-ink-700 max-w-[62ch]">{{ $s['detalhe'] }}</p>
                </div>
            </div>
            <div class="text-sm text-ink-700 sm:text-right">
                @if ($quando)
                    <div>Verificado às <b>{{ $quando }}</b>@if ($s['ms'] !== null) · resposta em <b>{{ number_format($s['ms'], 0, ',', '.') }} ms</b>@endif</div>
                    <div class="text-[13px] text-ink-600">Consulta de notas (ADN): {{ $s['adn_ok'] === null ? '—' : ($s['adn_ok'] ? 'respondendo' : 'com problema') }}</div>
                @endif
                @if ($s['tentativas'] >= 1)
                    <div class="text-[13px] text-ink-600">Na última hora: {{ $s['tentativas'] - $s['falhas'] }} emitidas · {{ $s['falhas'] }} com instabilidade</div>
                @endif
            </div>
        </div>
        <div class="mt-4">
            <div class="flex gap-[3px]" role="img" aria-label="Situação nas últimas 24 horas, um bloco a cada 30 minutos">
                @foreach ($s['historico'] as $b)
                    <span class="h-6 flex-1 rounded-[3px] {{ $bloco[$b['estado']] }}" title="{{ $b['hora'] }} · {{ ['operando' => 'operando', 'instavel' => 'instável', 'fora' => 'fora do ar', 'sem_dados' => 'sem verificação'][$b['estado']] }}"></span>
                @endforeach
            </div>
            <div class="mt-1 flex justify-between text-xs text-ink-600"><span>24 horas atrás</span><span>agora</span></div>
        </div>
        <p class="mt-3 text-xs text-ink-600">Medido por nós a cada 5 minutos, com o certificado da plataforma. Segunda opinião: <a class="underline" href="https://downdetector.com.br/fora-do-ar/nfse/" target="_blank" rel="noopener">DownDetector</a>.</p>
    </section>
@endif
