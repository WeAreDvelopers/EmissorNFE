<x-app-layout titulo="Status do Emissor">
    <div class="max-w-[1160px] mx-auto px-4 sm:px-8 py-8 space-y-6">
        <div class="space-y-1">
            <h1 class="text-3xl font-semibold">Status do Emissor Nacional</h1>
            <p class="text-[15px] text-ink-700">Se a SEFIN (emissão) e o ADN (consulta de notas) estão respondendo agora, e como foram as últimas 24 horas. {{ $ambiente === 1 ? 'Ambiente de produção.' : 'Ambiente de homologação (teste).' }}</p>
        </div>

        <x-status-nacional />

        <section class="card overflow-hidden" aria-labelledby="titulo-verificacoes">
            <h2 id="titulo-verificacoes" class="px-5 sm:px-6 pt-4 pb-2 text-lg font-semibold">Últimas verificações</h2>
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead><tr class="text-left text-[12px] uppercase tracking-wide text-ink-600">
                        <th class="px-5 sm:px-6 py-2 font-medium">Quando</th><th class="px-3 py-2 font-medium">Serviço</th><th class="px-3 py-2 font-medium">Resultado</th><th class="px-3 py-2 font-medium text-right">Resposta</th>
                    </tr></thead>
                    <tbody>
                        @forelse ($verificacoes as $v)
                            <tr class="tabela-linha border-t border-gray-100">
                                <td class="px-5 sm:px-6 py-2 font-mono text-[13px]">{{ $v->verificado_em->timezone('America/Sao_Paulo')->format('d/m H:i') }}</td>
                                <td class="px-3 py-2">{{ $v->servico === 'sefin' ? 'SEFIN (emissão)' : 'ADN (consulta de notas)' }}</td>
                                <td class="px-3 py-2">@if ($v->ok)<span class="text-ok-800">Respondendo</span>@else<span class="text-perigo-700">Sem resposta{{ $v->http ? ' (HTTP '.$v->http.')' : '' }}</span>@endif</td>
                                <td class="px-3 py-2 text-right font-mono text-[13px]">{{ $v->ms !== null ? number_format($v->ms, 0, ',', '.').' ms' : '—' }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="px-5 sm:px-6 py-8 text-center text-ink-700">Ainda não há verificações. A primeira roda em até 5 minutos.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    </div>
</x-app-layout>
