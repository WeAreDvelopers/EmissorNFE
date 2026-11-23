<?php

namespace App\Http\Middleware;

use App\Support\Tenancy\EmitenteAtual;
use Closure;
use Illuminate\Http\Request;

/**
 * Sem empresa ativa o filtro por emitente some (trait PertenceAoEmitente). As telas que gravam por empresa,
 * como as de tomadores, só abrem com uma empresa escolhida.
 */
class ExigirEmpresaAtiva
{
    public function handle(Request $request, Closure $next)
    {
        if (! app(EmitenteAtual::class)->id()) {
            return redirect()->route('emitentes.index')->withErrors(['empresa' => 'Cadastre ou ative uma empresa para gerenciar os tomadores (clientes).']);
        }

        return $next($request);
    }
}
