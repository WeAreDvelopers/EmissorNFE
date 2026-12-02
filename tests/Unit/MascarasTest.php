<?php

namespace Tests\Unit;

use App\Support\Documento;
use PHPUnit\Framework\TestCase;

class MascarasTest extends TestCase
{
    public function test_documento_sai_sempre_com_mascara(): void
    {
        $this->assertSame('529.982.247-25', Documento::formatar('52998224725'));
        $this->assertSame('11.444.777/0001-61', Documento::formatar('11444777000161'));
    }

    public function test_telefone_fixo_celular_e_com_codigo_do_pais(): void
    {
        $this->assertSame('(11) 2345-6789', Documento::telefone('1123456789'));
        $this->assertSame('(11) 91234-5678', Documento::telefone('11912345678'));
        $this->assertSame('(11) 91234-5678', Documento::telefone('+55 (11) 91234-5678'));
        $this->assertSame('91234-5678', Documento::telefone('912345678'));
        $this->assertSame('', Documento::telefone(null));
    }
}
