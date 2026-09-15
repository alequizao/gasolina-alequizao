<?php
/*
 * ALEQUIZÃO Combustíveis · Desenvolvido por Alequizao <alequizao.dev@gmail.com>
 * https://github.com/alequizao · © 2026 Alequizao. Todos os direitos reservados.
 */
date_default_timezone_set('America/Maceio'); // o PHP do servidor vem com fuso da China (PRC)
/**
 * Avaliacoes do Google (opcional).
 * Funciona apenas se existir GOOGLE_PLACES_KEY no .env desta pasta.
 * Sem a chave, devolve {"disponivel":false} e o front cai no link de busca.
 * Resultado fica em cache por 30 dias (a nota de um posto muda devagar).
 */
if (isset($_GET['consulta']) && $_GET['consulta'] === 'avaliacao') {
    header('Content-Type: application/json; charset=utf-8');

    $nome = trim($_GET['nome'] ?? '');
    $lat  = (float)($_GET['lat'] ?? 0);
    $lon  = (float)($_GET['lon'] ?? 0);
    if ($nome === '' || !$lat || !$lon) {
        echo json_encode(['disponivel' => false, 'motivo' => 'parametros']);
        exit;
    }

    $key = '';
    $envPath = __DIR__ . '/.env';
    if (file_exists($envPath)) {
        $env = parse_ini_file($envPath);
        $key = trim($env['GOOGLE_PLACES_KEY'] ?? '');
    }
    if ($key === '') {
        echo json_encode(['disponivel' => false, 'motivo' => 'sem_chave']);
        exit;
    }

    $cacheDir = __DIR__ . '/cache';
    if (!is_dir($cacheDir)) @mkdir($cacheDir, 0755, true);
    $cacheFile = $cacheDir . '/places_' . md5($nome . $lat . $lon) . '.json';
    if (file_exists($cacheFile) && (time() - filemtime($cacheFile)) < 30 * 24 * 3600) {
        echo file_get_contents($cacheFile);
        exit;
    }

    $url = 'https://maps.googleapis.com/maps/api/place/findplacefromtext/json'
         . '?input=' . urlencode($nome)
         . '&inputtype=textquery'
         . '&fields=name,rating,user_ratings_total,place_id'
         . '&locationbias=' . urlencode("circle:800@{$lat},{$lon}")
         . '&language=pt-BR&key=' . urlencode($key);

    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 12]);
    $raw = curl_exec($ch);
    curl_close($ch);
    $d = json_decode($raw, true);
    $c = $d['candidates'][0] ?? null;

    $saida = $c && isset($c['rating'])
        ? ['disponivel' => true, 'nota' => (float)$c['rating'],
           'total' => (int)($c['user_ratings_total'] ?? 0),
           'placeId' => $c['place_id'] ?? '']
        : ['disponivel' => false, 'motivo' => 'sem_resultado'];

    $json = json_encode($saida);
    file_put_contents($cacheFile, $json, LOCK_EX);
    echo $json;
    exit;
}
?>
<?php
/**
 * ALEQUIZÃO - Consulta de Combustíveis
 * Backend v2 (2026-09-15): migrado da API legada sfz_nfce_api (desativada pela SEFAZ,
 * respondia 403/404) para a API Economiza Alagoas, consumida através do proxy
 * interno /economizaalagoas/api.php (que centraliza AppToken, cache e histórico).
 * A resposta é convertida para o formato legado que o front-end já consome.
 */
if (isset($_GET['consulta']) && $_GET['consulta'] === 'precos') {
    header('Content-Type: application/json; charset=utf-8');

    $input = json_decode(file_get_contents('php://input'), true);
    if (!is_array($input)) $input = [];

    $cod  = isset($input['codTipoCombustivel']) ? (int)$input['codTipoCombustivel'] : 1;
    if ($cod < 1 || $cod > 6) $cod = 1;
    $lat  = isset($input['latitude'])  ? round((float)$input['latitude'], 2)  : -9.64;
    $lon  = isset($input['longitude']) ? round((float)$input['longitude'], 2) : -35.72;
    $raio = isset($input['raio']) ? (int)$input['raio'] : 15;
    if ($raio < 1) $raio = 1;
    if ($raio > 15) $raio = 15;

    $cacheDir = __DIR__ . '/cache';
    if (!is_dir($cacheDir)) @mkdir($cacheDir, 0755, true);
    $cacheFile = $cacheDir . "/v2_combustivel_{$cod}_lat{$lat}_lon{$lon}_raio{$raio}.json";
    $cacheValidDuration = 15 * 60; // 15 minutos

    if (file_exists($cacheFile) && (time() - filemtime($cacheFile)) < $cacheValidDuration) {
        header('X-Cache: HIT');
        echo file_get_contents($cacheFile);
        exit;
    }

    // ---- Lê do banco `gasolina-api` ----
    // O banco é alimentado de hora em hora por sincronizar.php e já contém os postos
    // das duas buscas (raio + município). Ler daqui é instantâneo e mantém site, API
    // e arquivos de dados mostrando exatamente os mesmos números.
    $dobanco = [];
    try {
        $cfg = require __DIR__ . '/config.php';
        $pdo = new PDO(
            "mysql:host={$cfg['db']['host']};dbname={$cfg['db']['nome']};charset=utf8mb4",
            $cfg['db']['usuario'], $cfg['db']['senha'],
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false]
        );

        $st = $pdo->prepare(
            "SELECT pa.combustivel, pa.produto, pa.valor_declarado, pa.data_venda,
                    p.cnpj, p.razao_social, p.nome_fantasia, p.logradouro, p.numero,
                    p.bairro, p.municipio, p.latitude, p.longitude
               FROM precos_atuais pa JOIN postos p USING (cnpj)
              WHERE pa.combustivel = ? AND pa.valor_declarado IS NOT NULL
              ORDER BY pa.valor_declarado"
        );
        $st->execute([$cod]);
        $linhas = $st->fetchAll(PDO::FETCH_ASSOC);

        $stH = $pdo->prepare(
            "SELECT valor_declarado, data_venda FROM precos
              WHERE cnpj = ? AND combustivel = ? AND valor_declarado IS NOT NULL
              ORDER BY data_venda DESC LIMIT 10"
        );

        foreach ($linhas as $l) {
            $stH->execute([$l['cnpj'], $cod]);
            $hist = array_reverse(array_map(function ($r) {
                return ['price' => (float)$r['valor_declarado'], 'date' => $r['data_venda']];
            }, $stH->fetchAll(PDO::FETCH_ASSOC)));

            $dobanco[] = [
                'numCNPJ'                => $l['cnpj'],
                'nomRazaoSocial'         => $l['razao_social'],
                'nomFantasia'            => $l['nome_fantasia'],
                'dscProduto'             => $l['produto'],
                'valUnitarioUltimaVenda' => (float)$l['valor_declarado'],
                'dthEmissaoUltimaVenda'  => date('c', strtotime($l['data_venda'])),
                'numLatitude'            => $l['latitude'] !== null ? (float)$l['latitude'] : 0,
                'numLongitude'           => $l['longitude'] !== null ? (float)$l['longitude'] : 0,
                'nomLogradouro'          => $l['logradouro'],
                'numImovel'              => $l['numero'],
                'nomBairro'              => $l['bairro'],
                'nomMunicipio'           => $l['municipio'],
                'historico'              => $hist,
            ];
        }
    } catch (Throwable $e) {
        $dobanco = [];   // banco fora do ar: cai no cache abaixo
    }

    if ($dobanco) {
        $json = json_encode($dobanco, JSON_UNESCAPED_UNICODE);
        file_put_contents($cacheFile, $json, LOCK_EX);
        header('X-Fonte: banco');
        echo $json;
        exit;
    }

    // Banco indisponível: serve o último cache, mesmo vencido, em vez de quebrar a tela.
    if (file_exists($cacheFile)) {
        header('X-Cache: STALE');
        echo file_get_contents($cacheFile);
        exit;
    }

    http_response_code(503);
    echo json_encode(['error' => 'Preços indisponíveis no momento. Tente de novo em instantes.']);
    exit;
}
?>
<?php
/**
 * Cada combustivel tem sua propria pagina (titulo, descricao, H1 e canonical proprios),
 * senao as rotas /alcool, /diesel/comum etc. viram conteudo duplicado para o Google.
 */
$rotas = [
    1 => ['slug' => 'gasolina/comum',      'nome' => 'Gasolina comum',      'titulo' => 'Preço da Gasolina Hoje'],
    2 => ['slug' => 'gasolina/aditivada',  'nome' => 'Gasolina aditivada',  'titulo' => 'Preço da Gasolina Aditivada Hoje'],
    3 => ['slug' => 'alcool',              'nome' => 'Álcool',              'titulo' => 'Preço do Álcool (Etanol) Hoje'],
    4 => ['slug' => 'diesel/comum',        'nome' => 'Diesel comum',        'titulo' => 'Preço do Diesel Hoje'],
    5 => ['slug' => 'diesel/aditivado',    'nome' => 'Diesel aditivado',    'titulo' => 'Preço do Diesel Aditivado Hoje'],
    6 => ['slug' => 'gnv',                 'nome' => 'GNV',                 'titulo' => 'Preço do GNV Hoje'],
];

