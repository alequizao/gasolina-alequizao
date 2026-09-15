<?php
/*
 * ALEQUIZÃO Combustíveis · Desenvolvido por Alequizao <alequizao.dev@gmail.com>
 * https://github.com/alequizao · © 2026 Alequizao. Todos os direitos reservados.
 */
/**
 * Sitemap do /gasolina/ — gerado na hora, com a data da última atualização de preços.
 * Envie em https://search.google.com/search-console: https://alequizao.com/gasolina/sitemap.xml
 */
header('Content-Type: application/xml; charset=utf-8');

$rotas = ['', 'gasolina/aditivada', 'alcool', 'diesel/comum', 'diesel/aditivado', 'gnv'];
$cache = glob(__DIR__ . '/cache/v2_combustivel_*.json');
$data  = $cache ? date('Y-m-d', max(array_map('filemtime', $cache))) : date('Y-m-d');

echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
foreach ($rotas as $rota) {
    echo "  <url>\n";
    echo "    <loc>https://alequizao.com/gasolina/{$rota}</loc>\n";
    echo "    <lastmod>{$data}</lastmod>\n";
    echo "    <changefreq>daily</changefreq>\n";
    echo '    <priority>' . ($rota === '' ? '1.0' : '0.8') . "</priority>\n";
    echo "  </url>\n";
}
echo '</urlset>';
