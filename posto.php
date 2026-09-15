<?php
/*
 * ALEQUIZÃO Combustíveis · Desenvolvido por Alequizao <alequizao.dev@gmail.com>
 * https://github.com/alequizao · © 2026 Alequizao. Todos os direitos reservados.
 */
date_default_timezone_set('America/Maceio');
/**
 * Página pública de um posto: /gasolina/posto/{cnpj}
 * Uma URL fixa por posto, com preço de cada combustível, histórico e endereço —
 * conteúdo estável que buscadores e IAs conseguem indexar e citar.
 */
$cnpj = preg_replace('/\D/', '', $_GET['cnpj'] ?? '');
$cfg  = require __DIR__ . '/config.php';

$pdo = new PDO(
    "mysql:host={$cfg['db']['host']};dbname={$cfg['db']['nome']};charset=utf8mb4",
    $cfg['db']['usuario'], $cfg['db']['senha'],
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false]
);

$st = $pdo->prepare("SELECT * FROM postos WHERE cnpj = ?");
$st->execute([$cnpj]);
$posto = $st->fetch(PDO::FETCH_ASSOC);

if (!$posto) {
    http_response_code(404);
    $tituloErro = 'Posto não encontrado';
} else {
    $st = $pdo->prepare(
        "SELECT combustivel, produto, valor_declarado, data_venda
           FROM precos_atuais WHERE cnpj = ? ORDER BY combustivel"
    );
    $st->execute([$cnpj]);
    $precos = $st->fetchAll(PDO::FETCH_ASSOC);

    $stH = $pdo->prepare(
        "SELECT valor_declarado, data_venda FROM precos
          WHERE cnpj = ? AND combustivel = ? AND valor_declarado IS NOT NULL
          ORDER BY data_venda DESC LIMIT 12"
    );
}

$nomes = [1 => 'Gasolina comum', 2 => 'Gasolina aditivada', 3 => 'Álcool (etanol)',
          4 => 'Diesel comum', 5 => 'Diesel aditivado', 6 => 'GNV'];

$nome      = $posto ? ($posto['nome_fantasia'] ?: $posto['razao_social']) : '';
$municipio = $posto['municipio'] ?? '';
$bairro    = $posto['bairro'] ?? '';
$titulo    = $posto ? "$nome — preço dos combustíveis hoje em " . ucwords(mb_strtolower($municipio)) . " | ALEQUIZÃO"
                    : 'Posto não encontrado | ALEQUIZÃO';