$caminho = $_SERVER['REQUEST_URI'] ?? '';
$codInicial = 1;
if (strpos($caminho, '/gasolina/aditivada') !== false)      $codInicial = 2;
elseif (strpos($caminho, '/alcool') !== false)              $codInicial = 3;
elseif (strpos($caminho, '/diesel/comum') !== false)        $codInicial = 4;
elseif (strpos($caminho, '/diesel/aditivado') !== false)    $codInicial = 5;
elseif (strpos($caminho, '/gnv') !== false)                 $codInicial = 6;

$rota      = $rotas[$codInicial];
$ehHome    = ($codInicial === 1 && strpos($caminho, '/gasolina/comum') === false);
$seoNome   = $rota['nome'];
$seoTitulo = $rota['titulo'] . ' em Maceió e Alagoas | ALEQUIZÃO';
$seoDesc   = 'Veja o preço d' . ($codInicial === 3 ? 'o álcool' : ($codInicial >= 4 && $codInicial <= 5 ? 'o diesel' : ($codInicial === 6 ? 'o GNV' : 'a gasolina'))) .
             ' hoje em Maceió e em Alagoas. Compare os postos mais baratos perto de você, com dados oficiais da SEFAZ-AL atualizados todo dia.';
// Gasolina comum e a propria home: as duas URLs apontam para o mesmo canonical.
$seoUrl    = 'https://alequizao.com/gasolina/' . ($codInicial === 1 ? '' : $rota['slug']);
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($seoTitulo, ENT_QUOTES, 'UTF-8') ?></title>
    <meta name="description" content="<?= htmlspecialchars($seoDesc, ENT_QUOTES, 'UTF-8') ?>">
    <meta name="keywords" content="preço da gasolina hoje, gasolina mais barata em maceió, preço do combustível em alagoas, posto mais barato maceió, álcool, diesel, gnv, sefaz alagoas, economiza alagoas">
    <meta name="author" content="Alex Junior Calado">
    <meta property="og:title" content="<?= htmlspecialchars($seoTitulo, ENT_QUOTES, 'UTF-8') ?>">
    <meta property="og:description" content="Compare o preço da gasolina, álcool, diesel e GNV nos postos de Maceió e Alagoas. Dados oficiais da SEFAZ-AL.">
    <meta property="og:type" content="website">
    <meta property="og:url" content="<?= $seoUrl ?>">
    <meta property="og:image" content="https://alequizao.com/gasolina/icons/icon-512.png">
    <meta name="twitter:card" content="summary_large_image">
    <meta name="theme-color" content="#3b82f6">
    <link rel="canonical" href="<?= $seoUrl ?>">
    <link rel="icon" href="/gasolina/favicon.ico" sizes="48x48">
    <link rel="icon" href="/gasolina/favicon.svg" type="image/svg+xml">
    <link rel="apple-touch-icon" href="/gasolina/icons/icon-180.png">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-title" content="ALEQUIZÃO">
    <link rel="manifest" href="/gasolina/manifest.webmanifest">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/leaflet/1.9.4/leaflet.min.css">
    <script src="https://cdnjs.cloudflare.com/ajax/libs/leaflet/1.9.4/leaflet.min.js" defer></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/leaflet.markercluster/1.5.3/MarkerCluster.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/leaflet.markercluster/1.5.3/MarkerCluster.Default.min.css">
    <script src="https://cdnjs.cloudflare.com/ajax/libs/leaflet.markercluster/1.5.3/leaflet.markercluster.min.js" defer></script>
    <link rel="preconnect" href="https://cdn.tailwindcss.com">
    <link rel="preconnect" href="https://cdnjs.cloudflare.com" crossorigin>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap');
        
        body {
            font-family: 'Poppins', sans-serif;
            background: linear-gradient(135deg, #f5f7fa 0%, #c3cfe2 100%);
            min-height: 100vh;
        }
        
        .fuel-card {
            transition: all 0.3s ease;
            box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.1), 0 4px 6px -2px rgba(0, 0, 0, 0.05);
        }
        
        .fuel-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.1), 0 10px 10px -5px rgba(0, 0, 0, 0.04);
        }
        
        .pulse {
            animation: pulse 2s infinite;
        }
        
        @keyframes pulse {
            0% { transform: scale(1); }
            50% { transform: scale(1.05); }
            100% { transform: scale(1); }
        }
        
        .gradient-text {
            background: linear-gradient(90deg, #3b82f6 0%, #10b981 100%);
            -webkit-background-clip: text;
            background-clip: text;
            color: transparent;
        }
        
        /* Respiro no topo ao pular para uma secao pelo menu */
        #inicio, #combustiveis, #sobre { scroll-margin-top: 16px; }
        html { scroll-behavior: smooth; }

        /* Custom scrollbar */
        ::-webkit-scrollbar {
            width: 8px;
        }
        
        ::-webkit-scrollbar-track {
            background: #f1f1f1;
            border-radius: 10px;
        }
        
        ::-webkit-scrollbar-thumb {
            background: #888;
            border-radius: 10px;
        }
        
        ::-webkit-scrollbar-thumb:hover {
            background: #555;
        }
    </style>
</head>
<body class="antialiased">
    <!-- Header -->
    <header class="bg-white shadow-sm">
        <div class="container mx-auto px-4 py-6 flex justify-between items-center">
            <a href="#inicio" onclick="irPara('inicio', event)" class="flex items-center space-x-2 cursor-pointer" aria-label="Voltar ao início">
                <i class="fas fa-gas-pump text-3xl text-blue-500"></i>
                <span class="text-2xl font-bold gradient-text">ALEQUIZÃO</span>
            </a>
            <div class="hidden md:flex space-x-6">
                <a href="#inicio" onclick="irPara('inicio', event)" class="text-gray-600 hover:text-blue-500 transition">Início</a>
                <a href="#combustiveis" onclick="irPara('combustiveis', event)" class="text-gray-600 hover:text-blue-500 transition">Combustíveis</a>
                <a href="#" onclick="abrirMapa(event)" class="text-gray-600 hover:text-blue-500 transition">Mapa</a>
                <a href="#sobre" onclick="irPara('sobre', event)" class="text-gray-600 hover:text-blue-500 transition">Sobre</a>
                <a href="/gasolina/api-docs" class="text-gray-600 hover:text-blue-500 transition">API</a>
            </div>
            <button id="btnMenuMobile" type="button" onclick="alternarMenuMobile()"
                    aria-label="Abrir menu" aria-expanded="false" aria-controls="menuMobile"
                    class="md:hidden text-gray-600 p-2 -mr-2">
                <i id="iconeMenuMobile" class="fas fa-bars text-2xl"></i>
            </button>
        </div>

        <!-- Menu mobile -->
        <nav id="menuMobile" class="hidden md:hidden border-t border-gray-100 bg-white">
            <a href="#inicio" onclick="irPara('inicio', event)" class="block px-6 py-4 text-gray-700 hover:bg-blue-50 hover:text-blue-600 transition border-b border-gray-50">
                <i class="fas fa-house w-5 mr-2 text-blue-500"></i>Início
            </a>
            <a href="#combustiveis" onclick="irPara('combustiveis', event)" class="block px-6 py-4 text-gray-700 hover:bg-blue-50 hover:text-blue-600 transition border-b border-gray-50">
                <i class="fas fa-gas-pump w-5 mr-2 text-blue-500"></i>Combustíveis
            </a>
            <a href="#" onclick="fecharMenuMobile(); abrirMapa(event)" class="block px-6 py-4 text-gray-700 hover:bg-blue-50 hover:text-blue-600 transition border-b border-gray-50">
                <i class="fas fa-map-marked-alt w-5 mr-2 text-green-500"></i>Mapa
            </a>
            <a href="#sobre" onclick="irPara('sobre', event)" class="block px-6 py-4 text-gray-700 hover:bg-blue-50 hover:text-blue-600 transition border-b border-gray-50">
                <i class="fas fa-circle-info w-5 mr-2 text-blue-500"></i>Sobre
            </a>
            <a href="/gasolina/api-docs" class="block px-6 py-4 text-gray-700 hover:bg-blue-50 hover:text-blue-600 transition">
                <i class="fas fa-code w-5 mr-2 text-green-500"></i>API e dados abertos
            </a>
        </nav>
    </header>

    <script>
        function alternarMenuMobile() {
            var menu = document.getElementById('menuMobile');
            var botao = document.getElementById('btnMenuMobile');
            var icone = document.getElementById('iconeMenuMobile');
            var aberto = !menu.classList.contains('hidden');
            menu.classList.toggle('hidden', aberto);
            botao.setAttribute('aria-expanded', String(!aberto));
            icone.className = aberto ? 'fas fa-bars text-2xl' : 'fas fa-times text-2xl';
        }
        function irPara(id, ev) {
            if (ev) ev.preventDefault();
            fecharMenuMobile();
            const alvo = document.getElementById(id);
            if (alvo) alvo.scrollIntoView({ behavior: 'smooth', block: 'start' });
        }
        function fecharMenuMobile() {
            var menu = document.getElementById('menuMobile');
            if (menu && !menu.classList.contains('hidden')) alternarMenuMobile();
        }
    </script>

    <!-- Hero Section -->
    <section id="inicio" class="py-16 px-4">
        <div class="container mx-auto max-w-6xl">
            <div class="flex flex-col md:flex-row items-center">
                <div class="md:w-1/2 mb-10 md:mb-0">
                    <h1 class="text-4xl md:text-5xl font-bold text-gray-800 leading-tight mb-6">
                        <?= $codInicial === 1 ? 'Preço da' : (in_array($codInicial, [3,4,5,6]) ? 'Preço do' : 'Preço da') ?>
                        <span class="gradient-text"><?= htmlspecialchars(mb_strtolower($seoNome), ENT_QUOTES, 'UTF-8') ?> hoje</span> em Maceió e Alagoas
                    </h1>
                    <p class="text-lg text-gray-600 mb-8">
                        Compare gasolina, álcool, diesel e GNV nos postos perto de você. Dados oficiais da SEFAZ-AL, atualizados todo dia.
                    </p>
                    <div class="flex space-x-4">
                        <button onclick="abrirMapa(event)" class="bg-blue-500 hover:bg-blue-600 text-white px-6 py-3 rounded-lg font-medium transition transform hover:scale-105 shadow-md">
                            <i class="fas fa-map-marker-alt mr-2"></i> Ver no Mapa
                        </button>
                        <button onclick="irPara('sobre', event)" class="bg-gray-100 hover:bg-gray-200 text-gray-800 px-6 py-3 rounded-lg font-medium transition transform hover:scale-105 shadow-md">
                            <i class="fas fa-info-circle mr-2"></i> Saiba Mais
                        </button>
                    </div>
                </div>
                <div class="md:w-1/2 flex justify-center">
                    <div class="relative">
                        <div class="w-64 h-64 md:w-80 md:h-80 bg-blue-100 rounded-full flex items-center justify-center pulse">
                            <i class="fas fa-gas-pump text-6xl md:text-8xl text-blue-500"></i>
                        </div>
                        <div class="absolute -bottom-5 -left-5 bg-white p-4 rounded-xl shadow-lg">
                            <div class="text-center">
                                <p class="text-sm text-gray-500">Preço médio</p>
                                <p class="text-2xl font-bold text-blue-500" id="avg-price">R$ 5,89</p>
                                <p class="text-xs text-gray-400" id="avg-fuel-type">Gasolina comum</p>
                            </div>
                        </div>
                        <div class="absolute -top-5 -right-5 bg-white p-4 rounded-xl shadow-lg">
                            <div class="text-center">
                                <p class="text-sm text-gray-500">Economize até</p>
                                <p class="text-2xl font-bold text-green-500" id="max-save">R$ 0,45/L</p>
                                <p class="text-xs text-gray-400">Comparando postos</p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- Fuel Selector Section -->
    <section id="combustiveis" class="py-12 bg-white">
        <div class="container mx-auto max-w-4xl px-4">
            <div class="text-center mb-12">
                <h2 class="text-3xl font-bold text-gray-800 mb-4">Consulta de Preços</h2>
                <p class="text-lg text-gray-600 max-w-2xl mx-auto">
                    Selecione o tipo de combustível para ver os preços atualizados dos postos próximos a você.
                </p>
            </div>
            
            <div class="bg-gradient-to-r from-blue-50 to-green-50 p-8 rounded-2xl shadow-md">
                <div class="flex flex-col md:flex-row items-center justify-between mb-8">
                    <div class="mb-4 md:mb-0">
                        <label for="tipoCombustivel" class="block text-lg font-medium text-gray-700 mb-2">
                            <i class="fas fa-filter mr-2 text-blue-500"></i> Tipo de Combustível
                        </label>
                        <div class="relative">
                            <select id="tipoCombustivel" onchange="mudouCombustivel()"
                                    class="appearance-none bg-white border border-gray-300 rounded-lg py-3 px-4 pr-8 w-full md:w-64 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition">
                                <option value="1">Gasolina comum</option>
                                <option value="2">Gasolina aditivada</option>
                                <option value="3">Álcool</option>
                                <option value="4">Diesel comum</option>
                                <option value="5">Diesel aditivado</option>
                                <option value="6">Gás natural (GNV)</option>
                            </select>
                            <div class="pointer-events-none absolute inset-y-0 right-0 flex items-center px-2 text-gray-700">
                                <i class="fas fa-chevron-down"></i>
                            </div>
                        </div>
                    </div>
                    <div class="flex items-center space-x-2">
                        <i class="fas fa-sync-alt text-blue-500"></i>
                        <span class="text-sm text-gray-600" id="update-time">Atualizado há 15 minutos</span>
                    </div>
                </div>
                
                <!-- Filter by Neighborhood -->
                <div id="bairro-filter-container" class="hidden mb-6 bg-white p-4 rounded-lg border border-gray-200 shadow-sm">
                    <label for="filtroBairro" class="block text-sm font-medium text-gray-700 mb-2">
                        <i class="fas fa-map-marker-alt mr-1 text-red-500"></i> Filtrar por Bairro
                    </label>
                    <div class="relative inline-block w-full md:w-auto">
                        <select id="filtroBairro" onchange="aplicarFiltroBairro()" class="appearance-none bg-white border border-gray-300 rounded-lg py-2 px-4 pr-10 w-full md:w-64 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition text-sm">
                            <option value="">Todos os bairros</option>
                        </select>
                        <div class="pointer-events-none absolute inset-y-0 right-0 flex items-center px-3 text-gray-500">
                            <i class="fas fa-chevron-down"></i>
                        </div>
                    </div>
                </div>
                
                <!-- Loading Animation -->
                <div id="loading-icon" class="flex flex-col items-center justify-center py-12 hidden">
                    <div class="w-16 h-16 border-4 border-blue-500 border-t-transparent rounded-full animate-spin mb-4"></div>
                    <p class="text-gray-600">Buscando os melhores preços...</p>
                </div>
                
                <!-- Error Message -->
                <div id="error-message" class="hidden bg-red-100 border-l-4 border-red-500 text-red-700 p-4 mb-6 rounded">
                    <div class="flex items-center">
                        <i class="fas fa-exclamation-circle mr-2"></i>
                        <p id="error-text"></p>
                    </div>
                </div>
                
                <!-- Modal de Histórico -->
    <div id="historicoModal" class="fixed inset-0 bg-gray-900 bg-opacity-60 z-50 hidden flex items-center justify-center p-4 backdrop-blur-sm transition-opacity duration-300">
        <div class="bg-white rounded-2xl shadow-2xl w-full max-w-md overflow-hidden transform scale-95 transition-all duration-300" id="historicoModalContent">
            <!-- Header Modal -->
            <div class="px-6 py-4 border-b border-gray-100 flex justify-between items-center bg-gray-50/80">
                <h3 class="text-lg font-bold text-gray-800 flex items-center">
                    <i class="fas fa-history text-blue-500 mr-2"></i> Evolução de Preços
                </h3>
                <button onclick="fecharModalHistorico()" class="text-gray-400 hover:text-red-500 hover:bg-red-50 p-2 rounded-full transition-colors focus:outline-none">
                    <i class="fas fa-times text-xl"></i>
                </button>
            </div>
            
            <!-- Body Modal -->
            <div class="p-6">
                <div class="flex items-start justify-between mb-4 pb-3 border-b border-gray-100/60">
                    <div>
                        <div id="historicoPostoNome" class="text-lg text-gray-800 font-bold uppercase tracking-tight">Posto Local</div>
                        <div id="historicoCombustivelCor" class="text-xs uppercase font-medium bg-blue-100 text-blue-700 px-2 py-0.5 rounded inline-block mt-1">Produto</div>
                    </div>
                </div>
                
                <div class="overflow-y-auto max-h-64 pr-1 snap-y custom-scrollbar">
                    <table class="w-full text-left border-collapse">
                        <thead>
                            <tr class="text-xs text-gray-400 uppercase tracking-wide border-b border-gray-100">
                                <th class="pb-2 font-semibold">Data da Coleta</th>
                                <th class="pb-2 font-semibold text-right">Preço</th>
                            </tr>
                        </thead>
                        <tbody id="historicoLista">
                            <!-- Renderizado via JS -->
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <!-- Main App Container -->
                <div id="resultado" class="space-y-6">
                    <!-- Results will be inserted here by JavaScript -->
                </div>
                
                <!-- No Results Message -->
                <div id="no-results" class="hidden text-center py-12">
                    <i class="fas fa-exclamation-triangle text-4xl text-yellow-500 mb-4"></i>
                    <h3 class="text-xl font-semibold text-gray-700 mb-2">Nenhum resultado encontrado</h3>
                    <p class="text-gray-600">Não encontramos postos com o combustível selecionado na sua região.</p>
                </div>
            </div>
        </div>
    </section>

    <!-- Features Section -->
    <section id="sobre" class="py-16 bg-gray-50">
        <div class="container mx-auto px-4">
            <div class="text-center mb-12">
                <h2 class="text-3xl font-bold text-gray-800 mb-4">Por que usar o ALEQUIZÃO?</h2>
                <p class="text-lg text-gray-600 max-w-2xl mx-auto">
                    Nossa plataforma oferece as melhores ferramentas para você economizar no abastecimento.
                </p>
            </div>
            
            <div class="grid grid-cols-1 md:grid-cols-3 gap-8">
                <div class="bg-white p-8 rounded-xl shadow-md hover:shadow-lg transition">
                    <div class="w-16 h-16 bg-blue-100 rounded-full flex items-center justify-center mb-6">
                        <i class="fas fa-bolt text-2xl text-blue-500"></i>
                    </div>
                    <h3 class="text-xl font-semibold mb-3">Atualização em tempo real</h3>
                    <p class="text-gray-600">
                        Preços atualizados a cada 15 minutos diretamente dos postos cadastrados.
                    </p>
                </div>
                
                <div class="bg-white p-8 rounded-xl shadow-md hover:shadow-lg transition">
                    <div class="w-16 h-16 bg-green-100 rounded-full flex items-center justify-center mb-6">
                        <i class="fas fa-map-marked-alt text-2xl text-green-500"></i>
                    </div>
                    <h3 class="text-xl font-semibold mb-3">Mapa interativo</h3>
                    <p class="text-gray-600">
                        Visualize no mapa todos os postos próximos com seus preços e rotas de acesso.
                    </p>
                </div>
                
                <div class="bg-white p-8 rounded-xl shadow-md hover:shadow-lg transition">
                    <div class="w-16 h-16 bg-purple-100 rounded-full flex items-center justify-center mb-6">
                        <i class="fas fa-chart-line text-2xl text-purple-500"></i>
                    </div>
                    <h3 class="text-xl font-semibold mb-3">Histórico de preços</h3>
                    <p class="text-gray-600">
                        Acompanhe a variação dos preços e escolha o melhor momento para abastecer.
                    </p>
                </div>
            </div>
        </div>
    </section>

    <!-- Footer -->
    <footer class="bg-gray-800 text-white py-12">
        <div class="container mx-auto px-4">
            <div class="grid grid-cols-1 md:grid-cols-4 gap-8">
                <div>
                    <div class="flex items-center mb-4">
                        <i class="fas fa-gas-pump text-2xl text-blue-400 mr-2"></i>
                        <span class="text-xl font-bold">ALEQUIZÃO</span>
                    </div>
                    <p class="text-gray-400">
                        A plataforma mais completa para consulta de preços de combustíveis no Brasil.
                    </p>
                    <div class="flex space-x-4 mt-6">
                        <a href="#" class="text-gray-400 hover:text-white transition">
                            <i class="fab fa-facebook-f"></i>
                        </a>
                        <a href="#" class="text-gray-400 hover:text-white transition">
                            <i class="fab fa-twitter"></i>
                        </a>
                        <a href="#" class="text-gray-400 hover:text-white transition">
                            <i class="fab fa-instagram"></i>
                        </a>
                    </div>
                </div>
                
                <div>
                    <h4 class="text-lg font-semibold mb-4">Combustíveis</h4>
                    <ul class="space-y-2">
                        <li><a href="#" class="text-gray-400 hover:text-white transition">Gasolina</a></li>
                        <li><a href="#" class="text-gray-400 hover:text-white transition">Álcool</a></li>
                        <li><a href="#" class="text-gray-400 hover:text-white transition">Diesel</a></li>
                        <li><a href="#" class="text-gray-400 hover:text-white transition">GNV</a></li>
                    </ul>
                </div>
                
                <div>
                    <h4 class="text-lg font-semibold mb-4">Links Úteis</h4>
                    <ul class="space-y-2">
                        <li><a href="#" class="text-gray-400 hover:text-white transition">Postos parceiros</a></li>
                        <li><a href="#" class="text-gray-400 hover:text-white transition">Como funciona</a></li>
                        <li><a href="#" class="text-gray-400 hover:text-white transition">Dicas de economia</a></li>
                        <li><a href="#" class="text-gray-400 hover:text-white transition">Blog</a></li>
                    </ul>
                </div>
                
                <div>
                    <h4 class="text-lg font-semibold mb-4">Contato</h4>
                    <ul class="space-y-2">
                        <li class="flex items-center">
                            <i class="fas fa-envelope text-gray-400 mr-2"></i>
                            <span class="text-gray-400">alequizao.dev@gmail.com</span>
                        </li>
                        <li class="flex items-center">
                            <i class="fas fa-phone text-gray-400 mr-2"></i>
                            <span class="text-gray-400">(82) 98871-7072</span>
                        </li>
                        <li class="flex items-center">
                            <i class="fas fa-map-marker-alt text-gray-400 mr-2"></i>
                            <span class="text-gray-400">Maceió, AL</span>
                        </li>
                    </ul>
                </div>
            </div>
            
            <div class="border-t border-gray-700 mt-12 pt-8 text-center text-gray-400">
                <p>&copy; <?= date('Y') ?> ALEQUIZÃO. Todos os direitos reservados.</p>
                <p class="mt-2 text-sm">
                    <a href="/gasolina/api-docs" class="text-blue-400 hover:text-blue-300">API pública e dados abertos</a>
                    <span class="text-gray-600 mx-2">·</span>
                    <span class="text-gray-500">Preços da SEFAZ-AL</span>
                </p>
            </div>
        </div>
    </footer>
    <?php
    // ---- Conteudo server-side para buscadores: os postos mais baratos ja no HTML ----
    // Sem isto a pagina chega vazia ao Google (todo o conteudo vinha so por JavaScript).
    $seoCodNomes = [1 => 'Gasolina comum', 2 => 'Gasolina aditivada', 3 => 'Álcool',
                    4 => 'Diesel comum', 5 => 'Diesel aditivado', 6 => 'GNV'];
    $seoLista = [];
    $seoArquivo = __DIR__ . "/cache/v2_combustivel_{$codInicial}_lat-9.64_lon-35.72_raio15.json";
    if (file_exists($seoArquivo)) {
        $seoDados = json_decode(file_get_contents($seoArquivo), true);
        if (is_array($seoDados)) {
            usort($seoDados, function ($a, $b) {
                return $a['valUnitarioUltimaVenda'] <=> $b['valUnitarioUltimaVenda'];
            });
            $seoLista = array_slice($seoDados, 0, 10);
        }
    }
    if ($seoLista):
    ?>
    <section class="py-12 bg-white border-t border-gray-100">
        <div class="container mx-auto px-4 max-w-4xl">
            <h2 class="text-2xl font-bold text-gray-800 mb-2"><?= htmlspecialchars($seoNome, ENT_QUOTES, 'UTF-8') ?> mais barat<?= in_array($codInicial, [3,4,5,6]) ? 'o' : 'a' ?> em Maceió hoje</h2>
            <p class="text-gray-500 mb-6 text-sm">
                Os 10 postos com o menor preço de <?= htmlspecialchars(mb_strtolower($seoNome), ENT_QUOTES, 'UTF-8') ?> registrados na SEFAZ-AL
                (atualizado em <?= date('d/m/Y \à\s H:i', filemtime($seoArquivo)) ?>).
            </p>
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="text-left text-gray-500 border-b border-gray-200">
                            <th class="py-2 pr-2">#</th>
                            <th class="py-2 pr-2">Posto</th>
                            <th class="py-2 pr-2">Bairro</th>
                            <th class="py-2 text-right">Preço</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($seoLista as $i => $posto): ?>
                        <tr class="border-b border-gray-50">
                            <td class="py-2 pr-2 text-gray-400"><?= $i + 1 ?></td>
                            <td class="py-2 pr-2 font-medium text-gray-800">
                                <a class="hover:text-blue-600 hover:underline" href="/gasolina/posto/<?= htmlspecialchars($posto['numCNPJ'], ENT_QUOTES, 'UTF-8') ?>">
                                    <?= htmlspecialchars($posto['nomFantasia'] ?: $posto['nomRazaoSocial'], ENT_QUOTES, 'UTF-8') ?>
                                </a>
                            </td>
                            <td class="py-2 pr-2 text-gray-500">
                                <?= htmlspecialchars($posto['nomBairro'] ?: $posto['nomMunicipio'], ENT_QUOTES, 'UTF-8') ?>
                            </td>
                            <td class="py-2 text-right font-bold text-green-600">
                                R$ <?= number_format((float)$posto['valUnitarioUltimaVenda'], 2, ',', '.') ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <p class="text-xs text-gray-400 mt-4">
                Preços informados pelos próprios postos à SEFAZ-AL por meio da nota fiscal eletrônica.
                Use a consulta acima para ver álcool, diesel e GNV e os postos mais perto de você.
            </p>
        </div>
    </section>

    <?php
    // ---- Dados estruturados (schema.org) para resultados ricos no Google ----
    $seoItens = [];
    foreach ($seoLista as $i => $posto) {
        $seoItens[] = [
            '@type' => 'ListItem',
            'position' => $i + 1,
            'item' => [
                '@type' => 'GasStation',
                'name' => $posto['nomFantasia'] ?: $posto['nomRazaoSocial'],
                'address' => [
                    '@type' => 'PostalAddress',
                    'streetAddress' => trim(($posto['nomLogradouro'] ?? '') . ' ' . ($posto['numImovel'] ?? '')),
                    'addressLocality' => $posto['nomMunicipio'] ?: 'Maceió',
                    'addressRegion' => 'AL',
                    'addressCountry' => 'BR',
                ],
                'geo' => [
                    '@type' => 'GeoCoordinates',
                    'latitude' => $posto['numLatitude'],
                    'longitude' => $posto['numLongitude'],
                ],
                'makesOffer' => [
                    '@type' => 'Offer',
                    'itemOffered' => ['@type' => 'Product', 'name' => $seoNome],
                    'price' => number_format((float)$posto['valUnitarioUltimaVenda'], 2, '.', ''),
                    'priceCurrency' => 'BRL',
                ],
            ],
        ];
    }
    $seoSchema = [
        '@context' => 'https://schema.org',
        '@graph' => [
            [
                '@type' => 'WebSite',
                'name' => 'ALEQUIZÃO',
                'url' => 'https://alequizao.com/gasolina/',
                'inLanguage' => 'pt-BR',
                'description' => 'Consulta do preço da gasolina, álcool, diesel e GNV em Maceió e Alagoas, com dados da SEFAZ-AL.',
            ],
            ['@type' => 'ItemList', 'name' => 'Postos com ' . mb_strtolower($seoNome) . ' mais barata em Maceió', 'itemListElement' => $seoItens],
            [
                '@type' => 'FAQPage',
                'mainEntity' => [
                    [
                        '@type' => 'Question',
                        'name' => 'Qual o preço d' . (in_array($codInicial, [3,4,5,6]) ? 'o ' : 'a ') . mb_strtolower($seoNome) . ' hoje em Maceió?',
                        'acceptedAnswer' => ['@type' => 'Answer', 'text' =>
                            'Hoje ' . mb_strtolower($seoNome) . ' mais barat' . (in_array($codInicial, [3,4,5,6]) ? 'o' : 'a') . ' em Maceió está a R$ ' .
                            number_format((float)$seoLista[0]['valUnitarioUltimaVenda'], 2, ',', '.') .
                            ' no posto ' . ($seoLista[0]['nomFantasia'] ?: $seoLista[0]['nomRazaoSocial']) .
                            '. Os preços vêm da SEFAZ-AL e são atualizados todos os dias.'],
                    ],
                    [
                        '@type' => 'Question',
                        'name' => 'De onde vêm os preços dos combustíveis?',
                        'acceptedAnswer' => ['@type' => 'Answer', 'text' =>
                            'Os preços são os declarados pelos próprios postos à Secretaria da Fazenda de Alagoas (SEFAZ-AL) nas notas fiscais eletrônicas, pelo programa Economiza Alagoas.'],
                    ],
                    [
                        '@type' => 'Question',
                        'name' => 'Como achar o posto mais barato perto de mim?',
                        'acceptedAnswer' => ['@type' => 'Answer', 'text' =>
                            'Permita o acesso à sua localização e o site ordena os postos pelo preço, mostrando a distância até cada um. No mapa dá para ver todos os postos com o preço em cada ponto.'],
                    ],
                ],
            ],
        ],
    ];
    ?>
    <script type="application/ld+json"><?= json_encode($seoSchema, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?></script>
    <?php endif; ?>

    <!-- Initial Load Skeleton (SSR data injection point) -->
    <?php
    $injectData = 'null';
    // $codInicial ja foi definido no topo do arquivo (roteamento por combustivel)
    
    // Check if we have Maceió cache for this fuel
    $ssrCacheFile = __DIR__ . "/cache/v2_combustivel_{$codInicial}_lat-9.64_lon-35.72_raio15.json";
    if (file_exists($ssrCacheFile) && (time() - filemtime($ssrCacheFile)) < (60 * 60)) {
        $injectData = file_get_contents($ssrCacheFile);
    }
    ?>
    <script>
        window.INITIAL_DATA = <?php echo $injectData; ?>;
        window.isSSRLoaded = false;
        <?php
        $basePath = dirname($_SERVER['SCRIPT_NAME']);
        if ($basePath == '/' || $basePath == '\\') $basePath = '';
        ?>
        const BASE_PATH = '<?php echo $basePath; ?>';
        const API_URL = BASE_PATH + '/index.php?consulta=precos';
        
        const FUEL_TYPES = {
            1: 'Gasolina comum',
            2: 'Gasolina aditivada',
            3: 'Álcool',
            4: 'Diesel comum',
            5: 'Diesel aditivado',
            6: 'Gás natural (GNV)'
        };
        
        const ID_TO_SLUG = {
            1: BASE_PATH + '/gasolina/comum',
            2: BASE_PATH + '/gasolina/aditivada',
            3: BASE_PATH + '/alcool',
            4: BASE_PATH + '/diesel/comum',
            5: BASE_PATH + '/diesel/aditivado',
            6: BASE_PATH + '/gnv'
        };
        
        const SLUG_TO_ID = Object.entries(ID_TO_SLUG).reduce((acc, [key, val]) => {
            acc[val] = parseInt(key);
            return acc;
        }, {});
        
        const CURRENT_LOCATION = {
            latitude: -9.6432331,
            longitude: -35.7190686,
            radius: 15
        };
        
        let currentFuelData = [];
        
        function formatPrice(price) {
            return parseFloat(price).toLocaleString('pt-BR', {
                style: 'currency',
                currency: 'BRL',
                minimumFractionDigits: 2,
                maximumFractionDigits: 2
            });
        }
        
        function formatDate(apiDate) {
            const date = new Date(apiDate);
            return date.toLocaleString('pt-BR', {
                day: '2-digit',
                month: '2-digit',
                year: 'numeric',
                hour: '2-digit',
                minute: '2-digit'
            });
        }
        
        function calculateDistance(lat1, lon1, lat2, lon2) {
            const R = 6371;
            const dLat = (lat2 - lat1) * Math.PI / 180;
            const dLon = (lon2 - lon1) * Math.PI / 180;
            const a = 
                Math.sin(dLat/2) * Math.sin(dLat/2) +
                Math.cos(lat1 * Math.PI / 180) * Math.cos(lat2 * Math.PI / 180) * 
                Math.sin(dLon/2) * Math.sin(dLon/2);
            const c = 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1-a));
            return (R * c).toFixed(1);
        }
        
        function getFuelTypeName(id) {
            return FUEL_TYPES[id] || 'Combustível';
        }
        
        function compartilharPreco(posto, produto, preco, linkMapa) {
            const siteUrl = window.location.href.split('?')[0];
            const texto = `🚘 Encontrei um preço top no *${posto}*!\n⛽ ${produto} por apenas *${preco}*.\n📍 Rota no Mapa: ${linkMapa}\n\n🔍 Pesquise e economize acessando o *ALEQUIZÃO*:\n👉 ${siteUrl}`;
            
            if (navigator.share) {
                navigator.share({
                    title: 'ALEQUIZÃO - Melhor Preço Encontrado!',
                    text: texto
                }).catch((error) => console.log('Erro ao compartilhar:', error));
            } else {
                const whatsappUrl = `https://api.whatsapp.com/send?text=${encodeURIComponent(texto)}`;
                window.open(whatsappUrl, '_blank');
            }
        }
        
        function abrirModalHistorico(cnpj) {
            const station = currentFuelData.find(s => s.numCNPJ === cnpj);
            if (!station) return;
            
            const tipoCombustivelID = document.getElementById("tipoCombustivel").value;
            document.getElementById('historicoPostoNome').textContent = station.nomFantasia || station.nomRazaoSocial;
            document.getElementById('historicoCombustivelCor').textContent = getFuelTypeName(tipoCombustivelID);
            
            const lista = document.getElementById('historicoLista');
            
            if (station.historico && station.historico.length > 0) {
                const arrInverso = [...station.historico].reverse();
                
                const rows = arrInverso.map((entry, index) => {
                    const dataObj = new Date(entry.date);
                    const dataStr = dataObj.toLocaleDateString('pt-BR') + ' às ' + dataObj.toLocaleTimeString('pt-BR', {hour: '2-digit', minute:'2-digit'});
                    
                    const isLatest = index === 0;
                    const textClass = isLatest ? 'text-gray-900 font-bold' : 'text-gray-600';
                    const icon = isLatest ? ' <span class="align-middle inline-flex items-center justify-center bg-blue-100 text-blue-600 text-[9px] font-bold px-1.5 py-0.5 rounded cursor-default ml-1">ATUAL</span>' : '';
                    
                    let tendenciaIco = '';
                    if (!isLatest && arrInverso[index - 1]) {
                         const futuro = arrInverso[index - 1].price;
                         const atualNaLinha = entry.price;
                         if (futuro > atualNaLinha) {
                             tendenciaIco = ' <i class="fas fa-arrow-trend-up text-[10px] text-red-500/80 ml-1"></i>';
                         } else if (futuro < atualNaLinha) {
                             tendenciaIco = ' <i class="fas fa-arrow-trend-down text-[10px] text-green-500/80 ml-1"></i>';
                         }
                    }

                    return `
                    <tr class="border-b border-gray-50 hover:bg-blue-50/40 transition-colors snap-start">
                        <td class="py-3 text-[13px] text-gray-500">${dataStr}</td>
                        <td class="py-3 text-right text-sm ${textClass}">${formatPrice(entry.price)}${icon}${tendenciaIco}</td>
                    </tr>`;
                }).join('');
                lista.innerHTML = rows;
            } else {
                lista.innerHTML = '<tr><td colspan="2" class="py-6 text-center text-gray-400 text-sm">Nenhum histórico estruturado disponível.</td></tr>';
            }
            
            const modal = document.getElementById('historicoModal');
            const content = document.getElementById('historicoModalContent');
            modal.classList.remove('hidden');
            setTimeout(() => {
                content.classList.remove('scale-95');
                content.classList.add('scale-100');
            }, 10);
        }
        
        function fecharModalHistorico() {
            const modal = document.getElementById('historicoModal');
            const content = document.getElementById('historicoModalContent');
            content.classList.remove('scale-100');
            content.classList.add('scale-95');
            setTimeout(() => {
                modal.classList.add('hidden');
            }, 200);
        }

        function showError(message) {
            const errorElement = document.getElementById('error-message');
            const errorText = document.getElementById('error-text');
            
            errorText.textContent = message;
            errorElement.classList.remove('hidden');
            window.scrollTo({ top: 0, behavior: 'smooth' });
            setTimeout(() => {
                errorElement.classList.add('hidden');
            }, 8000);
        }
        
        function updateHeroStats(data) {
            if (!data || data.length === 0) return;
            
            const prices = data.map(item => parseFloat(item.valUnitarioUltimaVenda));
            const avgPrice = prices.reduce((sum, price) => sum + price, 0) / prices.length;
            
            const minPrice = Math.min(...prices);
            const maxPrice = Math.max(...prices);
            const maxSave = (maxPrice - minPrice).toFixed(2);
            
            document.getElementById('avg-price').textContent = formatPrice(avgPrice);
            document.getElementById('avg-fuel-type').textContent = getFuelTypeName(document.getElementById('tipoCombustivel').value);
            document.getElementById('max-save').textContent = `R$ ${maxSave}/L`;
        }
        
        function popularFiltroBairro(data) {
            const filterContainer = document.getElementById('bairro-filter-container');
            const select = document.getElementById('filtroBairro');
            select.innerHTML = '<option value="">Todos os bairros</option>';
            
            if (!data || data.length === 0) {
                filterContainer.classList.add('hidden');
                return;
            }
            
            const bairros = [...new Set(data.map(item => item.nomBairro).filter(Boolean))].sort();
            if (bairros.length > 0) {
                bairros.forEach(bairro => {
                    const option = document.createElement('option');
                    option.value = bairro;
                    option.textContent = bairro;
                    select.appendChild(option);
                });
                
                const urlParams = new URLSearchParams(window.location.search);
                const queryBairro = urlParams.get('bairro');
                if (queryBairro && bairros.includes(queryBairro)) {
                    select.value = queryBairro;
                }
                
                filterContainer.classList.remove('hidden');
            } else {
                filterContainer.classList.add('hidden');
            }
        }
        
        function aplicarFiltroBairro(shouldPushState = true) {
            const bairroSelecionado = document.getElementById('filtroBairro').value;
            
            if (shouldPushState) {
                const tipoCombustivel = document.getElementById("tipoCombustivel").value;
                const slug = ID_TO_SLUG[tipoCombustivel] || window.location.pathname;
                let newUrl = slug;
                if (bairroSelecionado) {
                    newUrl += `?bairro=${encodeURIComponent(bairroSelecionado)}`;
                }
                window.history.pushState({tipo: tipoCombustivel, bairro: bairroSelecionado}, '', newUrl);
            }
            
            if (!bairroSelecionado) {
                renderizarResultados(currentFuelData);
            } else {
                const dadosFiltrados = currentFuelData.filter(item => item.nomBairro === bairroSelecionado);
                renderizarResultados(dadosFiltrados);
            }
        }
        
        function renderizarResultados(dataToRender) {
            if (!dataToRender || dataToRender.length === 0) {
                document.getElementById("resultado").innerHTML = '';
                document.getElementById("no-results").classList.remove('hidden');
                return;
            }
            
            document.getElementById("no-results").classList.add('hidden');
            let resultsHTML = '';
            
            dataToRender.forEach(station => {
                // A SEFAZ não informa coordenada para todos os postos. Sem ela não dá
                // para calcular distância — mostrar um número aqui seria inventar.
                const temCoordenada = !!(station.numLatitude && station.numLongitude);
                const distance = temCoordenada ? calculateDistance(
                    CURRENT_LOCATION.latitude,
                    CURRENT_LOCATION.longitude,
                    station.numLatitude,
                    station.numLongitude
                ) : null;
                
                const googleMapsLink = `https://www.google.com/maps?q=${station.numLatitude},${station.numLongitude}`;
                const address = [
                    station.nomLogradouro,
                    station.numImovel,
                    station.nomBairro,
                    station.nomMunicipio
                ].filter(Boolean).join(', ');
                
                resultsHTML += `
                <div class="fuel-card bg-white rounded-xl p-6">
                    <div class="flex flex-col md:flex-row md:items-center md:justify-between">
                        <div class="mb-4 md:mb-0">
                            <h3 class="text-xl font-semibold text-gray-800 flex items-center">
                                <i class="fas fa-gas-pump text-blue-500 mr-2"></i> ${station.dscProduto}
                            </h3>
                            <p class="text-gray-600 text-sm mt-1">
                                <i class="fas fa-map-marker-alt text-red-500 mr-1"></i> ${station.nomRazaoSocial}
                            </p>
                            <div class="flex items-center mt-4 sm:mt-0">
                                <div class="text-right mr-4 sm:mr-6">
                                    <p class="text-sm text-gray-500">Preço atual</p>
                                    <p class="text-2xl font-bold text-blue-600 leading-none">${formatPrice(station.valUnitarioUltimaVenda)}</p>
                                </div>
                                <div class="flex flex-col sm:flex-row gap-2">
                                    <a href="/gasolina/posto/${station.numCNPJ}" class="bg-gray-100 hover:bg-gray-200 text-gray-600 px-3 py-2 rounded-lg transition text-center shadow-sm whitespace-nowrap flex items-center justify-center" title="Página do posto: preços, histórico e endereço">
                                        <i class="fas fa-store mr-1"></i> Posto
                                    </a>
                                    <button onclick="abrirModalHistorico('${station.numCNPJ}')" class="bg-gray-100 hover:bg-gray-200 text-gray-600 px-3 py-2 rounded-lg transition text-center shadow-sm whitespace-nowrap focus:outline-none focus:ring-2 focus:ring-gray-300 flex items-center justify-center">
                                        <i class="fas fa-history mr-1 text-sm"></i> Histórico
                                    </button>
                                    <a href="${temCoordenada ? googleMapsLink : 'https://www.google.com/maps/search/?api=1&query=' + encodeURIComponent((station.nomFantasia || station.nomRazaoSocial) + ' ' + station.nomBairro + ' ' + station.nomMunicipio)}" target="_blank" class="bg-blue-500 hover:bg-blue-600 text-white px-3 py-2 rounded-lg transition text-center shadow-sm whitespace-nowrap flex items-center justify-center">
                                        <i class="fas fa-route mr-1"></i> Rota
                                    </a>
                                    <button onclick="compartilharPreco('${station.nomFantasia || station.nomRazaoSocial}', '${station.dscProduto}', '${formatPrice(station.valUnitarioUltimaVenda)}', '${googleMapsLink}')" class="bg-green-500 hover:bg-green-600 text-white px-3 py-2 rounded-lg transition text-center shadow-sm whitespace-nowrap flex items-center justify-center">
                                        <i class="fab fa-whatsapp mr-1"></i> Alertar
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="mt-4 pt-4 border-t border-gray-100">
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                            <div>
                                <p class="text-sm text-gray-500">Endereço</p>
                                <p class="text-sm font-medium">${address}</p>
                            </div>
                        </div>
                        <div class="grid grid-cols-1 md:grid-cols-3 gap-4 mt-4">
                            <div>
                                <p class="text-sm text-gray-500">Última atualização</p>
                                <p class="text-sm font-medium">${formatDate(station.dthEmissaoUltimaVenda)}</p>
                            </div>
                            <div>
                                <p class="text-sm text-gray-500">Avaliações</p>
                                <a href="https://www.google.com/maps/search/?api=1&query=${encodeURIComponent((station.nomFantasia || station.nomRazaoSocial) + ' ' + station.numLatitude + ',' + station.numLongitude)}"
                                   target="_blank" rel="noopener" class="text-sm font-medium text-blue-600 hover:underline flex items-center">
                                    <i class="fas fa-star text-yellow-400 mr-1"></i> ver no Google
                                </a>
                            </div>
                            <div>
                                <p class="text-sm text-gray-500">Distância</p>
                                <p class="text-sm font-medium">${temCoordenada ? distance + ' km' : '<span class="text-gray-400">não informada</span>'}</p>
                            </div>
                        </div>
                    </div>
                </div>`;
            });
            
            document.getElementById("resultado").innerHTML = resultsHTML;
        }

        function mudouCombustivel() {
            const tipoCombustivel = document.getElementById("tipoCombustivel").value;
            const slug = ID_TO_SLUG[tipoCombustivel];
            const newUrl = slug ? slug : window.location.pathname;
            window.history.pushState({tipo: tipoCombustivel}, '', newUrl);
            consultarPrecos();
        }

        async function consultarPrecos(silencioso = false) {
            // silencioso = atualizacao automatica em segundo plano: mantem a lista na tela
            if (!silencioso) {
                document.getElementById("loading-icon").classList.remove("hidden");
                document.getElementById("resultado").innerHTML = '';
                document.getElementById("no-results").classList.add('hidden');
                document.getElementById("error-message").classList.add('hidden');
                document.getElementById("bairro-filter-container").classList.add('hidden');
            }
            
            const tipoCombustivel = document.getElementById("tipoCombustivel").value;
            const payload = {
                codTipoCombustivel: parseInt(tipoCombustivel),
                dias: 1,
                latitude: CURRENT_LOCATION.latitude, // -9.64
                longitude: CURRENT_LOCATION.longitude,
                raio: CURRENT_LOCATION.radius // 15
            };
            
            try {
                let data = null;
                
                // Server Side Rendering check for first load ultra-speed
                if (window.INITIAL_DATA && !window.isSSRLoaded) {
                    data = window.INITIAL_DATA;
                    window.isSSRLoaded = true;
                    // Mock a fake artificial delay to smooth transition if needed, or zero delay for speed
                } else {
                    // Regular AJAX Fetch
                    const response = await fetch(API_URL, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json'
                        },
                        body: JSON.stringify(payload)
                    });
                    
                    if (!response.ok) {
                        if (response.status === 503 || response.status === 502) {
                            throw new Error('Os servidores da SEFAZ estão temporariamente indisponíveis.');
                        } else {
                            throw new Error(`Erro ao consultar preços. Código: ${response.status}`);
                        }
                    }
                    data = await response.json();
                }
                
                // Check for API errors
                if (data.error) {
                    throw new Error(data.error);
                }
                
                // Sort by price (ascending)
                data.sort((a, b) => a.valUnitarioUltimaVenda - b.valUnitarioUltimaVenda);
                
                // Update hero section stats
                updateHeroStats(data);
                
                // Save globally and update UI
                currentFuelData = data;
                popularFiltroBairro(data);
                aplicarFiltroBairro(false); // Do not push state on load
                
                // Update timestamp
                const now = new Date();
                document.getElementById("update-time").textContent = `Atualizado em ${now.toLocaleTimeString('pt-BR', {hour: '2-digit', minute: '2-digit'})}`;
                
            } catch (error) {
                console.error('Erro ao buscar preços dos combustíveis:', error);
                showError('Não foi possível atualizar os preços. Tente novamente mais tarde.');
                // Limpar dados visuais para evitar exibição de dados antigos
                document.getElementById('avg-price').textContent = '--';
                document.getElementById('avg-fuel-type').textContent = '';
                document.getElementById('max-save').textContent = '--';
                document.getElementById("resultado").innerHTML = '';
                document.getElementById("no-results").classList.add('hidden');
                document.getElementById("bairro-filter-container").classList.add('hidden');
            } finally {
                // Hide loading state
                document.getElementById("loading-icon").classList.add("hidden");
            }
        }
        
        // Get current location if user allows
        function getCurrentLocation() {
            if (navigator.geolocation) {
                navigator.geolocation.getCurrentPosition(
                    (position) => {
                        // Só aceita a posição se estiver perto de Alagoas. Sem isto, um
                        // desktop com IP de outro estado (ou VPN) gera "4095 km de você"
                        // e a ordenação por distância fica sem sentido.
                        const dist = calculateDistance(
                            -9.6432331, -35.7190686,
                            position.coords.latitude, position.coords.longitude
                        );
                        if (dist <= 300) {
                            CURRENT_LOCATION.latitude = position.coords.latitude;
                            CURRENT_LOCATION.longitude = position.coords.longitude;
                        }
                        consultarPrecos();
                    },
                    (error) => {
                        console.warn('Geolocation error:', error);
                        // Use default location and continue
                        consultarPrecos();
                    }
                );
            } else {
                // Geolocation not supported, use default location
                consultarPrecos();
            }
        }
        
        // Initialize the page
        window.onload = function() {
            // Setup Route Matching
            let path = window.location.pathname;
            for (let slug in SLUG_TO_ID) {
                if (path.endsWith(slug) || path.endsWith(slug + '/')) {
                    document.getElementById('tipoCombustivel').value = SLUG_TO_ID[slug];
                    break;
                }
            }
            
            // Try to get current location, fallback to default if denied
            getCurrentLocation();
            
            // Add event listener for the refresh button
            document.querySelector('.fa-sync-alt').parentNode.addEventListener('click', consultarPrecos);
            
            // Handle browser Back/Forward navigation
            let _ultimoPath = window.location.pathname;
            window.addEventListener('popstate', function() {
                let path = window.location.pathname;
                // Clique em ancora (#inicio, #sobre...) muda so o hash: nao refaz a consulta,
                // senao a lista recarrega e a rolagem se perde.
                if (path === _ultimoPath) return;
                _ultimoPath = path;
                let foundMatch = false;
                for (let slug in SLUG_TO_ID) {
                    if (path.endsWith(slug) || path.endsWith(slug + '/')) {
                        document.getElementById('tipoCombustivel').value = SLUG_TO_ID[slug];
                        foundMatch = true;
                        break;
                    }
                }
                // Automatically re-apply filter from URL parameters if backwards
                consultarPrecos();
            });
        };
    </script>
    <script type="application/ld+json">
    {
      "@context": "https://schema.org",
      "@graph": [
        {
          "@type": "WebApplication",
          "name": "Gasolina mais barata em Maceió - Alequizão",
          "url": "https://alequizao.com/gasolina",
          "description": "Veja o preço da gasolina, etanol e diesel em Maceió em tempo real. Compare postos próximos e economize abastecendo no mais barato.",
          "applicationCategory": "UtilitiesApplication",
          "operatingSystem": "All",
          "offers": {
            "@type": "Offer",
            "price": "0",
            "priceCurrency": "BRL"
          },
          "creator": {
            "@type": "Person",
            "name": "Alequizão"
          },
          "areaServed": {
            "@type": "City",
            "name": "Maceió"
          }
        },
        {
          "@type": "Service",
          "name": "Consulta de preços de combustíveis em Maceió",
          "description": "Serviço online que permite encontrar gasolina mais barata em Maceió com dados atualizados da SEFAZ/AL.",
          "areaServed": {
            "@type": "City",
            "name": "Maceió"
          },
          "provider": {
            "@type": "Person",
            "name": "Alequizão"
          },
          "serviceType": "Consulta de combustível"
        },
        {
          "@type": "LocalBusiness",
          "name": "Alequizão",
          "url": "https://alequizao.com",
          "address": {
            "@type": "PostalAddress",
            "streetAddress": "R. Clodoaldo Alves de Castro, Nº 135",
            "addressLocality": "Maceió",
            "addressRegion": "AL",
            "postalCode": "57071-050",
            "addressCountry": "BR"
          },
          "contactPoint": {
            "@type": "ContactPoint",
            "telephone": "+5582988717072",
            "contactType": "customer support",
            "areaServed": "BR"
          }
        },
        {
          "@type": "Person",
          "name": "Alequizão",
          "alternateName": "Alex Junior Calado",
          "url": "https://alequizao.com",
          "jobTitle": "Desenvolvedor Backend",
          "sameAs": [
            "https://github.com/alequizao",
            "https://instagram.com/alequizao",
            "https://monitoramento.top"
          ]
        }
      ]
    }
    </script>

