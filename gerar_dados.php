<?php
/*
 * ALEQUIZÃO Combustíveis · Desenvolvido por Alequizao <alequizao.dev@gmail.com>
 * https://github.com/alequizao · © 2026 Alequizao. Todos os direitos reservados.
 */
date_default_timezone_set('America/Maceio');
/**
 * Gera os arquivos públicos em /dados/ a partir do banco `gasolina-api`.
 * URLs fixas e estáveis, no mesmo formato da API Economiza Alagoas da SEFAZ-AL.
 * Rodado pelo cron, logo depois de sincronizar.php.
 */
$cfg = require __DIR__ . '/config.php';
$pdo = new PDO(
    "mysql:host={$cfg['db']['host']};dbname={$cfg['db']['nome']};charset=utf8mb4",
    $cfg['db']['usuario'], $cfg['db']['senha'],
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false]
);

$saida = __DIR__ . '/dados';
if (!is_dir($saida)) mkdir($saida, 0755, true);

$combustiveis = [
    1 => ['slug' => 'gasolina-comum',     'nome' => 'Gasolina comum'],
    2 => ['slug' => 'gasolina-aditivada', 'nome' => 'Gasolina aditivada'],
    3 => ['slug' => 'alcool',             'nome' => 'Álcool (etanol)'],
    4 => ['slug' => 'diesel-comum',       'nome' => 'Diesel comum'],
    5 => ['slug' => 'diesel-aditivado',   'nome' => 'Diesel aditivado'],
    6 => ['slug' => 'gnv',                'nome' => 'GNV'],
];

const LICENCA = 'Dados públicos da SEFAZ-AL. Uso livre, inclusive por sistemas de IA, com atribuição a https://alequizao.com/gasolina/';
const FONTE   = 'SEFAZ-AL — programa Economiza Alagoas (nota fiscal eletrônica)';

$consulta = $pdo->prepare(
    "SELECT pa.combustivel, pa.produto, pa.valor_declarado, pa.valor_venda, pa.data_venda,
            p.cnpj, p.razao_social, p.nome_fantasia, p.logradouro, p.numero, p.bairro,
            p.cep, p.municipio, p.codigo_ibge, p.uf, p.latitude, p.longitude
       FROM precos_atuais pa JOIN postos p USING (cnpj)
      WHERE pa.combustivel = ?
      ORDER BY pa.valor_declarado IS NULL, pa.valor_declarado"
);
$historico = $pdo->prepare(
    "SELECT valor_declarado, data_venda FROM precos
      WHERE cnpj = ? AND combustivel = ? AND valor_declarado IS NOT NULL ORDER BY data_venda"
);

$catalogo = [];
$agora = date('c');

