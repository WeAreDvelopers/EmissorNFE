<?php

namespace App\View\Components;

use App\Services\Nfse\MonitorServicoNacional;
use App\Support\Tenancy\EmitenteAtual;
use Illuminate\View\Component;

/** Situação do Emissor Nacional (SEFIN/ADN) para o ambiente da empresa ativa. Compacto: só uma faixa de aviso, e só quando algo está errado. */
class StatusNacional extends Component
{
    public array $s;

    public function __construct(public bool $compacto = false)
    {
        $ambiente = (int) app(EmitenteAtual::class)->emitente()?->ambiente ?: 2;
        $this->s = app(MonitorServicoNacional::class)->situacao($ambiente);
    }

    public function render()
    {
        return view('components.status-nacional');
    }
}
