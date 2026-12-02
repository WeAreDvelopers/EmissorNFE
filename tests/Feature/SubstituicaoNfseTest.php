<?php

namespace Tests\Feature;

use App\Enums\Papel;
use App\Enums\StatusNota;
use App\Jobs\EmitirNfseJob;
use App\Models\Conta;
use App\Models\Emitente;
use App\Models\NotaFiscal;
use App\Models\Revenda;
use App\Models\User;
use App\Services\Nfse\DpsBuilder;
use App\Services\Nfse\FinalizadorNota;
use App\Services\Nfse\ValidadorXsd;
use App\Support\Tenancy\ContaAtual;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/** Substituição de NFS-e: DPS com o grupo subst, tela pré-preenchida e original marcada como substituída. */
class SubstituicaoNfseTest extends TestCase
{
    use RefreshDatabase;

    private const CHAVE = '35503082219534920000118000000000003426123456789012';

    private User $user;
    private Emitente $emitente;
    private NotaFiscal $original;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake([EmitirNfseJob::class]);

        $this->user = User::factory()->create();
        $conta = Conta::create(['revenda_id' => Revenda::first()->id, 'nome' => 'Moneycar', 'documento' => '11222333000181', 'email_financeiro' => 'f@x.com']);
        $conta->usuarios()->attach($this->user->id, ['papel' => Papel::Dono->value]);
        $this->user->forceFill(['conta_atual_id' => $conta->id])->save();

