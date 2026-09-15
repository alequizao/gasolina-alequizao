<?php
/*
 * ALEQUIZÃO Combustíveis · Desenvolvido por Alequizao <alequizao.dev@gmail.com>
 * https://github.com/alequizao · © 2026 Alequizao. Todos os direitos reservados.
 */
/**
 * Remove do histórico os registros em que o preço repete o anterior do mesmo
 * posto/combustível. O histórico passa a guardar só as MUDANÇAS de preço.
 * Seguro de rodar quantas vezes quiser.
 */
$cfg = require __DIR__ . '/config.php';
$pdo = new PDO("mysql:host={$cfg['db']['host']};dbname={$cfg['db']['nome']};charset=utf8mb4",
               $cfg['db']['usuario'], $cfg['db']['senha'],
               [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false]);

$linhas = $pdo->query(
    "SELECT id, cnpj, combustivel, valor_declarado FROM precos ORDER BY cnpj, combustivel, data_venda"
)->fetchAll(PDO::FETCH_ASSOC);

$apagar = [];
$anterior = null;
foreach ($linhas as $l) {
    $chave = $l['cnpj'] . '-' . $l['combustivel'];
    if ($anterior && $anterior['chave'] === $chave
        && $anterior['valor'] !== null && $l['valor_declarado'] !== null
        && abs((float)$anterior['valor'] - (float)$l['valor_declarado']) < 0.0001) {
        $apagar[] = (int)$l['id'];   // mesmo preço do registro anterior: redundante
        continue;
    }
    $anterior = ['chave' => $chave, 'valor' => $l['valor_declarado']];
}

echo 'registros no histórico: ' . count($linhas) . "\n";
echo 'redundantes a remover: ' . count($apagar) . "\n";

foreach (array_chunk($apagar, 500) as $lote) {
    $pdo->exec('DELETE FROM precos WHERE id IN (' . implode(',', $lote) . ')');
}

$restam = $pdo->query('SELECT COUNT(*) FROM precos')->fetchColumn();
echo "restaram: $restam\n";
