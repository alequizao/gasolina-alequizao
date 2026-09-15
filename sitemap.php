<?php
/*
 * ALEQUIZÃO Combustíveis · Desenvolvido por Alequizao <alequizao.dev@gmail.com>
 * https://github.com/alequizao · © 2026 Alequizao. Todos os direitos reservados.
 */
date_default_timezone_set('America/Maceio');
/**
 * Sitemap: páginas por combustível, documentação da API e uma URL por posto.
 * Envie em https://search.google.com/search-console
 */
header('Content-Type: application/xml; charset=utf-8');

$urls = [
    ['', '1.0', 'daily'],
    ['gasolina/aditivada', '0.8', 'daily'],
    ['alcool', '0.8', 'daily'],
    ['diesel/comum', '0.8', 'daily'],
    ['diesel/aditivado', '0.8', 'daily'],
    ['gnv', '0.8', 'daily'],
    ['api-docs', '0.7', 'weekly'],
];

$hoje = date('Y-m-d');
echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";

foreach ($urls as [$rota, $prio, $freq]) {
    echo "  <url>\n    <loc>https://alequizao.com/gasolina/{$rota}</loc>\n"
       . "    <lastmod>{$hoje}</lastmod>\n    <changefreq>{$freq}</changefreq>\n"
       . "    <priority>{$prio}</priority>\n  </url>\n";
}

// Uma URL por posto, direto do banco.
try {
    $cfg = require __DIR__ . '/config.php';
    $pdo = new PDO("mysql:host={$cfg['db']['host']};dbname={$cfg['db']['nome']};charset=utf8mb4",
                   $cfg['db']['usuario'], $cfg['db']['senha'],
                   [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $linhas = $pdo->query(
        "SELECT p.cnpj, MAX(pa.atualizado_em) atualizado
           FROM postos p JOIN precos_atuais pa USING (cnpj)
          GROUP BY p.cnpj ORDER BY p.cnpj"
    )->fetchAll(PDO::FETCH_ASSOC);

    foreach ($linhas as $l) {
        $data = date('Y-m-d', strtotime($l['atualizado']));
        echo "  <url>\n    <loc>https://alequizao.com/gasolina/posto/{$l['cnpj']}</loc>\n"
           . "    <lastmod>{$data}</lastmod>\n    <changefreq>daily</changefreq>\n"
           . "    <priority>0.6</priority>\n  </url>\n";
    }
} catch (Throwable $e) {
    // sem banco, o sitemap ainda vale para as páginas fixas
}

echo '</urlset>';
