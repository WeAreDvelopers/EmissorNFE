# XSD oficial da DPS — v1.01 (20/10/2026)

Cópia dos esquemas de `NFSe-ESQUEMAS_XSD-PRODREST-v1.01-20261020` (gov.br/nfse › Documentação Técnica, Homologação/testes).
Sem ajustes locais: o padrão da série (`TSSerieDPS`) já vem corrigido nesta versão.

Substitui o pacote `v1.01-20260209`. Mudanças que afetaram a DPS (ver `DpsBuilder`):

- `finNFSe` passou a ser obrigatório em `infDPS` (entre `tpEmit` e `cLocEmi`); valor `0` = NFS-e regular.
- `xDescServ` passou a ser o último elemento de `cServ` (após `cNBS` e `cIntContrib`).

Sem isso a SEFIN responde E1235 (falha no esquema XML).

**Ajuste do pacote `20261124` (produção restrita desde 25/11/2026), aplicado à mão em `tiposComplexos_v1.01.xsd`:**
`indDest` (obrigatório) e `dest` (opcional) saíram do grupo `IBSCBS` e foram para `infDPS`, logo após `toma` e antes de
`interm`/`serv`. O `DpsBuilder` manda `<indDest>0</indDest>` (destinatário = tomador). Sem ele: E1235 "invalid child element
'serv' ... expected 'indDest'". O pacote 20261124 também mudou `comExt`, `atvEvento` e incluiu `condominios` (não usados aqui):
ao baixar o pacote oficial, substitua estes arquivos por ele e rode `tests/Feature/DpsXsdTest.php`.

**Atenção: esse leiaute só vale na produção restrita (ambiente 2).** A produção (ambiente 1) ainda valida o leiaute
anterior (`v1.01-20260209`, guardado em `resources/xsd/producao/`): sem `finNFSe` e com `xDescServ` antes de `cNBS`.
Mandar o leiaute novo em produção dá E1235 ("invalid child element 'finNFSe'"). O `DpsBuilder` e o `ValidadorXsd`
escolhem o leiaute pelo ambiente (`config/nfse.php` → `leiaute_novo`). Quando a produção migrar, basta
`NFSE_LEIAUTE_NOVO_PRODUCAO=true` no `.env` (e `queue:restart`).

Ao baixar uma versão nova, valide uma DPS gerada contra ela (`tests/Feature/DpsXsdTest.php`).
