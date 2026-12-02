<?php

namespace App\Services\Nfse;

use App\Models\Emitente;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

/**
 * Distribuição de DF-e do ADN (Ambiente de Dados Nacional): devolve, por NSU, os documentos ligados ao CNPJ do certificado,
 * inclusive as NFS-e emitidas fora do nosso sistema (ex.: Emissor Nacional / portal, série 70000) e seus eventos.
 * Só leitura. Autenticação: mTLS com o certificado A1 da empresa, como na SEFIN.
 */
class DistribuicaoDfeClient
{
    public function __construct(private Certificado $certificado, private int $ambiente, private string $cnpj) {}

    public static function para(Emitente $emitente): self
    {
        return new self(Certificado::doEmitente($emitente), (int) $emitente->ambiente, preg_replace('/\D/', '', (string) $emitente->cnpj));
    }

    /**
     * Lote de documentos a partir do NSU informado (0 = do começo). Devolve a resposta crua da API:
     * status HTTP, corpo JSON (ou texto) e, quando houver, a lista de documentos já decodificada.
     *
     * @return array{http:int, json:?array, texto:string, documentos:array<int,array<string,mixed>>}
     */
    public function lote(int $ultimoNsu = 0): array
    {
        $resposta = $this->http()->get("/DFe/{$ultimoNsu}", ['cnpjConsulta' => $this->cnpj, 'lote' => 'true']);
        $json = $resposta->json();

        $docs = [];
        foreach ((array) ($json['LoteDFe'] ?? $json['loteDFe'] ?? []) as $d) {
            $b64 = $d['ArquivoXml'] ?? $d['arquivoXml'] ?? null;
            $xml = $b64 ? @gzdecode((string) base64_decode($b64)) : null;
            $docs[] = [
                'nsu'    => (int) ($d['NSU'] ?? $d['nsu'] ?? 0),
                'chave'  => $d['ChaveAcesso'] ?? $d['chaveAcesso'] ?? null,
                'tipo'   => $d['TipoDocumento'] ?? $d['tipoDocumento'] ?? null,
                'evento' => $d['TipoEvento'] ?? $d['tipoEvento'] ?? null,
                'gerado' => $d['DataHoraGeracao'] ?? $d['dataHoraGeracao'] ?? null,
                'xml'    => $xml !== false ? $xml : null,
            ];
        }

        return ['http' => $resposta->status(), 'json' => is_array($json) ? $json : null, 'texto' => mb_substr($resposta->body(), 0, 600), 'documentos' => $docs];
    }

    private function http(): PendingRequest
    {
        $pem = $this->certificado->arquivosPem();

        return Http::baseUrl(config('nfse.urls.'.$this->ambiente.'.adn'))
            ->acceptJson()
            ->timeout(30)
            ->withOptions(['cert' => $pem['cert'], 'ssl_key' => $pem['key']]);
    }
}