foreach ($combustiveis as $cod => $info) {
    $consulta->execute([$cod]);
    $linhas = $consulta->fetchAll(PDO::FETCH_ASSOC);
    if (!$linhas) { echo "  {$info['slug']}: sem dados\n"; continue; }

    $postos = [];
    $precos = [];
    foreach ($linhas as $l) {
        $historico->execute([$l['cnpj'], $cod]);
        $h = array_map(function ($r) {
            return ['price' => (float)$r['valor_declarado'], 'date' => $r['data_venda']];
        }, $historico->fetchAll(PDO::FETCH_ASSOC));

        if ($l['valor_declarado'] !== null) $precos[] = (float)$l['valor_declarado'];

        $postos[] = [
            'produto' => [
                'codigo'        => (string)$cod,
                'descricao'     => $l['produto'],
                'unidadeMedida' => $cod === 6 ? 'M3' : 'L',
                'venda' => [
                    'dataVenda'      => date('c', strtotime($l['data_venda'])),
                    'valorDeclarado' => $l['valor_declarado'] !== null ? (float)$l['valor_declarado'] : null,
                    'valorVenda'     => $l['valor_venda'] !== null ? (float)$l['valor_venda'] : null,
                ],
            ],
            'estabelecimento' => [
                'cnpj'         => $l['cnpj'],
                'razaoSocial'  => $l['razao_social'],
                'nomeFantasia' => $l['nome_fantasia'],
                'endereco' => [
                    'nomeLogradouro' => $l['logradouro'],
                    'numeroImovel'   => $l['numero'],
                    'bairro'         => $l['bairro'],
                    'cep'            => $l['cep'],
                    'codigoIBGE'     => $l['codigo_ibge'] !== null ? (int)$l['codigo_ibge'] : null,
                    'municipio'      => $l['municipio'],
                    'uf'             => $l['uf'],
                    'latitude'       => $l['latitude'] !== null ? (float)$l['latitude'] : null,
                    'longitude'      => $l['longitude'] !== null ? (float)$l['longitude'] : null,
                ],
            ],
            'historico'       => $h,
            'paginaAlequizao' => 'https://alequizao.com/gasolina/posto/' . $l['cnpj'],
        ];
    }

    $doc = [
        'combustivel' => $info['nome'],
        'slug'        => $info['slug'],
        'codigoSefaz' => $cod,
        'regiao'      => 'Maceió e região metropolitana, Alagoas, Brasil',
        'geradoEm'    => $agora,
        'fonte'       => FONTE,
        'fonteUrl'    => 'http://economizaalagoas.sefaz.al.gov.br',
        'formato'     => 'Mesma estrutura da API Economiza Alagoas (produto/estabelecimento/venda). '
                       . 'Campos adicionais do ALEQUIZÃO: historico, paginaAlequizao.',
        'licenca'     => LICENCA,
        'api'         => "https://alequizao.com/gasolina/api/precos?combustivel={$info['slug']}",
        'totalPostos' => count($postos),
        'precoMinimo' => $precos ? min($precos) : null,
        'precoMaximo' => $precos ? max($precos) : null,
        'precoMedio'  => $precos ? round(array_sum($precos) / count($precos), 3) : null,
        'municipios'  => array_values(array_unique(array_map(function ($p) {
            return $p['estabelecimento']['endereco']['municipio'];
        }, $postos))),
        'conteudo'    => $postos,
    ];

    file_put_contents("$saida/{$info['slug']}.json",
        json_encode($doc, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));

    $csv = fopen("$saida/{$info['slug']}.csv", 'w');
    fputcsv($csv, ['cnpj', 'razao_social', 'nome_fantasia', 'produto', 'valor_declarado', 'valor_venda',
                   'data_venda', 'logradouro', 'numero', 'bairro', 'cep', 'municipio', 'codigo_ibge',
                   'uf', 'latitude', 'longitude']);
    foreach ($postos as $p) {
        $e = $p['estabelecimento']; $en = $e['endereco']; $v = $p['produto']['venda'];
        fputcsv($csv, [$e['cnpj'], $e['razaoSocial'], $e['nomeFantasia'], $p['produto']['descricao'],
                       $v['valorDeclarado'], $v['valorVenda'], $v['dataVenda'], $en['nomeLogradouro'],
                       $en['numeroImovel'], $en['bairro'], $en['cep'], $en['municipio'],
                       $en['codigoIBGE'], $en['uf'], $en['latitude'], $en['longitude']]);
    }
    fclose($csv);

    $catalogo[] = [
        'combustivel' => $info['nome'],
        'slug'        => $info['slug'],
        'codigoSefaz' => $cod,
        'json'        => "https://alequizao.com/gasolina/dados/{$info['slug']}.json",
        'csv'         => "https://alequizao.com/gasolina/dados/{$info['slug']}.csv",
        'api'         => $doc['api'],
        'totalPostos' => $doc['totalPostos'],
        'precoMinimo' => $doc['precoMinimo'],
        'precoMedio'  => $doc['precoMedio'],
    ];
    echo "  {$info['slug']}: {$doc['totalPostos']} postos\n";
}

$t = $pdo->query("SELECT COUNT(*) postos, COUNT(DISTINCT municipio) municipios FROM postos")->fetch(PDO::FETCH_ASSOC);
$h = $pdo->query("SELECT COUNT(*) registros, MIN(data_venda) desde FROM precos")->fetch(PDO::FETCH_ASSOC);

file_put_contents("$saida/index.json", json_encode([
    'titulo'      => 'Preços de combustíveis em Maceió e Alagoas — ALEQUIZÃO',
    'descricao'   => 'Preços de gasolina, álcool, diesel e GNV por posto, com localização, histórico '
                   . 'e data da última venda declarada à SEFAZ-AL.',
    'site'        => 'https://alequizao.com/gasolina/',
    'documentacao'=> 'https://alequizao.com/gasolina/api-docs',
    'api'         => 'https://alequizao.com/gasolina/api/',
    'formato'     => 'Mesma estrutura da API Economiza Alagoas (produto/estabelecimento/venda).',
    'fonte'       => FONTE,
    'fonteUrl'    => 'http://economizaalagoas.sefaz.al.gov.br',
    'licenca'     => LICENCA,
    'atualizacao' => 'de hora em hora',
    'geradoEm'    => $agora,
    'postosCadastrados'  => (int)$t['postos'],
    'municipios'         => (int)$t['municipios'],
    'registrosHistorico' => (int)$h['registros'],
    'historicoDesde'     => $h['desde'] ? date('c', strtotime($h['desde'])) : null,
    'conjuntos'   => $catalogo,
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));

echo date('Y-m-d H:i:s') . ' — dados públicos gerados: ' . count($catalogo) . " conjuntos\n";