        app(ContaAtual::class)->como($conta->id, function () use ($conta) {
            $this->emitente = Emitente::create([
                'cnpj' => '19534920000118', 'razao_social' => 'Moneycar Ltda', 'codigo_municipio' => '3550308',
                'op_simples_nacional' => 3, 'regime_apuracao_sn' => 1, 'regime_especial' => 0, 'aliquota_simples' => 6, 'serie_dps' => '00001', 'ambiente' => 2,
                'codigo_servico_padrao' => '010302', 'descricao_servico_padrao' => 'Hospedagem de dados.',
            ]);
            $this->original = NotaFiscal::create([
                'conta_id' => $conta->id, 'emitente_id' => $this->emitente->id, 'origem' => 'web', 'status' => StatusNota::Emitida, 'serie_dps' => '00001', 'numero_dps' => 5,
                'tomador_documento' => '19566539000130', 'tomador_nome' => 'Malix Automóveis Ltda', 'codigo_servico' => '010302', 'descricao' => 'Hospedagem de dados.',
                'valor' => 452.50, 'data_competencia' => '2026-11-05', 'chave_acesso' => self::CHAVE, 'numero_nfse' => '34',
            ]);
        });
    }

    public function test_dps_de_substituicao_leva_o_grupo_subst_e_passa_no_xsd(): void
    {
        foreach ([2, 1] as $ambiente) {
            $nota = new NotaFiscal([
                'serie_dps' => '00001', 'numero_dps' => 26, 'tomador_documento' => '19566539000130', 'tomador_nome' => 'Malix Automóveis Ltda',
                'codigo_servico' => '010701', 'descricao' => 'Manutenção de programas de computação.', 'valor' => 452.50, 'data_competencia' => '2026-11-05',
                'chave_substituida' => self::CHAVE, 'substituicao_motivo' => '99', 'substituicao_texto' => 'Valor do serviço digitado errado.',
            ]);
            $nota->setRelation('emitente', new Emitente(['cnpj' => '11222333000181', 'codigo_municipio' => '3549904', 'op_simples_nacional' => 3, 'regime_apuracao_sn' => 1, 'regime_especial' => 0, 'aliquota_simples' => 6, 'ambiente' => $ambiente]));

            $xml = (new DpsBuilder)->montar($nota);

            $this->assertStringContainsString('<subst><chSubstda>'.self::CHAVE.'</chSubstda><cMotivo>99</cMotivo><xMotivo>Valor do serviço digitado errado.</xMotivo></subst>', $xml);
            $this->assertSame([], (new ValidadorXsd)->erros($xml), "ambiente {$ambiente}");
        }
    }

    public function test_substituir_abre_a_nota_rapida_preenchida_com_os_dados_da_original(): void
    {
        $this->actingAs($this->user)->get(route('notas.substituir', $this->original))->assertRedirect(route('notas.manual'));

        $this->actingAs($this->user)->followingRedirects()->get(route('notas.substituir', $this->original))->assertOk()
            ->assertSee('Substituindo a NFS-e nº 34')->assertSee('Malix Autom')->assertSee('452,50');
    }

    public function test_so_nota_emitida_pode_ser_substituida(): void
    {
        $this->original->forceFill(['status' => StatusNota::Cancelada])->save();

        $this->actingAs($this->user)->get(route('notas.substituir', $this->original))->assertRedirect(route('notas.index', ['q' => '34']));
    }

    public function test_emissao_exige_o_motivo_da_substituicao(): void
    {
        $r = $this->actingAs($this->user)->post(route('notas.manual.conferir'), $this->dados(['sub_motivo' => '']));

        $r->assertRedirect(route('notas.manual'))->assertSessionHasErrors('sub_motivo');
    }

    public function test_motivo_outros_exige_texto(): void
    {
        $this->actingAs($this->user)->post(route('notas.manual.conferir'), $this->dados(['sub_motivo' => '99', 'sub_texto' => '']))->assertSessionHasErrors('sub_texto');
    }

    public function test_emitir_a_substituta_grava_a_ligacao_e_o_grupo_subst(): void
    {
        $this->actingAs($this->user)->post(route('notas.manual.store'), $this->dados(['sub_motivo' => '05']))->assertSessionHasNoErrors();

        $nova = NotaFiscal::where('substitui_nota_id', $this->original->id)->firstOrFail();
        $this->assertSame(self::CHAVE, $nova->chave_substituida);
        $this->assertSame('05', $nova->substituicao_motivo);
        $this->assertSame(StatusNota::Emitida, $this->original->fresh()->status, 'a original só muda quando a nova é autorizada');
    }

    public function test_autorizada_a_substituta_a_original_passa_a_substituida(): void
    {
        $this->actingAs($this->user)->post(route('notas.manual.store'), $this->dados(['sub_motivo' => '05']));
        $nova = NotaFiscal::where('substitui_nota_id', $this->original->id)->firstOrFail();

        app(FinalizadorNota::class)->emitida($nova, ['chave_acesso' => '35503082219534920000118000000000003526123456789013', 'numero_nfse' => '35']);

        $original = $this->original->fresh();
        $this->assertSame(StatusNota::Substituida, $original->status);
        $this->assertSame($nova->id, $original->substituida_por_id);

        $this->actingAs($this->user)->get(route('notas.index', ['grupo' => 'substituida']))->assertOk()->assertSee('Substituída')->assertSee('pela nº 35');
        $this->actingAs($this->user)->get(route('notas.index', ['grupo' => 'emitida']))->assertOk()->assertSee('Substitui a nº 34');
    }

    public function test_nota_cancelada_ou_substituida_so_tem_xml_e_chave_no_menu(): void
    {
        $this->original->forceFill(['xml_nfse' => '<NFSe>x</NFSe>', 'status' => StatusNota::Cancelada])->save();

        $r = $this->actingAs($this->user)->get(route('notas.index'))->assertOk();
        $r->assertSee('Baixar o XML')->assertSee('Copiar a chave de acesso')
            ->assertDontSee('Substituir a NFS-e')->assertDontSee('Cancelar a NFS-e')->assertDontSee('Enviar por e-mail')->assertDontSee('>PDF<', false);
        $this->actingAs($this->user)->get(route('notas.xml', $this->original))->assertOk();
        $this->actingAs($this->user)->get(route('notas.danfse', $this->original))->assertNotFound();
    }

    private function dados(array $extra = []): array
    {
        return $extra + [
            'emitente_id' => $this->emitente->id, 'substitui_nota_id' => $this->original->id,
            'tomador_documento' => '19566539000130', 'tomador_nome' => 'Malix Automóveis Ltda', 'tomador_email' => 'financeiro@malix.com.br',
            'cep' => '01310-100', 'logradouro' => 'Avenida Paulista', 'numero' => '1578', 'bairro' => 'Bela Vista', 'municipio' => 'São Paulo', 'uf' => 'SP',
            'codigo_servico' => '010302', 'descricao' => 'Hospedagem de dados.', 'valor' => '452,50', 'data_competencia' => now()->toDateString(), 'confirmo' => '1',
        ];
    }
}
