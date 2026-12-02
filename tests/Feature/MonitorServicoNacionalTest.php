<?php

namespace Tests\Feature;

use App\Enums\Papel;
use App\Models\Conta;
use App\Models\Emitente;
use App\Models\Revenda;
use App\Models\StatusServicoCheck;
use App\Models\User;
use App\Services\Nfse\MonitorServicoNacional;
use App\Support\Tenancy\ContaAtual;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Monitor próprio do Emissor Nacional: estado a partir das sondagens e do que aparece na tela. */
class MonitorServicoNacionalTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
        $conta = Conta::create(['revenda_id' => Revenda::first()->id, 'nome' => 'Moneycar', 'documento' => '11222333000181', 'email_financeiro' => 'f@x.com']);
        $conta->usuarios()->attach($this->user->id, ['papel' => Papel::Dono->value]);
        $this->user->forceFill(['conta_atual_id' => $conta->id])->save();
        app(ContaAtual::class)->como($conta->id, fn () => Emitente::create([
            'cnpj' => '19534920000118', 'razao_social' => 'Moneycar Ltda', 'codigo_municipio' => '3550308',
            'op_simples_nacional' => 3, 'regime_apuracao_sn' => 1, 'regime_especial' => 0, 'aliquota_simples' => 6, 'serie_dps' => '00001', 'ambiente' => 2,
        ]));
    }

    private function check(bool $ok, ?int $ms = 300, string $servico = 'sefin', int $minutosAtras = 1): void
    {
        StatusServicoCheck::create(['ambiente' => 2, 'servico' => $servico, 'ok' => $ok, 'http' => $ok ? 404 : 503, 'ms' => $ms, 'verificado_em' => now()->subMinutes($minutosAtras)]);
    }

    public function test_sem_sondagem_aguarda_a_primeira_verificacao(): void
    {
        $this->assertSame('sem_dados', app(MonitorServicoNacional::class)->situacao(2)['estado']);
        $this->actingAs($this->user)->get(route('status.nacional'))->assertOk()->assertSee('Situação do Emissor Nacional')->assertSee('Aguardando a primeira verificação');
        $this->actingAs($this->user)->get(route('inicio'))->assertOk()->assertDontSee('Situação do Emissor Nacional');
    }

    public function test_respondendo_rapido_esta_operando_e_o_historico_tem_48_blocos(): void
    {
        $this->check(true, 320);
        $this->check(true, 150, 'adn');
        $s = app(MonitorServicoNacional::class)->situacao(2);

        $this->assertSame('operando', $s['estado']);
        $this->assertCount(48, $s['historico']);
        $this->actingAs($this->user)->get(route('status.nacional'))->assertSee('Operando normalmente')->assertSee('320 ms')->assertSee('SEFIN (emissão)');
        $this->actingAs($this->user)->get(route('notas.manual'))->assertDontSee('Emissor Nacional instável');
    }

    public function test_resposta_lenta_ou_uma_falha_deixa_instavel(): void
    {
        $this->check(true, 6000);
        $this->assertSame('instavel', app(MonitorServicoNacional::class)->situacao(2)['estado']);
    }

    public function test_duas_falhas_seguidas_e_fora_do_ar_e_a_faixa_aparece_na_nota_rapida_e_em_notas(): void
    {
        $this->check(false, null, 'sefin', 6);
        $this->check(false, null, 'sefin', 1);

        $this->assertSame('fora', app(MonitorServicoNacional::class)->situacao(2)['estado']);
        $this->actingAs($this->user)->get(route('notas.manual'))->assertSee('Emissor Nacional fora do ar')->assertSee('ficam na fila');
        $this->actingAs($this->user)->get(route('notas.index'))->assertSee('Emissor Nacional fora do ar');
    }

    public function test_volta_a_operar_depois_de_uma_sondagem_boa(): void
    {
        $this->check(false, null, 'sefin', 6);
        $this->check(true, 200, 'sefin', 1);

        $this->assertSame('operando', app(MonitorServicoNacional::class)->situacao(2)['estado']);
    }

    public function test_sondar_sem_empresa_com_certificado_nao_faz_nada(): void
    {
        $this->assertSame(0, app(MonitorServicoNacional::class)->sondar(2));
        $this->artisan('nfse:monitorar')->assertSuccessful();
    }

    public function test_historico_com_mais_de_30_dias_e_apagado(): void
    {
        $this->check(true, 100, 'sefin', 60 * 24 * 31);
        $this->check(true, 100, 'sefin', 1);

        $this->assertSame(1, app(MonitorServicoNacional::class)->limpar());
        $this->assertSame(1, StatusServicoCheck::count());
    }
}
