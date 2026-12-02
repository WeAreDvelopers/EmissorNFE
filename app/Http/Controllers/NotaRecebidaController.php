<?php

namespace App\Http\Controllers;

use App\Models\NfseRecebida;
use App\Support\Tenancy\EmitenteAtual;
use Illuminate\Http\Request;

/** NFS-e em que a empresa ativa é a tomadora (vindas do ADN). Ficam à parte: não entram no faturamento. */
class NotaRecebidaController extends Controller
{
    public function index(Request $request)
    {
        $this->authorize('consultar');

        $consulta = fn () => NfseRecebida::query()->doAmbiente(app(EmitenteAtual::class)->emitente()?->ambiente)
            ->when(filled($q = trim((string) $request->query('q'))), function ($w) use ($q) {
                $d = preg_replace('/\D/', '', $q);
                $w->where(fn ($x) => $x->where('prestador_nome', 'like', "%{$q}%")->orWhere('numero_nfse', $q)
                    ->when($d !== '', fn ($y) => $y->orWhere('prestador_documento', 'like', "%{$d}%")->orWhere('numero_nfse', $d)->orWhere('chave_acesso', 'like', "%{$d}%")));
            })
            ->when($request->filled('de'), fn ($w) => $w->whereDate('data_competencia', '>=', $request->query('de')))
            ->when($request->filled('ate'), fn ($w) => $w->whereDate('data_competencia', '<=', $request->query('ate')));

        return view('notas.recebidas', [
            'notas'   => $consulta()->with('emitente')->orderByDesc('data_competencia')->orderByDesc('id')->paginate(30)->withQueryString(),
            'total'   => (float) $consulta()->where('status', 'ativa')->sum('valor'),
            'filtros' => $request->only(['q', 'de', 'ate']),
        ]);
    }
}