<!-- ===== Mapa interativo dos postos ===== -->
<div id="mapaModal" class="hidden fixed inset-0 z-50 bg-black/60 flex items-center justify-center p-2 sm:p-4">
  <div class="bg-white w-full h-full sm:h-[85vh] sm:max-w-5xl rounded-none sm:rounded-2xl overflow-hidden flex flex-col shadow-2xl">
    <div class="flex items-center justify-between px-4 py-3 border-b border-gray-100">
      <div>
        <h3 class="font-semibold text-gray-800"><i class="fas fa-map-marked-alt text-green-500 mr-2"></i>Mapa dos postos</h3>
        <p id="mapaSubtitulo" class="text-xs text-gray-500">Carregando...</p>
      </div>
      <button onclick="fecharMapa()" aria-label="Fechar mapa" class="text-gray-400 hover:text-gray-700 text-xl px-2"><i class="fas fa-times"></i></button>
    </div>
    <div id="mapaCanvas" class="flex-1 w-full"></div>
    <div class="px-4 py-2 border-t border-gray-100 text-[11px] text-gray-500 flex items-center gap-3 flex-wrap">
      <span><i class="fas fa-circle text-green-500"></i> mais barato</span>
      <span><i class="fas fa-circle text-blue-500"></i> preco medio</span>
      <span><i class="fas fa-circle text-red-500"></i> mais caro</span>
      <span class="ml-auto">Toque em um posto para ver preco, distancia e rota</span>
    </div>
  </div>
