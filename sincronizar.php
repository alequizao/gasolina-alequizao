<?php
/*
 * ALEQUIZÃO Combustíveis · Desenvolvido por Alequizao <alequizao.dev@gmail.com>
 * https://github.com/alequizao · © 2026 Alequizao. Todos os direitos reservados.
 */
date_default_timezone_set('America/Maceio'); // o PHP do servidor vem com fuso da China (PRC)
/**
 * Coleta os preços na SEFAZ-AL e grava no banco `gasolina-api`.
 *
 * O banco é a fonte de verdade do projeto: guarda o histórico completo de cada
 * posto, que a API da SEFAZ não devolve. Rodado de hora em hora pelo cron.
 *
 *   php sincronizar.php
 */
$cfg = require __DIR__ . '/config.php';

$pdo = new PDO(
    "mysql:host={$cfg['db']['host']};dbname={$cfg['db']['nome']};charset=utf8mb4",
    $cfg['db']['usuario'],
    $cfg['db']['senha'],
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false]
);

$pdo->exec("INSERT INTO sincronizacoes () VALUES ()");
$execucao = (int)$pdo->lastInsertId();

function consultar($corpo) {
    $ch = curl_init('http://127.0.0.1/economizaalagoas/api.php?metodo=combustivel');
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER     => ['Content-Type: application/json', 'Host: alequizao.com'],
        CURLOPT_POSTFIELDS     => json_encode($corpo),
        CURLOPT_TIMEOUT        => 120,
        CURLOPT_CONNECTTIMEOUT => 15,
    ]);
    $raw    = curl_exec($ch);
    $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    $d = ($raw !== false) ? json_decode($raw, true) : null;
    return ($status === 200 && isset($d['conteudo']) && is_array($d['conteudo'])) ? $d['conteudo'] : null;
}

$sqlPosto = $pdo->prepare(
    "INSERT INTO postos (cnpj, razao_social, nome_fantasia, logradouro, numero, bairro, cep,
                         municipio, codigo_ibge, latitude, longitude)
     VALUES (:cnpj, :razao, :fantasia, :logradouro, :numero, :bairro, :cep, :municipio, :ibge, :lat, :lon)
     ON DUPLICATE KEY UPDATE
        razao_social = VALUES(razao_social), nome_fantasia = VALUES(nome_fantasia),
        logradouro = VALUES(logradouro), numero = VALUES(numero), bairro = VALUES(bairro),
        cep = VALUES(cep), municipio = VALUES(municipio), codigo_ibge = VALUES(codigo_ibge),
        latitude = VALUES(latitude), longitude = VALUES(longitude)"
);

$sqlPreco = $pdo->prepare(
    "INSERT IGNORE INTO precos (cnpj, combustivel, produto, valor_declarado, valor_venda, data_venda)
     VALUES (:cnpj, :comb, :produto, :declarado, :venda, :data)"
);

$sqlAtual = $pdo->prepare(
    "INSERT INTO precos_atuais (cnpj, combustivel, produto, valor_declarado, valor_venda, data_venda)
     VALUES (:cnpj, :comb, :produto, :declarado, :venda, :data)
     ON DUPLICATE KEY UPDATE
        produto = VALUES(produto), valor_declarado = VALUES(valor_declarado),
        valor_venda = VALUES(valor_venda), data_venda = VALUES(data_venda)"
);

// Último preço conhecido de cada posto/combustível: o histórico só recebe
// linha nova quando o PREÇO muda. Sem isto, cada posto geraria um registro por
// hora (uns 12 mil por dia) só porque a data da última venda avança.
$sqlUltimo = $pdo->prepare(
    "SELECT valor_declarado FROM precos
      WHERE cnpj = ? AND combustivel = ? ORDER BY data_venda DESC LIMIT 1"
);

$vistos = 0;
$novos  = 0;
$erro   = null;

