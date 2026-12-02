<?php

namespace Tests\Feature;

use App\Enums\Papel;
use App\Enums\StatusNota;
use App\Models\Conta;
use App\Models\DfeSincronizacao;
use App\Models\Emitente;
use App\Models\NfseRecebida;
use App\Models\NotaFiscal;
use App\Models\Revenda;
use App\Models\User;
use App\Services\Nfse\DistribuicaoDfeClient;
use App\Services\Nfse\SincronizadorDfe;
use App\Support\Tenancy\ContaAtual;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Importação do ADN (distribuição de DF-e): emitidas pelo portal, recebidas e cancelamentos. */
class SincronizadorDfeTest extends TestCase
{
    use RefreshDatabase;

    private const CNPJ = '19534920000118';

    private User $user;
    private Conta $conta;
    private Emitente $emitente;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
        $this->conta = Conta::create(['revenda_id' => Revenda::first()->id, 'nome' => 'Moneycar', 'documento' => '11222333000181', 'email_financeiro' => 'f@x.com']);
        $this->conta->usuarios()->attach($this->user->id, ['papel' => Papel::Dono->value]);
        $this->user->forceFill(['conta_atual_id' => $this->conta->id])->save();
        app(ContaAtual::class)->como($this->conta->id, function () {
            $this->emitente = Emitente::create([
                'cnpj' => self::CNPJ, 'razao_social' => 'Moneycar Ltda', 'codigo_municipio' => '3550308', 'op_simples_nacional' => 3,
                'regime_apuracao_sn' => 1, 'regime_especial' => 0, 'aliquota_simples' => 6, 'serie_dps' => '00001', 'ambiente' => 1,
            ]);
        });
    }

    private function chave(int $n): string
    {
        return '3550308'.'1'.'2'.self::CNPJ.str_pad((string) $n, 13, '0', STR_PAD_LEFT).'2612'.'000000001'.'0';
    }

    private function xmlNota(string $prest, string $toma, string $serie, int $ndps, string $valor, string $nome = 'Cliente Alfa'): string
    {
        return <<<XML
<NFSe xmlns="http://www.sped.fazenda.gov.br/nfse"><infNFSe><nNFSe>{$ndps}</nNFSe><dhProc>2026-11-20T10:00:00-03:00</dhProc>
<emit><CNPJ>{$prest}</CNPJ><xNome>Prestador SA</xNome></emit><valores><vLiq>{$valor}</vLiq></valores>
<DPS><infDPS><dhEmi>2026-11-20T09:59:00-03:00</dhEmi><serie>{$serie}</serie><nDPS>{$ndps}</nDPS><dCompet>2026-11-20</dCompet>
<prest><CNPJ>{$prest}</CNPJ></prest><toma><CNPJ>{$toma}</CNPJ><xNome>{$nome}</xNome><email>a@b.com</email></toma>
<serv><cServ><cTribNac>010701</cTribNac><xDescServ>Manutenção de programas</xDescServ><cNBS>115080000</cNBS></cServ></serv>
<valores><vServPrest><vServ>{$valor}</vServ></vServPrest></valores></infDPS></DPS></infNFSe></NFSe>
XML;
    }

    private function xmlCancelamento(string $chave): string
    {
        return '<evento xmlns="http://www.sped.fazenda.gov.br/nfse"><infEvento><dhProc>2026-11-21T08:00:00-03:00</dhProc><pedRegEvento><infPedReg><dhEvento>2026-11-21T07:59:00-03:00</dhEvento>'
            .'<chNFSe>'.$chave.'</chNFSe><e101101><xDesc>Cancelamento de NFS-e</xDesc><cMotivo>9</cMotivo><xMotivo>Erro de digitação</xMotivo></e101101></infPedReg></pedRegEvento></infEvento></evento>';
    }

    private function doc(int $nsu, string $chave, string $tipo, string $xml, ?string $evento = null): array
    {
        return ['nsu' => $nsu, 'chave' => $chave, 'tipo' => $tipo, 'evento' => $evento, 'gerado' => null, 'xml' => $xml];
    }

    /** Cliente ADN de mentira: devolve os lotes na ordem e, depois, "nenhum documento". */
    private function clienteCom(array ...$lotes): DistribuicaoDfeClient
    {
        $cliente = $this->createMock(DistribuicaoDfeClient::class);
        $fila = array_map(fn ($docs) => ['http' => 200, 'json' => ['StatusProcessamento' => 'DOCUMENTOS_LOCALIZADOS'], 'texto' => '', 'documentos' => $docs], $lotes);
        $fila[] = ['http' => 404, 'json' => ['StatusProcessamento' => 'NENHUM_DOCUMENTO_LOCALIZADO'], 'texto' => '', 'documentos' => []];
        $cliente->method('lote')->willReturnOnConsecutiveCalls(...$fila);

        return $cliente;
    }

    public function test_importa_emitidas_recebidas_e_aplica_cancelamento(): void
    {
        $c1 = $this->chave(70001);
        $c2 = $this->chave(1);
        $c3 = $this->chave(9);
        $cliente = $this->clienteCom([
            $this->doc(1, $c1, 'NFSE', $this->xmlNota(self::CNPJ, '11444777000161', '70000', 70001, '1500.00')),
            $this->doc(2, $c2, 'NFSE', $this->xmlNota(self::CNPJ, '11444777000161', '1', 1, '200.00', 'Cliente Beta')),
            $this->doc(3, $c3, 'NFSE', $this->xmlNota('52998224725', self::CNPJ, '5', 9, '80.00')),   // a empresa é a tomadora
            $this->doc(4, $c2, 'EVENTO', $this->xmlCancelamento($c2), 'CANCELAMENTO'),
            $this->doc(5, $c1, 'EVENTO', '<evento><infEvento><pedRegEvento><infPedReg><chNFSe>'.$c1.'</chNFSe><e203202><xDesc>x</xDesc></e203202></infPedReg></pedRegEvento></infEvento></evento>', 'CONFIRMACAO_TOMADOR'),
        ]);

        $r = app(SincronizadorDfe::class)->sincronizar($this->emitente, $cliente);

        $this->assertEquals(['emitidas' => 2, 'recebidas' => 1, 'cancelamentos' => 1, 'ignorados' => 1, 'completo' => true, 'ultimo_nsu' => 5], array_intersect_key($r, array_flip(['emitidas', 'recebidas', 'cancelamentos', 'ignorados', 'completo', 'ultimo_nsu'])));

        $portal = NotaFiscal::semIsolamento()->where('chave_acesso', $c1)->firstOrFail();
        $this->assertSame('portal', $portal->origem);
        $this->assertSame(StatusNota::Emitida, $portal->status);
        $this->assertSame('70000', $portal->serie_dps);
        $this->assertSame(70001, (int) $portal->numero_dps);
        $this->assertSame('1500.00', (string) $portal->valor);
        $this->assertSame('11444777000161', $portal->tomador_documento);
        $this->assertSame('Cliente Alfa', $portal->tomador_nome);
        $this->assertSame('010701', $portal->codigo_servico);
        $this->assertSame('2026-11-20', $portal->data_competencia->toDateString());
        $this->assertNotEmpty($portal->xml_nfse);   // dá para baixar o XML e gerar o DANFSE

        $cancelada = NotaFiscal::semIsolamento()->where('chave_acesso', $c2)->firstOrFail();
        $this->assertSame(StatusNota::Cancelada, $cancelada->status);
        $this->assertSame('Erro de digitação', $cancelada->cancelamento_motivo);
        $this->assertSame('00001', $cancelada->serie_dps);

        $rec = NfseRecebida::semIsolamento()->firstOrFail();
        $this->assertSame('52998224725', $rec->prestador_documento);
        $this->assertSame('80.00', (string) $rec->valor);
        $this->assertSame(0, NotaFiscal::semIsolamento()->where('chave_acesso', $c3)->count());   // recebida não vira faturamento

        $ctl = DfeSincronizacao::where('emitente_id', $this->emitente->id)->firstOrFail();
        $this->assertSame(5, (int) $ctl->ultimo_nsu);
        $this->assertNotNull($ctl->sincronizado_em);
    }

    public function test_rodar_de_novo_nao_duplica_e_nota_nossa_e_reconhecida(): void
    {
        $c1 = $this->chave(10);
        // Nota já emitida pelo nosso sistema: a chave existe e o ADN a devolve de novo
        app(ContaAtual::class)->como($this->conta->id, fn () => NotaFiscal::create([
            'emitente_id' => $this->emitente->id, 'origem' => 'planilha', 'status' => StatusNota::Emitida, 'serie_dps' => '00001', 'ambiente' => 1, 'numero_dps' => 10,
            'tomador_documento' => '11444777000161', 'tomador_nome' => 'Cliente Alfa', 'codigo_servico' => '010701', 'descricao' => 'x', 'valor' => 50,
            'data_competencia' => '2026-11-20', 'chave_acesso' => $c1, 'numero_nfse' => '10', 'xml_nfse' => '<NFSe/>',
        ]));

        $doc = $this->doc(1, $c1, 'NFSE', $this->xmlNota(self::CNPJ, '11444777000161', '1', 10, '50.00'));
        $r1 = app(SincronizadorDfe::class)->sincronizar($this->emitente, $this->clienteCom([$doc]));
        $r2 = app(SincronizadorDfe::class)->sincronizar($this->emitente, $this->clienteCom([$doc]), 200, true);   // recomeçando do NSU 0

        $this->assertSame(1, $r1['ja_existiam']);
        $this->assertSame(0, $r1['emitidas']);
        $this->assertSame(1, $r2['ja_existiam']);
        $this->assertSame(1, NotaFiscal::semIsolamento()->count());
    }

    public function test_painel_e_notas_mostram_o_que_veio_do_portal(): void
    {
        $this->emitente->forceFill(['ambiente' => 1])->save();
        $cliente = $this->clienteCom([
            $this->doc(1, $this->chave(70001), 'NFSE', $this->xmlNota(self::CNPJ, '11444777000161', '70000', 70001, '1500.00')),
            $this->doc(2, $this->chave(9), 'NFSE', $this->xmlNota('52998224725', self::CNPJ, '5', 9, '80.00')),
        ]);
        app(SincronizadorDfe::class)->sincronizar($this->emitente, $cliente);

        $this->actingAs($this->user)->get(route('notas.index', ['origem' => 'portal']))->assertOk()
            ->assertSee('Portal nacional')->assertSee('Cliente Alfa')->assertSee('Notas recebidas');
        $this->actingAs($this->user)->get(route('notas.index', ['origem' => 'planilha']))->assertOk()->assertDontSee('Cliente Alfa');
        $this->actingAs($this->user)->get(route('inicio', ['de' => '2026-11-01', 'ate' => '2026-11-30']))->assertOk()
            ->assertViewHas('painel', fn ($p) => $p['portal']['qtd'] === 1 && $p['portal']['valor'] === 1500.0 && $p['recebidas']['qtd'] === 1 && $p['atual']['valor'] === 1500.0);
        $this->actingAs($this->user)->get(route('notas.recebidas'))->assertOk()->assertSee('Prestador SA')->assertSee('529.982.247-25');
    }
}
