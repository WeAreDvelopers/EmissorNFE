<x-app-layout titulo="Notas">
    @php $f = fn ($n) => number_format($n, 0, ',', '.'); @endphp

    <div class="max-w-[1160px] mx-auto px-4 sm:px-8 py-8 space-y-6">
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <h1 class="text-3xl font-semibold">Notas</h1>
                <p class="mt-1 text-[15px] text-ink-700">Todas as notas enviadas, de todas as importações. Busque por cliente, número da NFS-e ou chave.@if ($sincronizadoEm) <span class="text-ink-600">Notas do portal nacional atualizadas em {{ \Illuminate\Support\Carbon::parse($sincronizadoEm)->timezone('America/Sao_Paulo')->format('d/m H:i') }}.</span>@endif</p>
            </div>
            <div class="flex flex-wrap gap-2">
                <a href="{{ route('notas.recebidas') }}" class="btn">Notas recebidas @if ($qtdRecebidas)<span class="text-xs text-ink-600">({{ number_format($qtdRecebidas, 0, ',', '.') }})</span>@endif</a>
                <a href="{{ route('importacoes.index') }}" class="btn">Importações</a>
                <a href="{{ route('inicio') }}" class="btn">Painel do mês</a>
            </div>
        </div>

        <x-status-nacional compacto />

        @php $temFiltro = collect($filtros)->filter(fn ($v) => filled($v) && $v !== 'todas')->isNotEmpty(); @endphp
        <form method="GET" class="card p-4 sm:p-5 space-y-4">
            {{-- Linha 1: o que procurar. Linha 2: onde e quando. Os botões ficam sempre dentro do cartão. --}}
            <div class="grid grid-cols-1 md:grid-cols-[minmax(0,1fr)_200px_240px] gap-4">
                <div>
                    <label for="q" class="campo-rotulo">Buscar</label>
                    <input id="q" name="q" x-mascara="busca" value="{{ $filtros['q'] ?? '' }}" placeholder="Cliente, CNPJ/CPF, nº da NFS-e ou chave" class="campo-entrada" autocomplete="off">
                </div>
                <div>
                    <label for="grupo" class="campo-rotulo">Situação</label>
                    <select id="grupo" name="grupo" class="campo-entrada">@foreach ($grupos as $v => $r)<option value="{{ $v }}" @selected(($filtros['grupo'] ?? 'todas') === $v)>{{ $r }}</option>@endforeach</select>
                </div>
                <div>
                    <label for="origem" class="campo-rotulo">Origem</label>
                    <select id="origem" name="origem" class="campo-entrada"><option value="">Todas</option>@foreach ($origens as $v => $r)<option value="{{ $v }}" @selected(($filtros['origem'] ?? '') === $v)>{{ $r }}</option>@endforeach</select>
                </div>
            </div>
            <div class="flex flex-wrap items-end gap-4">
                <div class="w-[calc(50%-8px)] sm:w-[178px]">
                    <label for="de" class="campo-rotulo">Competência de</label>
                    <input id="de" name="de" type="date" value="{{ $filtros['de'] ?? '' }}" class="campo-entrada">
                </div>
                <div class="w-[calc(50%-8px)] sm:w-[178px]">
                    <label for="ate" class="campo-rotulo">até</label>
                    <input id="ate" name="ate" type="date" value="{{ $filtros['ate'] ?? '' }}" class="campo-entrada">
                </div>
                <div class="flex items-center gap-3 sm:ms-auto">
                    @if ($temFiltro)<a href="{{ route('notas.index') }}" class="text-sm text-ink-700 hover:underline">Limpar filtros</a>@endif
                    <button class="btn btn-primary">Filtrar</button>
                </div>
            </div>
        </form>

        <div class="card pt-1 overflow-hidden">
            <div class="px-5 sm:px-6 py-3 text-sm text-ink-700 flex flex-wrap justify-between gap-2">
                <span>{{ $f($notas->total()) }} {{ $notas->total() === 1 ? 'nota' : 'notas' }}</span>
                {{-- Pendentes = na fila, aguardando crédito ou com erro (ainda não emitidas) --}}
                <span title="Pendentes: notas na fila, aguardando crédito ou com erro">Notas nesse filtro: Emitidas <b class="font-mono text-ink-900">R$ {{ number_format($totalEmitidas, 2, ',', '.') }}</b> | Pendentes <b class="font-mono text-ink-900">R$ {{ number_format($totalPendentes, 2, ',', '.') }}</b></span>
            </div>
            {{-- Cabeçalho com ordenação: clique para ordenar, clique de novo para inverter --}}
            <div class="hidden sm:grid px-5 sm:px-6 py-2 grid-cols-[minmax(0,1.5fr)_minmax(0,1fr)_104px_150px_80px_112px] gap-x-4 text-xs uppercase tracking-wide border-y border-linha bg-chao/60">
                <x-ordenavel col="cliente" :ordem="$ordem" :dir="$dir">Cliente</x-ordenavel>
                <x-ordenavel col="competencia" :ordem="$ordem" :dir="$dir">Competência</x-ordenavel>
                <x-ordenavel col="valor" :ordem="$ordem" :dir="$dir" class="justify-self-end">Valor</x-ordenavel>
                <x-ordenavel col="situacao" :ordem="$ordem" :dir="$dir">Situação</x-ordenavel>
                <x-ordenavel col="nfse" :ordem="$ordem" :dir="$dir" class="justify-self-end">NFS-e nº</x-ordenavel>
                <span class="sr-only">Ações</span>
            </div>
            @forelse ($notas as $n)
                <div class="tabela-linha px-5 sm:px-6 py-3.5 grid grid-cols-1 sm:grid-cols-[minmax(0,1.5fr)_minmax(0,1fr)_104px_150px_80px_112px] gap-x-4 gap-y-1.5 items-center text-sm">
                    <div class="min-w-0">
                        <div class="font-medium truncate">{{ $n->tomador_rotulo }}</div>
                        <div class="text-xs text-ink-600 truncate">@if ($n->sem_tomador)Sem dados cadastrais.@else<span class="font-mono">{{ \App\Support\Documento::formatar($n->tomador_documento) }}</span> · {{ $n->emitente?->razao_social }}@endif</div>
                    </div>
                    <div class="text-xs text-ink-600">
                        {{ $n->data_competencia?->format('d/m/Y') }}
                        @if ($n->origem === 'portal')<div><span class="pill bg-info-100 text-info-800 !text-[11px] !py-0" title="Nota emitida fora deste sistema (portal nacional ou outro emissor) e trazida do ADN">Portal nacional</span></div>@endif
                        @if ($n->importacao)<div><a href="{{ route('importacoes.show', $n->importacao) }}" class="link text-xs">{{ \Illuminate\Support\Str::limit($n->importacao->arquivo_nome, 26) }}</a></div>@endif
                    </div>
                    <div class="font-mono sm:text-right">R$ {{ number_format($n->valor, 2, ',', '.') }}</div>
                    <div>
                        @php $dica = $n->status->grupo() === 'atencao' ? \App\Support\ExplicacaoErro::para($n) : null; @endphp
                        <x-selo-situacao :nota="$n" :dica="$dica" />
                        @if ($dica)<div class="text-xs text-warn-900 mt-1 leading-snug">{{ \Illuminate\Support\Str::limit($dica['o_que_aconteceu'], 90) }}</div>@endif
                        @if ($n->status === \App\Enums\StatusNota::Substituida)<div class="text-xs text-ink-600 mt-0.5">Substituída @if ($n->substituidaPor)pela nº {{ $n->substituidaPor->numero_nfse ?: '…' }}@endif</div>@endif
                        @if ($n->substitui_nota_id && $n->status === \App\Enums\StatusNota::Emitida)<div class="text-xs text-info-800 mt-0.5">Substitui a nº {{ $n->substitui?->numero_nfse }}</div>@endif
                        @if ($n->status === \App\Enums\StatusNota::Cancelada)<div class="text-xs text-ink-600 mt-0.5">Cancelada em {{ $n->cancelada_em?->timezone('America/Sao_Paulo')->format('d/m/Y') }}</div>@endif
                    </div>
                    <div class="sm:text-right">
                        @if (in_array($n->status, [\App\Enums\StatusNota::Emitida, \App\Enums\StatusNota::Cancelada, \App\Enums\StatusNota::Substituida], true) && $n->numero_nfse)<span class="sm:hidden text-ink-600">NFS-e nº </span><b class="font-mono">{{ $n->numero_nfse }}</b>@endif
                    </div>
                    <div class="sm:text-right">
                        @if (in_array($n->status, [\App\Enums\StatusNota::Emitida, \App\Enums\StatusNota::Cancelada, \App\Enums\StatusNota::Substituida], true) && $n->xml_nfse)
                            <x-nota-documentos :nota="$n" />
                        @endif
                        @if (in_array($n->status, [\App\Enums\StatusNota::Falhou, \App\Enums\StatusNota::Enviando, \App\Enums\StatusNota::Pendente], true) && $n->numero_dps)
                            @can('emitir')
                                <form method="POST" action="{{ route('notas.conciliar', $n) }}" class="inline-block">@csrf<button class="btn-acao" title="Pergunta à SEFIN se esta nota já foi autorizada">Conferir</button></form>
                            @endcan
                        @endif
                        @if ($n->status->grupo() === 'atencao')
                            {{-- Nota de importação abre no lote; nota emitida à mão (sem lote) abre no painel "Precisa de você" --}}
                            <a href="{{ $n->importacao ? route('importacoes.show', [$n->importacao, 'filtro' => 'atencao', 'nota' => $n->id]) : route('pendencias', ['nota' => $n->id]) }}" class="block font-semibold text-brand-600 no-underline hover:underline" title="Ver o erro e corrigir a nota">{{ $n->status === \App\Enums\StatusNota::Falhou ? 'Ver erro, editar ou reenviar →' : 'Ver erro e corrigir →' }}</a>
                        @endif
                        @can('emitir')
                            @if ($n->podeExcluir())
                                <form method="POST" action="{{ route('notas.excluir', $n) }}" x-data="{ c: false }" class="mt-1">
                                    @csrf @method('DELETE')
                                    <button type="button" x-show="!c" @click="c = true" class="btn-excluir" title="Tirar esta nota da lista (ela nunca foi emitida)">Excluir</button>
                                    <span x-show="c" x-cloak class="inline-flex items-center gap-1.5">
                                        <button class="btn-excluir confirmando">Excluir mesmo?</button>
                                        <button type="button" @click="c = false" class="btn-acao">Não</button>
                                    </span>
                                </form>
                            @endif
                        @endcan
                    </div>
                </div>
            @empty
                <div class="tabela-linha px-6 py-10 text-center text-ink-700">Nenhuma nota encontrada com esses filtros.</div>
            @endforelse
            <div class="px-5 sm:px-6 py-3.5 tabela-linha">{{ $notas->links() }}</div>
        </div>
    </div>
    @if ($emAndamento)
        {{-- Há notas na fila: atualiza sozinho (sem perder filtro nem ordenação) até todas saírem --}}
        <script>setTimeout(() => { if (!document.querySelector('input:focus, select:focus')) location.reload(); }, 6000);</script>
    @endif
</x-app-layout>
