<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/** Período (por data de competência) escolhido no painel e no CSV: de/ate, ou ?mes=AAAA-MM; padrão = mês atual. */
class PeriodoRelatorio
{
    public const MAX_DIAS = 366;

    public function __construct(public readonly Carbon $inicio, public readonly Carbon $fim) {}

    public static function daRequisicao(Request $request): self
    {
        $de = self::data($request->query('de'));
        $ate = self::data($request->query('ate'));

        if ($de && $ate) {
            if ($ate->lt($de)) {
                [$de, $ate] = [$ate, $de];
            }
            if ($de->diffInDays($ate) + 1 > self::MAX_DIAS) {
                $de = $ate->copy()->subDays(self::MAX_DIAS - 1);
            }

            return new self($de, $ate);
        }

        $mes = (string) $request->query('mes');
        if (preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $mes)) {
            $d = Carbon::createFromFormat('Y-m-d', $mes.'-01')->startOfMonth();

            return new self($d, $d->copy()->endOfMonth()->startOfDay());
        }

        return self::mesAtual();
    }

    public static function mesAtual(): self
    {
        return new self(now()->startOfMonth()->startOfDay(), now()->endOfMonth()->startOfDay());
    }

    public function dias(): int
    {
        return (int) $this->inicio->diffInDays($this->fim) + 1;
    }

    /** Período imediatamente anterior, com o mesmo número de dias (para comparar). */
    public function anterior(): self
    {
        $fim = $this->inicio->copy()->subDay();

        return new self($fim->copy()->subDays($this->dias() - 1), $fim);
    }

    public function rotulo(): string
    {
        if ($this->inicio->isSameDay($this->inicio->copy()->startOfMonth()) && $this->fim->isSameDay($this->inicio->copy()->endOfMonth())) {
            return $this->inicio->translatedFormat('F \d\e Y');
        }

        return $this->inicio->format('d/m/Y').' a '.$this->fim->format('d/m/Y');
    }

    /** Atalhos de período para os botões do filtro: [rótulo => [de, ate]]. */
    public static function atalhos(): array
    {
        $hoje = now()->startOfDay();

        return [
            'Este mês'        => [$hoje->copy()->startOfMonth(), $hoje->copy()->endOfMonth()->startOfDay()],
            'Mês passado'     => [$hoje->copy()->subMonthNoOverflow()->startOfMonth(), $hoje->copy()->subMonthNoOverflow()->endOfMonth()->startOfDay()],
            'Últimos 3 meses' => [$hoje->copy()->subMonthsNoOverflow(2)->startOfMonth(), $hoje->copy()->endOfMonth()->startOfDay()],
            'Este ano'        => [$hoje->copy()->startOfYear(), $hoje->copy()->endOfYear()->startOfDay()],
        ];
    }

    private static function data(mixed $v): ?Carbon
    {
        if (! is_string($v) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $v)) {
            return null;
        }
        try {
            $d = Carbon::createFromFormat('!Y-m-d', $v);
        } catch (\Throwable) {
            return null;
        }

        return $d && $d->format('Y-m-d') === $v ? $d : null;
    }
}