try {
    foreach ([1, 2, 3, 4, 5, 6] as $cod) {
        $base = ['tipoCombustivel' => $cod, 'dias' => 3, 'registrosPorPagina' => 5000];

        // Raio + município: a API limita a geolocalização a 15 km e deixaria postos de fora.
        $porGeo = consultar($base + [
            'latitude'  => $cfg['coleta']['latitude'],
            'longitude' => $cfg['coleta']['longitude'],
            'raio'      => $cfg['coleta']['raio'],
        ]);
        if ($porGeo === null) {
            echo "  combustivel $cod: consulta falhou, pulando\n";
            continue;
        }

        $contagem = [];
        foreach ($porGeo as $reg) {
            $ibge = $reg['estabelecimento']['endereco']['codigoIBGE'] ?? null;
            if ($ibge) $contagem[$ibge] = ($contagem[$ibge] ?? 0) + 1;
        }
        arsort($contagem);

        $registros = [];
        foreach ($porGeo as $reg) {
            $cnpj = $reg['estabelecimento']['cnpj'] ?? null;
            if ($cnpj) $registros[$cnpj] = $reg;
        }
        foreach (array_slice(array_keys($contagem), 0, 2) as $ibge) {
            $extra = consultar($base + ['estabelecimento' => ['municipio' => ['codigoIBGE' => (int)$ibge]]]);
            if (!$extra) continue;
            foreach ($extra as $reg) {
                $cnpj = $reg['estabelecimento']['cnpj'] ?? null;
                if ($cnpj && !isset($registros[$cnpj])) $registros[$cnpj] = $reg;
            }
        }

        $pdo->beginTransaction();
        foreach ($registros as $cnpj => $reg) {
            $e  = $reg['estabelecimento'];
            $en = $e['endereco'] ?? [];
            $v  = $reg['produto']['venda'] ?? [];
            if (empty($v['dataVenda'])) continue;

            $sqlPosto->execute([
                ':cnpj' => $cnpj,
                ':razao' => $e['razaoSocial'] ?? '',
                ':fantasia' => $e['nomeFantasia'] ?? '',
                ':logradouro' => $en['nomeLogradouro'] ?? '',
                ':numero' => (string)($en['numeroImovel'] ?? ''),
                ':bairro' => $en['bairro'] ?? '',
                ':cep' => (string)($en['cep'] ?? ''),
                ':municipio' => $en['municipio'] ?? '',
                ':ibge' => $en['codigoIBGE'] ?? null,
                // Coordenada 0,0 não é endereço: é o meio do Atlântico. A SEFAZ manda
                // isso quando não tem a localização do posto — guardamos como NULL.
                ':lat' => !empty((float)($en['latitude'] ?? 0)) ? $en['latitude'] : null,
                ':lon' => !empty((float)($en['longitude'] ?? 0)) ? $en['longitude'] : null,
            ]);
            $vistos++;

            $data = date('Y-m-d H:i:s', strtotime($v['dataVenda']));
            $dados = [
                ':cnpj' => $cnpj,
                ':comb' => $cod,
                ':produto' => $reg['produto']['descricao'] ?? '',
                ':declarado' => $v['valorDeclarado'] ?? null,
                ':venda' => $v['valorVenda'] ?? null,
                ':data' => $data,
            ];
            $sqlUltimo->execute([$cnpj, $cod]);
            $ultimo = $sqlUltimo->fetchColumn();
            $mudouPreco = ($ultimo === false)
                || ($dados[':declarado'] !== null && abs((float)$ultimo - (float)$dados[':declarado']) >= 0.0001);

            if ($mudouPreco) {
                $sqlPreco->execute($dados);
                if ($sqlPreco->rowCount() > 0) $novos++;
            }
            $sqlAtual->execute($dados);

            // Histórico que o proxy já mantém: entra uma vez e fica no banco para sempre.
            foreach ($reg['historico'] ?? [] as $h) {
                if (empty($h['date'])) continue;
                $sqlPreco->execute([
                    ':cnpj' => $cnpj,
                    ':comb' => $cod,
                    ':produto' => $reg['produto']['descricao'] ?? '',
                    ':declarado' => $h['price'] ?? null,
                    ':venda' => null,
                    ':data' => date('Y-m-d H:i:s', strtotime($h['date'])),
                ]);
                if ($sqlPreco->rowCount() > 0) $novos++;
            }
        }
        $pdo->commit();
        echo "  combustivel $cod: " . count($registros) . " postos\n";
    }
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    $erro = substr($e->getMessage(), 0, 250);
    echo "ERRO: $erro\n";
}

$pdo->prepare("UPDATE sincronizacoes SET terminado_em = NOW(), postos_vistos = :v, precos_novos = :n, erro = :e WHERE id = :id")
    ->execute([':v' => $vistos, ':n' => $novos, ':e' => $erro, ':id' => $execucao]);

echo date('Y-m-d H:i:s') . " — sincronizado: $vistos registros de posto, $novos precos novos\n";