$maisBarato = null;
if ($posto) {
    foreach ($precos as $p) {
        if ($p['valor_declarado'] !== null && ($maisBarato === null || $p['valor_declarado'] < $maisBarato['valor_declarado'])) {
            $maisBarato = $p;
        }
    }
}
$descricao = $posto
    ? "Preços de gasolina, álcool e diesel no $nome, em " . ucwords(mb_strtolower($bairro)) . ', '
      . ucwords(mb_strtolower($municipio)) . '. Valores declarados à SEFAZ-AL, com histórico e rota no mapa.'
    : 'Este posto não está nos dados atuais da SEFAZ-AL.';
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($titulo, ENT_QUOTES, 'UTF-8') ?></title>
    <meta name="description" content="<?= htmlspecialchars($descricao, ENT_QUOTES, 'UTF-8') ?>">
    <link rel="canonical" href="https://alequizao.com/gasolina/posto/<?= $cnpj ?>">
    <meta name="theme-color" content="#3b82f6">
    <meta name="robots" content="<?= $posto ? 'index, follow, max-snippet:-1' : 'noindex' ?>">
    <link rel="icon" href="/gasolina/favicon.ico" sizes="48x48">
    <link rel="icon" href="/gasolina/favicon.svg" type="image/svg+xml">
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap');
        body { font-family: 'Poppins', sans-serif; background: linear-gradient(135deg,#f5f7fa 0%,#c3cfe2 100%); }
        .gradient-text { background: linear-gradient(90deg,#3b82f6 0%,#10b981 100%); -webkit-background-clip: text; background-clip: text; color: transparent; }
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
            <i class="fas fa-arrow-left mr-1"></i> Todos os postos
        </a>
    </div>
</header>

<main class="container mx-auto px-4 py-10 max-w-3xl">
<?php if (!$posto): ?>
    <h1 class="text-2xl font-bold text-gray-800 mb-3">Posto não encontrado</h1>
    <p class="text-gray-600">Este CNPJ não está nos dados atuais da SEFAZ-AL.
       <a class="text-blue-600 hover:underline" href="/gasolina/">Ver os postos disponíveis</a>.</p>
<?php else: ?>
    <nav class="text-xs text-gray-500 mb-4">
        <a href="/gasolina/" class="hover:text-blue-600">Combustíveis em Alagoas</a>
        <span class="mx-1">/</span>
        <span><?= htmlspecialchars(ucwords(mb_strtolower($municipio)), ENT_QUOTES, 'UTF-8') ?></span>
    </nav>

    <h1 class="text-3xl font-bold text-gray-800 mb-2"><?= htmlspecialchars($nome, ENT_QUOTES, 'UTF-8') ?></h1>
    <p class="text-gray-500 mb-1">
        <i class="fas fa-location-dot text-red-500 mr-1"></i>
        <?= htmlspecialchars(trim($posto['logradouro'] . ' ' . $posto['numero']), ENT_QUOTES, 'UTF-8') ?>,
        <?= htmlspecialchars(ucwords(mb_strtolower($bairro)), ENT_QUOTES, 'UTF-8') ?>,
        <?= htmlspecialchars(ucwords(mb_strtolower($municipio)), ENT_QUOTES, 'UTF-8') ?> — AL
    </p>
    <p class="text-xs text-gray-400 mb-8">CNPJ <?= $cnpj ?></p>

    <section class="bg-white rounded-2xl shadow-sm p-6 mb-6">
        <h2 class="text-lg font-semibold text-gray-800 mb-4">Preços neste posto</h2>
        <div class="space-y-3">
        <?php foreach ($precos as $p):
            $cod = (int)$p['combustivel']; ?>
            <div class="flex items-center justify-between border-b border-gray-50 pb-3 last:border-0">
                <div>
                    <div class="font-medium text-gray-800"><?= $nomes[$cod] ?? $p['produto'] ?></div>
                    <div class="text-xs text-gray-400">
                        última venda em <?= date('d/m/Y \à\s H:i', strtotime($p['data_venda'])) ?>
                    </div>
                </div>
                <div class="text-2xl font-bold text-green-600">
                    <?= $p['valor_declarado'] !== null ? 'R$ ' . number_format((float)$p['valor_declarado'], 2, ',', '.') : '—' ?>
                </div>
            </div>
        <?php endforeach; ?>
        </div>
        <div class="mt-5 flex gap-3 flex-wrap">
            <?php
            // A SEFAZ não informa coordenada para todo posto; sem ela, busca pelo nome.
            $temCoord = !empty($posto['latitude']) && !empty($posto['longitude']);
            $destino = $temCoord
                ? 'https://www.google.com/maps/dir/?api=1&destination=' . $posto['latitude'] . ',' . $posto['longitude']
                : 'https://www.google.com/maps/search/?api=1&query=' . urlencode("$nome $bairro $municipio");
            ?>
            <a href="<?= htmlspecialchars($destino, ENT_QUOTES, 'UTF-8') ?>"
               target="_blank" rel="noopener"
               class="bg-blue-500 hover:bg-blue-600 text-white px-4 py-2 rounded-lg text-sm font-medium transition">
                <i class="fas fa-route mr-1"></i> <?= $temCoord ? 'Traçar rota' : 'Ver no mapa' ?>
            </a>
            <a href="/gasolina/api/posto/<?= $cnpj ?>" target="_blank" rel="noopener"
               class="bg-gray-100 hover:bg-gray-200 text-gray-700 px-4 py-2 rounded-lg text-sm font-medium transition">
                <i class="fas fa-code mr-1"></i> Dados em JSON
            </a>
        </div>
    </section>

    <?php foreach ($precos as $p):
        $cod = (int)$p['combustivel'];
        $stH->execute([$cnpj, $cod]);
        $h = $stH->fetchAll(PDO::FETCH_ASSOC);
        if (count($h) < 2) continue; ?>
        <section class="bg-white rounded-2xl shadow-sm p-6 mb-6">
            <h2 class="text-base font-semibold text-gray-800 mb-3">
                Histórico — <?= $nomes[$cod] ?? '' ?>
            </h2>
            <table class="w-full text-sm">
                <tbody>
                <?php foreach ($h as $i => $r): ?>
                    <tr class="border-b border-gray-50 last:border-0">
                        <td class="py-2 text-gray-500"><?= date('d/m/Y H:i', strtotime($r['data_venda'])) ?></td>
                        <td class="py-2 text-right <?= $i === 0 ? 'font-bold text-gray-900' : 'text-gray-600' ?>">
                            R$ <?= number_format((float)$r['valor_declarado'], 2, ',', '.') ?>
                            <?php if ($i === 0): ?>
                                <span class="ml-1 bg-blue-100 text-blue-600 text-[9px] font-bold px-1.5 py-0.5 rounded">ATUAL</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </section>
    <?php endforeach; ?>

    <p class="text-xs text-gray-400">
        Preços declarados pelo próprio posto à SEFAZ-AL na nota fiscal eletrônica.
        Consulte todos os postos em <a class="text-blue-600 hover:underline" href="/gasolina/">alequizao.com/gasolina</a>.
    </p>

    <script type="application/ld+json"><?= json_encode([
        '@context' => 'https://schema.org',
        '@type' => 'GasStation',
        'name' => $nome,
        'identifier' => $cnpj,
        'url' => "https://alequizao.com/gasolina/posto/$cnpj",
        'address' => [
            '@type' => 'PostalAddress',
            'streetAddress' => trim($posto['logradouro'] . ' ' . $posto['numero']),
            'addressLocality' => $municipio,
            'addressRegion' => 'AL',
            'postalCode' => $posto['cep'],
            'addressCountry' => 'BR',
        ],
        'geo' => (!empty($posto['latitude']) && !empty($posto['longitude']))
            ? ['@type' => 'GeoCoordinates', 'latitude' => (float)$posto['latitude'], 'longitude' => (float)$posto['longitude']]
            : null,
        'makesOffer' => array_values(array_filter(array_map(function ($p) use ($nomes) {
            if ($p['valor_declarado'] === null) return null;
            return [
                '@type' => 'Offer',
                'itemOffered' => ['@type' => 'Product', 'name' => $nomes[(int)$p['combustivel']] ?? $p['produto']],
                'price' => number_format((float)$p['valor_declarado'], 2, '.', ''),
                'priceCurrency' => 'BRL',
                'availabilityStarts' => date('c', strtotime($p['data_venda'])),
            ];
        }, $precos))),
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?></script>
<?php endif; ?>
</main>
</body>
</html>
