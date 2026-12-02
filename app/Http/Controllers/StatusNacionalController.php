<?php

namespace App\Http\Controllers;

use App\Models\StatusServicoCheck;
use App\Support\Tenancy\EmitenteAtual;

/** Tela própria da situação do Emissor Nacional (SEFIN/ADN): estado atual, últimas 24 horas e últimas verificações. */
class StatusNacionalController extends Controller
{
    public function __invoke()
    {
        $this->authorize('consultar');

        $ambiente = (int) app(EmitenteAtual::class)->emitente()?->ambiente ?: 2;

        return view('status-nacional', [
            'ambiente'   => $ambiente,
            'verificacoes' => StatusServicoCheck::where('ambiente', $ambiente)->orderByDesc('verificado_em')->limit(24)->get(),
        ]);
    }
}