</div>

<script>
  let _mapa = null, _mapaCamada = null, _mapaAberto = false, _timerAuto = null;
  const INTERVALO_AUTO = 3 * 60 * 1000; // atualiza a cada 3 minutos

  function _corPorPreco(valor, min, max) {
    if (max === min) return '#3b82f6';
    const t = (valor - min) / (max - min);
    if (t <= 0.33) return '#10b981';
    if (t <= 0.66) return '#3b82f6';
    return '#ef4444';
  }

  // Busca a nota do Google sob demanda (so quando o popup abre) e preenche no lugar.
  function _carregarAvaliacao(alvoId, nome, lat, lon) {
    const el = document.getElementById(alvoId);
    if (!el || el.dataset.carregado) return;
    el.dataset.carregado = '1';
    const busca = 'https://www.google.com/maps/search/?api=1&query=' +
                  encodeURIComponent(nome + ' ' + lat + ',' + lon);
    fetch(`${BASE_PATH}/index.php?consulta=avaliacao&nome=${encodeURIComponent(nome)}&lat=${lat}&lon=${lon}`)
      .then(r => r.json())
      .then(d => {
        if (d && d.disponivel) {
          const estrelas = '\u2605'.repeat(Math.round(d.nota)) + '\u2606'.repeat(5 - Math.round(d.nota));
          el.innerHTML = `<span style="color:#f59e0b">${estrelas}</span> <b>${d.nota.toFixed(1)}</b> ` +
                         `<small>(${d.total} avaliacoes)</small> ` +
                         `<a href="${busca}" target="_blank" rel="noopener" style="color:#2563eb">ver</a>`;
        } else {
          el.innerHTML = `<a href="${busca}" target="_blank" rel="noopener" style="color:#2563eb">` +
                         `<i class="fas fa-star" style="color:#f59e0b"></i> Ver avaliacoes no Google</a>`;
        }
      })
      .catch(() => {
        el.innerHTML = `<a href="${busca}" target="_blank" rel="noopener" style="color:#2563eb">Ver avaliacoes no Google</a>`;
      });
  }

  function desenharMarcadores() {
    if (!_mapa || !currentFuelData || currentFuelData.length === 0) return;

    if (_mapaCamada) _mapa.removeLayer(_mapaCamada);
    _mapaCamada = (typeof L.markerClusterGroup === 'function')
      ? L.markerClusterGroup({ maxClusterRadius: 45, spiderfyDistanceMultiplier: 1.6, showCoverageOnHover: false })
      : L.layerGroup();
    _mapa.addLayer(_mapaCamada);

    const postos = currentFuelData.filter(s => s.numLatitude && s.numLongitude);
    const precos = postos.map(s => parseFloat(s.valUnitarioUltimaVenda));
    const min = Math.min.apply(null, precos), max = Math.max.apply(null, precos);
    const pontos = [];

    L.circleMarker([CURRENT_LOCATION.latitude, CURRENT_LOCATION.longitude], {
      radius: 9, color: '#fff', weight: 3, fillColor: '#1d4ed8', fillOpacity: 1
    }).addTo(_mapaCamada).bindPopup('<b>Voce esta aqui</b>');
    pontos.push([CURRENT_LOCATION.latitude, CURRENT_LOCATION.longitude]);

    postos.forEach((s, i) => {
      const valor = parseFloat(s.valUnitarioUltimaVenda);
      const cor = _corPorPreco(valor, min, max);
      const dist = calculateDistance(CURRENT_LOCATION.latitude, CURRENT_LOCATION.longitude, s.numLatitude, s.numLongitude);
      const rota = `https://www.google.com/maps/dir/?api=1&destination=${s.numLatitude},${s.numLongitude}`;
      const nome = s.nomFantasia || s.nomRazaoSocial;
      const avalId = `aval_${i}_${(s.numCNPJ || '').slice(-6)}`;

      const icone = L.divIcon({
        className: '',
        html: `<div style="background:${cor};color:#fff;font:600 11px/1 Poppins,sans-serif;padding:5px 7px;border-radius:9px;box-shadow:0 2px 6px rgba(0,0,0,.35);white-space:nowrap">${formatPrice(valor)}</div>`,
        iconSize: [54, 22], iconAnchor: [27, 22]
      });

      const marcador = L.marker([s.numLatitude, s.numLongitude], { icon: icone }).addTo(_mapaCamada);
      marcador.bindPopup(
        `<div style="min-width:170px;max-width:230px">` +
        `<b style="font-size:13px">${nome}</b><br>` +
        `<span style="color:${cor};font-weight:700;font-size:15px">${formatPrice(valor)}</span> ` +
        `<small>${getFuelTypeName(document.getElementById('tipoCombustivel').value)}</small><br>` +
        `<small style="color:#6b7280">${s.nomLogradouro || ''} ${s.numImovel || ''} - ${s.nomBairro || ''}</small><br>` +
        `<small><i class="fas fa-route"></i> ${dist} km de voce</small><br>` +
        `<div id="${avalId}" style="margin:4px 0"><small style="color:#9ca3af">carregando avaliacoes...</small></div>` +
        `<a href="/gasolina/posto/${s.numCNPJ}" style="color:#2563eb;font-weight:600">Ver posto</a>` +
        `<span style="color:#d1d5db;margin:0 6px">|</span>` +
        `<a href="${rota}" target="_blank" rel="noopener" style="color:#2563eb;font-weight:600">Tracar rota</a>` +
        `</div>`,
        { maxWidth: 250, autoPanPadding: [16, 16] }
      );
      marcador.on('popupopen', () => _carregarAvaliacao(avalId, nome, s.numLatitude, s.numLongitude));
      pontos.push([s.numLatitude, s.numLongitude]);
    });

    const agora = new Date().toLocaleTimeString('pt-BR', { hour: '2-digit', minute: '2-digit' });
    document.getElementById('mapaSubtitulo').textContent =
      `${postos.length} postos - ${formatPrice(min)} a ${formatPrice(max)} - atualizado ${agora}`;

    return pontos;
  }

  function abrirMapa(ev) {
    if (ev) ev.preventDefault();
    if (!currentFuelData || currentFuelData.length === 0) {
      alert('Consulte os precos primeiro para ver os postos no mapa.');
      return;
    }
    document.getElementById('mapaModal').classList.remove('hidden');
    _mapaAberto = true;

    setTimeout(() => {
      if (!_mapa) {
        _mapa = L.map('mapaCanvas').setView([CURRENT_LOCATION.latitude, CURRENT_LOCATION.longitude], 12);
        L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
          maxZoom: 19, attribution: '&copy; OpenStreetMap'
        }).addTo(_mapa);
      }
      const pontos = desenharMarcadores();
      _mapa.invalidateSize();
      if (pontos && pontos.length > 1) _mapa.fitBounds(L.latLngBounds(pontos), { padding: [30, 30] });
    }, 60);
  }

  function fecharMapa() {
    document.getElementById('mapaModal').classList.add('hidden');
    _mapaAberto = false;
  }

  document.addEventListener('keydown', (e) => { if (e.key === 'Escape') fecharMapa(); });

  // ---- Atualizacao automatica (AJAX) dos precos, sem recarregar a pagina ----
  async function atualizacaoAutomatica() {
    if (document.hidden) return;                 // nao gasta requisicao em aba oculta
    try {
      await consultarPrecos(true);               // modo silencioso: nao limpa a tela
      if (_mapaAberto) desenharMarcadores();     // mapa aberto acompanha os novos precos
    } catch (e) { /* proxima rodada tenta de novo */ }
  }

  function iniciarAutoAtualizacao() {
    if (_timerAuto) clearInterval(_timerAuto);
    _timerAuto = setInterval(atualizacaoAutomatica, INTERVALO_AUTO);
  }

  document.addEventListener('visibilitychange', () => {
    if (!document.hidden) atualizacaoAutomatica(); // voltou pro app: atualiza na hora
  });

  window.addEventListener('load', iniciarAutoAtualizacao);

  // PWA: registra o service worker e forca a atualizacao no cliente
  if ('serviceWorker' in navigator) {
    let _recarregando = false;

    // Quando um service worker novo assume o controle, recarrega uma unica vez,
    // para o visitante nunca ficar preso numa versao antiga da pagina.
    navigator.serviceWorker.addEventListener('controllerchange', () => {
      if (_recarregando) return;
      _recarregando = true;
      window.location.reload();
    });

    window.addEventListener('load', () => {
      navigator.serviceWorker.register('/gasolina/sw.js?v=<?= filemtime(__DIR__ . "/sw.js") ?>')
        .then((reg) => {
          // Versao nova esperando para entrar? manda assumir agora.
          if (reg.waiting) reg.waiting.postMessage('pular-espera');
          reg.addEventListener('updatefound', () => {
            const novo = reg.installing;
            if (!novo) return;
            novo.addEventListener('statechange', () => {
              if (novo.state === 'installed' && navigator.serviceWorker.controller) {
                novo.postMessage('pular-espera');
              }
            });
          });
          // Procura atualizacao ao abrir e cada vez que o app volta ao primeiro plano.
          reg.update();
          document.addEventListener('visibilitychange', () => {
            if (!document.hidden) reg.update();
          });
        })
        .catch(() => {});
    });
  }
</script>
</body>
</html>