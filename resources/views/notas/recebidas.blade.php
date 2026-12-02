<x-app-layout titulo="Notas recebidas">
    @php $f = fn ($n) => number_format($n, 0, ',', '.'); @endphp
    <div class="max-w-[1680px] mx-auto px-4 sm:px-6 lg:px-8 py-6 space-y-5">
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <h1 class="text-2xl font-semibold">Notas recebidas</h1>
                <p class="text-[15px] text-ink-700">NFS-e em que a sua empresa é a tomadora, trazidas do Ambiente Nacional. Não entram no faturamento.</p>
            </div>
            <a href="{{ route('notas.index') }}" class="btn">Voltar para Notas</a>
        </div>

        <form method="GET" class="card p-4 flex flex-wrap gap-x-4 gap-y-3 items-end">
            <div class="grow min-w-[240px]">
                <label for="q" class="campo-rotulo">Buscar</label>
                <input id="q" name="q" x-mascara="busca" value="{{ $filtros['q'] ?? '' }}" placeholder="Prestador, CNPJ/CPF, nº da NFS-e ou chave" class="campo-entrada" autocomplete="off">
            </div>
            <div><label for="de" class="campo-rotulo">Competência de</label><input id="de" name="de" type="date" value="{{ $filtros['de'] ?? '' }}" class="campo-entrada"></div>
            <div><label for="ate" class="campo-rotulo">até</label><input id="ate" name="ate" type="date" value="{{ $filtros['ate'] ?? '' }}" class="campo-entrada"></div>
            <button class="btn btn-primary">Filtrar</button>
        </form>

        <div class="card pt-1 overflow-hidden">
            <div class="px-5 sm:px-6 py-3 text-sm text-ink-700 flex flex-wrap justify-between gap-2">
                <span>{{ $f($notas->total()) }} {{ $notas->total() === 1 ? 'nota' : 'notas' }}</span>
                <span>Total no filtro (sem canceladas): <b class="font-mono text-ink-900">R$ {{ number_format($total, 2, ',', '.') }}</b></span>
            </div>
            <div class="hidden sm:grid px-5 sm:px-6 py-2 grid-cols-[minmax(0,1.6fr)_110px_120px_110px_minmax(0,1fr)] gap-x-4 text-xs uppercase tracking-wide text-ink-600 border-y border-linha bg-chao/60">
                <span>Prestador</span><span>Competência</span><span class="text-right">Valor</span><span>Situação</span><span class="text-right">NFS-e nº</span>
            </div>
            @forelse ($notas as $n)
                <div class="tabela-linha px-5 sm:px-6 py-3.5 grid grid-cols-1 sm:grid-cols-[minmax(0,1.6fr)_110px_120px_110px_minmax(0,1fr)] gap-x-4 gap-y-1 items-center text-sm">
                    <div class="min-w-0">
                        <div class="font-medium truncate">{{ $n->prestador_nome ?: 'Prestador sem nome' }}</div>
                        <div class="text-xs text-ink-600"><span class="font-mono">{{ \App\Support\Documento::formatar($n->prestador_documento) }}</span> · {{ \Illuminate\Support\Str::limit($n->descricao, 60) }}</div>
                    </div>
                    <div class="text-xs text-ink-600">{{ $n->data_competencia?->format('d/m/Y') }}</div>
                    <div class="font-mono sm:text-right">R$ {{ number_format($n->valor, 2, ',', '.') }}</div>
                    <div>@if ($n->status === 'cancelada')<span class="pill bg-perigo-600 text-white">Cancelada</span>@else<span class="pill bg-ok-100 text-ok-800">Recebida</span>@endif</div>
                    <div class="sm:text-right text-[13px]">nº <b class="font-mono">{{ $n->numero_nfse ?: '—' }}</b><div class="text-xs text-ink-600">série {{ $n->serie ?: '—' }}</div></div>
                </div>
            @empty
                <div class="tabela-linha px-6 py-10 text-center text-ink-700">Nenhuma nota recebida encontrada. Elas chegam pela sincronização com o Ambiente Nacional.</div>
            @endforelse
            <div class="px-5 sm:px-6 py-3.5 tabela-linha">{{ $notas->links() }}</div>
        </div>
    </div>
</x-app-layout>
