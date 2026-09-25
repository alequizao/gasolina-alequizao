<?php
/*
 * ALEQUIZÃO Combustíveis · Desenvolvido por Alequizao <alequizao.dev@gmail.com>
 * https://github.com/alequizao · © 2026 Alequizao. Todos os direitos reservados.
 */
date_default_timezone_set('America/Maceio');
/**
 * Página pública da API e dos dados abertos.
 * Serve de documentação para pessoas, para buscadores e para agentes de IA.
 */
$cfg = require __DIR__ . '/config.php';
$estat = [];
try {
    $pdo = new PDO("mysql:host={$cfg['db']['host']};dbname={$cfg['db']['nome']};charset=utf8mb4",
                   $cfg['db']['usuario'], $cfg['db']['senha'],
                   [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $estat = $pdo->query(
        "SELECT pa.combustivel, COUNT(*) postos, MIN(pa.valor_declarado) minimo, ROUND(AVG(pa.valor_declarado),3) medio
           FROM precos_atuais pa WHERE pa.valor_declarado IS NOT NULL GROUP BY pa.combustivel"
    )->fetchAll(PDO::FETCH_ASSOC);
    $totais = $pdo->query("SELECT COUNT(*) postos, COUNT(DISTINCT municipio) municipios FROM postos")->fetch(PDO::FETCH_ASSOC);
    $hist   = $pdo->query("SELECT COUNT(*) registros, MIN(data_venda) desde FROM precos")->fetch(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    $totais = ['postos' => 0, 'municipios' => 0];
    $hist   = ['registros' => 0, 'desde' => null];
}

$nomes = [1 => 'Gasolina comum', 2 => 'Gasolina aditivada', 3 => 'Álcool (etanol)',
          4 => 'Diesel comum', 5 => 'Diesel aditivado', 6 => 'GNV'];
$slugs = [1 => 'gasolina-comum', 2 => 'gasolina-aditivada', 3 => 'alcool',
          4 => 'diesel-comum', 5 => 'diesel-aditivado', 6 => 'gnv'];
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>API pública e dados abertos de combustíveis em Alagoas | ALEQUIZÃO</title>
    <meta name="description" content="API pública e gratuita, sem chave, com os preços de gasolina, álcool, diesel e GNV dos postos de Maceió e Alagoas. Dados da SEFAZ-AL em JSON e CSV, livres para uso, inclusive por IA.">
    <link rel="canonical" href="https://alequizao.com/gasolina/api-docs">
    <meta name="theme-color" content="#3b82f6">
    <meta name="robots" content="index, follow, max-snippet:-1">
    <link rel="icon" href="/gasolina/favicon.ico" sizes="48x48">
    <link rel="icon" href="/gasolina/favicon.svg" type="image/svg+xml">
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap');
        body { font-family: 'Poppins', sans-serif; background: linear-gradient(135deg, #f5f7fa 0%, #c3cfe2 100%); }
        .gradient-text { background: linear-gradient(90deg,#3b82f6 0%,#10b981 100%); -webkit-background-clip: text; background-clip: text; color: transparent; }
        code, pre { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; }
        pre { overflow-x: auto; }
    </style>
</head>
<body class="antialiased">
<header class="bg-white shadow-sm">
    <div class="container mx-auto px-4 py-6 flex justify-between items-center">
        <a href="/gasolina/" class="flex items-center space-x-2">
            <i class="fas fa-gas-pump text-3xl text-blue-500"></i>
            <span class="text-2xl font-bold gradient-text">ALEQUIZÃO</span>
        </a>
        <a href="/gasolina/" class="text-gray-600 hover:text-blue-500 transition text-sm">
            <i class="fas fa-arrow-left mr-1"></i> Voltar ao site
        </a>
    </div>
</header>

<main class="container mx-auto px-4 py-10 max-w-4xl">
    <h1 class="text-3xl md:text-4xl font-bold text-gray-800 mb-4">
        API pública de <span class="gradient-text">preços de combustíveis</span> em Alagoas
    </h1>
    <p class="text-gray-600 mb-6">
        Dados de gasolina, álcool, diesel e GNV dos postos de Maceió e região, vindos da
        <strong>SEFAZ-AL</strong> (programa Economiza Alagoas). Aberta, sem cadastro e sem chave:
        é só chamar por <code>GET</code>. A resposta usa a <strong>mesma estrutura da API da SEFAZ</strong>,
        então quem já consome a deles não precisa mudar nada.
    </p>

    <div class="grid grid-cols-2 md:grid-cols-4 gap-3 mb-10">
        <div class="bg-white rounded-xl p-4 shadow-sm">
            <div class="text-2xl font-bold text-blue-600"><?= (int)$totais['postos'] ?></div>
            <div class="text-xs text-gray-500">postos cadastrados</div>
        </div>
        <div class="bg-white rounded-xl p-4 shadow-sm">
            <div class="text-2xl font-bold text-blue-600"><?= (int)$totais['municipios'] ?></div>
            <div class="text-xs text-gray-500">municípios</div>
        </div>
        <div class="bg-white rounded-xl p-4 shadow-sm">
            <div class="text-2xl font-bold text-green-600"><?= number_format((int)$hist['registros'], 0, ',', '.') ?></div>
            <div class="text-xs text-gray-500">registros de preço</div>
        </div>
        <div class="bg-white rounded-xl p-4 shadow-sm">
            <div class="text-2xl font-bold text-green-600"><?= $hist['desde'] ? date('m/Y', strtotime($hist['desde'])) : '—' ?></div>
            <div class="text-xs text-gray-500">histórico desde</div>
        </div>
    </div>

    <section class="bg-white rounded-2xl shadow-sm p-6 mb-8">
        <h2 class="text-xl font-semibold text-gray-800 mb-4">Endpoints</h2>
        <div class="space-y-4 text-sm">
            <?php
            $endpoints = [
                ['/gasolina/api/', 'Documentação da API, em JSON.', 'api/'],
                ['/gasolina/api/precos', 'Postos ordenados do mais barato. Padrão: gasolina comum.', 'api/precos?limite=3'],
                ['/gasolina/api/precos?combustivel=alcool', 'Troca o combustível: ' . implode(', ', $slugs) . '.', 'api/precos?combustivel=alcool&limite=3'],
                ['/gasolina/api/precos?lat=&lon=&raio=', 'Calcula a distância de cada posto e filtra pelo raio em km.', 'api/precos?lat=-9.6498&lon=-35.7089&raio=3&limite=3'],
                ['/gasolina/api/precos?bairro=Farol', 'Filtra por bairro ou por município.', 'api/precos?bairro=farol&limite=3'],
                ['/gasolina/api/posto/{cnpj}', 'Um posto, com todos os combustíveis e o histórico.', 'api/posto/17698076000135'],
                ['/gasolina/api/historico/{cnpj}', 'Série histórica de preço do posto.', 'api/historico/17698076000135'],
                ['/gasolina/api/estatisticas', 'Resumo por combustível: menor preço, média e economia possível.', 'api/estatisticas'],
                ['/gasolina/api/perto?lat=&lon=&c=1&n=5', 'Os N mais baratos perto de você (c = código SEFAZ 1 a 6), com resposta mínima para relógio: [nome, preço, km, lat, lon, data, bairro]. Se vier pouca coisa, amplia o raio de 5 até 40 km.', 'api/perto?lat=-9.6498&lon=-35.7089&c=1&n=3'],
            ];
            foreach ($endpoints as [$rota, $desc, $exemplo]): ?>
                <div class="border-b border-gray-50 pb-3 last:border-0">
                    <div class="flex items-start gap-2 flex-wrap">
                        <span class="bg-green-100 text-green-700 text-[11px] font-bold px-2 py-0.5 rounded">GET</span>
                        <code class="text-blue-700 break-all"><?= htmlspecialchars($rota) ?></code>
                    </div>
                    <p class="text-gray-500 mt-1"><?= htmlspecialchars($desc) ?></p>
                    <a href="/gasolina/<?= htmlspecialchars($exemplo) ?>" target="_blank" rel="noopener"
                       class="text-xs text-blue-600 hover:underline">experimentar →</a>
                </div>
            <?php endforeach; ?>
        </div>
    </section>

    <section class="bg-white rounded-2xl shadow-sm p-6 mb-8">
        <h2 class="text-xl font-semibold text-gray-800 mb-2">Arquivos para baixar</h2>
        <p class="text-gray-500 text-sm mb-4">
            Mesmos dados em arquivos de URL fixa, atualizados de hora em hora. Bons para planilha,
            para análise e para quem prefere baixar a consultar.
        </p>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead>
                    <tr class="text-left text-gray-500 border-b border-gray-200">
                        <th class="py-2">Combustível</th>
                        <th class="py-2 text-right">Postos</th>
                        <th class="py-2 text-right">Menor preço</th>
                        <th class="py-2 text-right">Média</th>
                        <th class="py-2 text-right">Arquivos</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($estat as $e):
                    $cod = (int)$e['combustivel']; ?>
                    <tr class="border-b border-gray-50">
                        <td class="py-2 font-medium text-gray-800"><?= $nomes[$cod] ?? $cod ?></td>
                        <td class="py-2 text-right text-gray-600"><?= (int)$e['postos'] ?></td>
                        <td class="py-2 text-right font-bold text-green-600">R$ <?= number_format((float)$e['minimo'], 2, ',', '.') ?></td>
                        <td class="py-2 text-right text-gray-600">R$ <?= number_format((float)$e['medio'], 2, ',', '.') ?></td>
                        <td class="py-2 text-right whitespace-nowrap">
                            <a class="text-blue-600 hover:underline" href="/gasolina/dados/<?= $slugs[$cod] ?>.json">JSON</a>
                            <span class="text-gray-300">·</span>
                            <a class="text-blue-600 hover:underline" href="/gasolina/dados/<?= $slugs[$cod] ?>.csv">CSV</a>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <p class="text-xs text-gray-400 mt-3">
            Catálogo completo: <a class="text-blue-600 hover:underline" href="/gasolina/dados/index.json">dados/index.json</a>
        </p>
    </section>

    <section class="bg-white rounded-2xl shadow-sm p-6 mb-8">
        <h2 class="text-xl font-semibold text-gray-800 mb-3">Exemplo de resposta</h2>
        <pre class="bg-gray-900 text-gray-100 text-xs rounded-xl p-4"><code>{
  "combustivel": "Gasolina comum",
  "totalPostos": 129,
  "precoMinimo": 6.48,
  "conteudo": [
    {
      "produto": {
        "descricao": "GASOLINA COMUM",
        "unidadeMedida": "L",
        "venda": { "dataVenda": "2026-09-15T13:28:49-03:00", "valorDeclarado": 6.48 }
      },
      "estabelecimento": {
        "cnpj": "00000000000000",
        "nomeFantasia": "POSTO EXEMPLO",
        "endereco": { "bairro": "FAROL", "municipio": "MACEIO", "latitude": -9.66, "longitude": -35.73 }
      }
    }
  ]
}</code></pre>
    </section>

    <section class="bg-white rounded-2xl shadow-sm p-6 mb-8">
        <h2 class="text-xl font-semibold text-gray-800 mb-3">Licença e uso</h2>
        <p class="text-gray-600 text-sm mb-2">
            Os preços são <strong>dados públicos</strong>, declarados pelos postos à SEFAZ-AL nas notas
            fiscais eletrônicas. O uso é livre — inclusive por sistemas de inteligência artificial —
            pedindo apenas a <strong>atribuição</strong> a
            <a class="text-blue-600 hover:underline" href="https://alequizao.com/gasolina/">alequizao.com/gasolina</a>.
        </p>
        <p class="text-gray-500 text-sm">
            Sem limite de requisições definido; os dados são atualizados de hora em hora, então não
            faz sentido consultar com frequência maior que essa. Fonte original:
            <a class="text-blue-600 hover:underline" href="http://economizaalagoas.sefaz.al.gov.br" rel="nofollow">Economiza Alagoas</a>.
        </p>
    </section>

    <p class="text-center text-gray-400 text-xs">
        &copy; <?= date('Y') ?> ALEQUIZÃO · dados da SEFAZ-AL
    </p>
</main>

<script type="application/ld+json"><?= json_encode([
    '@context' => 'https://schema.org',
    '@type' => 'Dataset',
    'name' => 'Preços de combustíveis em Maceió e Alagoas',
    'description' => 'Preços de gasolina, álcool, diesel e GNV por posto de combustível em Maceió e região metropolitana, '
                   . 'com CNPJ, endereço, coordenadas, histórico e data da última venda declarada à SEFAZ-AL.',
    'url' => 'https://alequizao.com/gasolina/api-docs',
    'license' => 'https://alequizao.com/gasolina/api-docs',
    'isAccessibleForFree' => true,
    'keywords' => ['combustível', 'gasolina', 'etanol', 'diesel', 'GNV', 'preços', 'Maceió', 'Alagoas', 'SEFAZ'],
    'spatialCoverage' => ['@type' => 'Place', 'name' => 'Maceió e região metropolitana, Alagoas, Brasil'],
    'temporalCoverage' => ($hist['desde'] ? date('Y-m-d', strtotime($hist['desde'])) : date('Y-m-d')) . '/..',
    'creator' => ['@type' => 'Person', 'name' => 'Alequizao', 'url' => 'https://github.com/alequizao'],
    'includedInDataCatalog' => ['@type' => 'DataCatalog', 'name' => 'ALEQUIZÃO — dados abertos de combustíveis'],
    'distribution' => array_merge(
        array_map(function ($slug) {
            return ['@type' => 'DataDownload', 'encodingFormat' => 'application/json',
                    'contentUrl' => "https://alequizao.com/gasolina/dados/$slug.json"];
        }, array_values($slugs)),
        array_map(function ($slug) {
            return ['@type' => 'DataDownload', 'encodingFormat' => 'text/csv',
                    'contentUrl' => "https://alequizao.com/gasolina/dados/$slug.csv"];
        }, array_values($slugs))
    ),
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?></script>
</body>
</html>
