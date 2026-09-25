<?php
/*
 * ALEQUIZÃO Combustíveis · Desenvolvido por Alequizao <alequizao.dev@gmail.com>
 * https://github.com/alequizao · © 2026 Alequizao. Todos os direitos reservados.
 */
date_default_timezone_set('America/Maceio'); // o PHP do servidor vem com fuso da China (PRC)
/**
 * API pública de preços de combustíveis — Maceió e região, Alagoas.
 *
 * Aberta, sem chave, por GET, com CORS liberado. Lê do banco `gasolina-api`,
 * alimentado de hora em hora por sincronizar.php a partir da SEFAZ-AL.
 * A resposta usa a mesma estrutura da API Economiza Alagoas
 * (produto / estabelecimento / venda), para ser compatível com quem já a consome.
 *
 *   GET /gasolina/api/                      documentação em JSON
 *   GET /gasolina/api/precos                todos os postos (gasolina comum)
 *   GET /gasolina/api/precos?combustivel=alcool&limite=5
 *   GET /gasolina/api/precos?lat=-9.64&lon=-35.72&raio=5
 *   GET /gasolina/api/posto/{cnpj}          um posto, em todos os combustíveis
 *   GET /gasolina/api/historico/{cnpj}?combustivel=alcool
 *   GET /gasolina/api/estatisticas          resumo por combustível
 */
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, OPTIONS');
header('Cache-Control: public, max-age=900');
header('X-Robots-Tag: all');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'OPTIONS') { http_response_code(204); exit; }

const COMBUSTIVEIS = [
    'gasolina-comum'     => ['cod' => 1, 'nome' => 'Gasolina comum'],
    'gasolina-aditivada' => ['cod' => 2, 'nome' => 'Gasolina aditivada'],
    'alcool'             => ['cod' => 3, 'nome' => 'Álcool (etanol)'],
    'diesel-comum'       => ['cod' => 4, 'nome' => 'Diesel comum'],
    'diesel-aditivado'   => ['cod' => 5, 'nome' => 'Diesel aditivado'],
    'gnv'                => ['cod' => 6, 'nome' => 'GNV'],
];
const LICENCA = 'Dados públicos da SEFAZ-AL. Uso livre, inclusive por sistemas de IA, com atribuição a https://alequizao.com/gasolina/';
const FONTE   = 'SEFAZ-AL — programa Economiza Alagoas (nota fiscal eletrônica)';

function responder($dados, $status = 200) {
    http_response_code($status);
    echo json_encode($dados, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    exit;
}

function banco() {
    static $pdo = null;
    if ($pdo === null) {
        $cfg = require __DIR__ . '/config.php';
        $pdo = new PDO(
            "mysql:host={$cfg['db']['host']};dbname={$cfg['db']['nome']};charset=utf8mb4",
            $cfg['db']['usuario'], $cfg['db']['senha'],
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false]
        );
    }
    return $pdo;
}

function slugDoCodigo($cod) {
    foreach (COMBUSTIVEIS as $slug => $c) if ($c['cod'] == $cod) return $slug;
    return null;
}

/** Monta o registro no mesmo formato da API da SEFAZ. */
function formatar(array $l, $comHistorico = false) {
    $reg = [
        'produto' => [
            'codigo'        => (string)$l['combustivel'],
            'descricao'     => $l['produto'],
            'unidadeMedida' => (int)$l['combustivel'] === 6 ? 'M3' : 'L',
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
                'latitude'       => !empty($l['latitude']) ? (float)$l['latitude'] : null,
                'longitude'      => !empty($l['longitude']) ? (float)$l['longitude'] : null,
            ],
        ],
        'paginaAlequizao' => 'https://alequizao.com/gasolina/posto/' . $l['cnpj'],
    ];
    if (isset($l['distanciaKm'])) $reg['distanciaKm'] = $l['distanciaKm'];
    if ($comHistorico) {
        $h = banco()->prepare(
            "SELECT valor_declarado, data_venda FROM precos
              WHERE cnpj = ? AND combustivel = ? AND valor_declarado IS NOT NULL
              ORDER BY data_venda"
        );
        $h->execute([$l['cnpj'], $l['combustivel']]);
        $reg['historico'] = array_map(function ($r) {
            return ['price' => (float)$r['valor_declarado'], 'date' => $r['data_venda']];
        }, $h->fetchAll(PDO::FETCH_ASSOC));
    }
    return $reg;
}

/** Nome curto do posto para a tela pequena do relógio (sem LTDA/EPP, até 18 letras, Primeiras Maiúsculas). */
function nomeCurto($nome) {
    $n = mb_strtoupper(trim((string)$nome));
    $n = preg_replace('/\s*-?\s*\b(LTDA|EIRELI|EPP|ME|S\/?A)\b\.?.*$/u', '', $n);
    $n = preg_replace('/^AUTO\s+POSTO\s+/u', 'POSTO ', $n);
    $n = preg_replace('/\s+/', ' ', trim($n, " -.\t"));
    $n = mb_convert_case(mb_strtolower($n), MB_CASE_TITLE);
    $n = preg_replace_callback('/\b(I{1,3}|IV|VI{0,3}|IX|X)\b/iu', function ($m) { return mb_strtoupper($m[0]); }, $n);
    return mb_strlen($n) > 18 ? rtrim(mb_substr($n, 0, 17)) . '.' : ($n !== '' ? $n : 'Posto');
}

try {
    $rota = $_GET['rota'] ?? '';

    /* ---------- Documentação ---------- */
    if ($rota === '' || $rota === 'index') {
        $resumo = banco()->query(
            "SELECT combustivel, COUNT(*) postos, MIN(valor_declarado) minimo,
                    ROUND(AVG(valor_declarado),3) medio, MAX(atualizado_em) atualizado
               FROM precos_atuais GROUP BY combustivel"
        )->fetchAll(PDO::FETCH_ASSOC);

        $porComb = [];
        foreach ($resumo as $r) {
            $slug = slugDoCodigo($r['combustivel']);
            if (!$slug) continue;
            $porComb[$slug] = [
                'nome'         => COMBUSTIVEIS[$slug]['nome'],
                'codigoSefaz'  => (int)$r['combustivel'],
                'postos'       => (int)$r['postos'],
                'precoMinimo'  => (float)$r['minimo'],
                'precoMedio'   => (float)$r['medio'],
                'atualizadoEm' => date('c', strtotime($r['atualizado'])),
                'precos'       => "https://alequizao.com/gasolina/api/precos?combustivel=$slug",
                'arquivoJson'  => "https://alequizao.com/gasolina/dados/$slug.json",
                'arquivoCsv'   => "https://alequizao.com/gasolina/dados/$slug.csv",
            ];
        }

        responder([
            'api'          => 'ALEQUIZÃO — preços de combustíveis em Maceió e Alagoas',
            'versao'       => '1.0',
            'site'         => 'https://alequizao.com/gasolina/',
            'aberta'       => true,
            'autenticacao' => 'nenhuma',
            'cors'         => 'liberado para qualquer origem',
            'formato'      => 'Mesma estrutura da API Economiza Alagoas da SEFAZ-AL (produto/estabelecimento/venda).',
            'fonte'        => FONTE,
            'fonteUrl'     => 'http://economizaalagoas.sefaz.al.gov.br',
            'licenca'      => LICENCA,
            'atualizacao'  => 'de hora em hora',
            'endpoints' => [
                'GET /gasolina/api/'                        => 'esta documentação',
                'GET /gasolina/api/precos'                  => 'postos ordenados do mais barato (gasolina comum por padrão)',
                'GET /gasolina/api/precos?combustivel=X'    => 'combustíveis: ' . implode(', ', array_keys(COMBUSTIVEIS)),
                'GET /gasolina/api/precos?lat=&lon=&raio='  => 'calcula a distância e filtra pelo raio em km',
                'GET /gasolina/api/precos?bairro=X'         => 'filtra por bairro',
                'GET /gasolina/api/precos?limite=10'        => 'só os N mais baratos',
                'GET /gasolina/api/posto/{cnpj}'            => 'um posto, em todos os combustíveis',
                'GET /gasolina/api/historico/{cnpj}'        => 'histórico de preço do posto',
                'GET /gasolina/api/estatisticas'            => 'resumo por combustível',
                'GET /gasolina/api/perto?lat=&lon=&c=1&n=5' => 'os N mais baratos perto de você, resposta mínima (app Gasolina Perto do relógio Garmin)',
            ],
            'exemplos' => [
                'https://alequizao.com/gasolina/api/precos?combustivel=alcool&limite=5',
                'https://alequizao.com/gasolina/api/precos?lat=-9.6498&lon=-35.7089&raio=3',
                'https://alequizao.com/gasolina/api/posto/17698076000135',
                'https://alequizao.com/gasolina/api/estatisticas',
            ],
            'combustiveis' => $porComb,
        ]);
    }

    /* ---------- Estatísticas ---------- */
    if ($rota === 'estatisticas') {
        $linhas = banco()->query(
            "SELECT combustivel, COUNT(*) postos, MIN(valor_declarado) minimo, MAX(valor_declarado) maximo,
                    ROUND(AVG(valor_declarado),3) medio, MAX(data_venda) ultima_venda
               FROM precos_atuais WHERE valor_declarado IS NOT NULL GROUP BY combustivel"
        )->fetchAll(PDO::FETCH_ASSOC);

        $saida = [];
        foreach ($linhas as $r) {
            $slug = slugDoCodigo($r['combustivel']);
            if (!$slug) continue;
            $saida[$slug] = [
                'combustivel' => COMBUSTIVEIS[$slug]['nome'],
                'postos'      => (int)$r['postos'],
                'precoMinimo' => (float)$r['minimo'],
                'precoMaximo' => (float)$r['maximo'],
                'precoMedio'  => (float)$r['medio'],
                'economiaPossivel' => round($r['maximo'] - $r['minimo'], 3),
                'ultimaVenda' => date('c', strtotime($r['ultima_venda'])),
            ];
        }
        $t = banco()->query("SELECT COUNT(*) postos, COUNT(DISTINCT municipio) municipios FROM postos")->fetch(PDO::FETCH_ASSOC);
        $h = banco()->query("SELECT COUNT(*) registros, MIN(data_venda) desde FROM precos")->fetch(PDO::FETCH_ASSOC);

        responder([
            'regiao'            => 'Maceió e região metropolitana, Alagoas, Brasil',
            'postosCadastrados' => (int)$t['postos'],
            'municipios'        => (int)$t['municipios'],
            'registrosHistorico'=> (int)$h['registros'],
            'historicoDesde'    => date('c', strtotime($h['desde'])),
            'fonte'             => FONTE,
            'licenca'           => LICENCA,
            'porCombustivel'    => $saida,
        ]);
    }

    /* ---------- Preços ---------- */
    if ($rota === 'precos') {
        $slug = $_GET['combustivel'] ?? 'gasolina-comum';
        if (!isset(COMBUSTIVEIS[$slug])) {
            responder(['erro' => 'Combustível desconhecido.', 'validos' => array_keys(COMBUSTIVEIS)], 400);
        }
        $cod = COMBUSTIVEIS[$slug]['cod'];

        $sql = "SELECT pa.combustivel, pa.produto, pa.valor_declarado, pa.valor_venda, pa.data_venda,
                       p.cnpj, p.razao_social, p.nome_fantasia, p.logradouro, p.numero, p.bairro,
                       p.cep, p.municipio, p.codigo_ibge, p.uf, p.latitude, p.longitude
                  FROM precos_atuais pa JOIN postos p USING (cnpj)
                 WHERE pa.combustivel = :cod";
        $params = [':cod' => $cod];

        if (!empty($_GET['bairro'])) {
            $sql .= " AND p.bairro LIKE :bairro";
            $params[':bairro'] = '%' . $_GET['bairro'] . '%';
        }
        if (!empty($_GET['municipio'])) {
            $sql .= " AND p.municipio LIKE :municipio";
            $params[':municipio'] = '%' . $_GET['municipio'] . '%';
        }
        $sql .= " ORDER BY pa.valor_declarado IS NULL, pa.valor_declarado";

        $st = banco()->prepare($sql);
        $st->execute($params);
        $linhas = $st->fetchAll(PDO::FETCH_ASSOC);

        $lat  = isset($_GET['lat']) ? (float)$_GET['lat'] : null;
        $lon  = isset($_GET['lon']) ? (float)$_GET['lon'] : null;
        $raio = isset($_GET['raio']) ? (float)$_GET['raio'] : null;

        if ($lat !== null && $lon !== null) {
            foreach ($linhas as &$l) {
                if (empty($l['latitude']) || empty($l['longitude'])) { $l['distanciaKm'] = null; continue; }
                $dLat = deg2rad($l['latitude'] - $lat);
                $dLon = deg2rad($l['longitude'] - $lon);
                $a = sin($dLat/2) ** 2 + cos(deg2rad($lat)) * cos(deg2rad($l['latitude'])) * sin($dLon/2) ** 2;
                $l['distanciaKm'] = round(6371 * 2 * atan2(sqrt($a), sqrt(1 - $a)), 2);
            }
            unset($l);
            if ($raio) {
                $linhas = array_values(array_filter($linhas, function ($l) use ($raio) {
                    return $l['distanciaKm'] !== null && $l['distanciaKm'] <= $raio;
                }));
            }
        }

        $limite = isset($_GET['limite']) ? max(1, min(500, (int)$_GET['limite'])) : null;
        if ($limite) $linhas = array_slice($linhas, 0, $limite);

        $precos = array_filter(array_map(function ($l) { return $l['valor_declarado']; }, $linhas));
        responder([
            'combustivel'  => COMBUSTIVEIS[$slug]['nome'],
            'slug'         => $slug,
            'regiao'       => 'Maceió e região metropolitana, Alagoas, Brasil',
            'fonte'        => FONTE,
            'licenca'      => LICENCA,
            'atualizadoEm' => date('c'),
            'totalPostos'  => count($linhas),
            'precoMinimo'  => $precos ? (float)min($precos) : null,
            'precoMedio'   => $precos ? round(array_sum($precos) / count($precos), 3) : null,
            'conteudo'     => array_map(function ($l) { return formatar($l); }, $linhas),
        ]);
    }

    /* ---------- Perto de mim (app "Gasolina Perto" do relógio Garmin) ----------
     * Resposta mínima, pensada para a memória pequena do relógio (FR55 = 128 KB para o app):
     * sem JSON bonito, chaves de 1 letra e cada posto como lista, não como objeto.
     *   GET /gasolina/api/perto?lat=-9.6498&lon=-35.7089&c=1&n=5&r=5
     *   c = código SEFAZ (1 gasolina comum, 2 aditivada, 3 álcool, 4 diesel comum, 5 diesel aditivado, 6 GNV)
     *   n = quantos postos (1 a 8, padrão 5) · r = raio inicial em km (1 a 30, padrão 5)
     * Se vierem menos de n postos no raio, ele dobra (5 → 10 → 20 → 40 km) e devolve em "r" o raio usado.
     * Postos sem coordenada (NULL) ficam de fora: sem posição não há distância nem seta.
     * Resposta: {"c":1,"r":5,"t":agora,"m":menor,"p":[[nome, preço, km, lat, lon, data_venda_unix, bairro], ...]}
     */
    if ($rota === 'perto') {
        header('Cache-Control: private, max-age=60');
        $lat = isset($_GET['lat']) && is_numeric($_GET['lat']) ? (float)$_GET['lat'] : null;
        $lon = isset($_GET['lon']) && is_numeric($_GET['lon']) ? (float)$_GET['lon'] : null;
        if ($lat === null || $lon === null || abs($lat) > 90 || abs($lon) > 180 || ($lat == 0 && $lon == 0)) {
            http_response_code(400);
            echo json_encode(['e' => 'Informe lat e lon válidos.'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        $cod = (int)($_GET['c'] ?? 1);
        if (!slugDoCodigo($cod)) $cod = 1;
        $n = max(1, min(8, (int)($_GET['n'] ?? 5)));
        $r = max(1.0, min(30.0, (float)($_GET['r'] ?? 5)));

        $st = banco()->prepare(
            "SELECT p.nome_fantasia, p.razao_social, p.bairro, p.latitude, p.longitude,
                    pa.valor_declarado, pa.data_venda
               FROM precos_atuais pa JOIN postos p USING (cnpj)
              WHERE pa.combustivel = ? AND pa.valor_declarado IS NOT NULL
                AND p.latitude IS NOT NULL AND p.longitude IS NOT NULL"
        );
        $st->execute([$cod]);
        $todos = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $l) {
            $la = (float)$l['latitude']; $lo = (float)$l['longitude'];
            if ($la == 0 && $lo == 0) continue;               // "0,0" da SEFAZ = sem coordenada
            $dLat = deg2rad($la - $lat); $dLon = deg2rad($lo - $lon);
            $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat)) * cos(deg2rad($la)) * sin($dLon / 2) ** 2;
            $l['km'] = 6371 * 2 * atan2(sqrt($a), sqrt(1 - $a));
            $todos[] = $l;
        }
        // mais barato primeiro; empate de preço → o mais perto
        usort($todos, function ($x, $y) {
            return [(float)$x['valor_declarado'], $x['km']] <=> [(float)$y['valor_declarado'], $y['km']];
        });
        while (true) {
            $perto = array_values(array_filter($todos, function ($l) use ($r) { return $l['km'] <= $r; }));
            if (count($perto) >= $n || $r >= 40) break;
            $r = min(40.0, $r * 2);
        }
        $perto = array_slice($perto, 0, $n);

        $saida = [];
        foreach ($perto as $l) {
            $saida[] = [
                nomeCurto($l['nome_fantasia'] ?: $l['razao_social']),
                round((float)$l['valor_declarado'], 3),
                round($l['km'], 2),
                round((float)$l['latitude'], 5),
                round((float)$l['longitude'], 5),
                strtotime($l['data_venda']),
                mb_substr(mb_convert_case(mb_strtolower(trim($l['bairro'])), MB_CASE_TITLE), 0, 16),
            ];
        }
        echo json_encode([
            'c' => $cod,
            'r' => $r + 0,
            't' => time(),
            'm' => $saida ? $saida[0][1] : null,
            'p' => $saida,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    /* ---------- Um posto ---------- */
    if ($rota === 'posto') {
        $cnpj = preg_replace('/\D/', '', $_GET['cnpj'] ?? '');
        if (strlen($cnpj) !== 14) responder(['erro' => 'CNPJ inválido. Use os 14 dígitos.'], 400);

        $st = banco()->prepare(
            "SELECT pa.combustivel, pa.produto, pa.valor_declarado, pa.valor_venda, pa.data_venda,
                    p.cnpj, p.razao_social, p.nome_fantasia, p.logradouro, p.numero, p.bairro,
                    p.cep, p.municipio, p.codigo_ibge, p.uf, p.latitude, p.longitude
               FROM precos_atuais pa JOIN postos p USING (cnpj)
              WHERE p.cnpj = ? ORDER BY pa.combustivel"
        );
        $st->execute([$cnpj]);
        $linhas = $st->fetchAll(PDO::FETCH_ASSOC);
        if (!$linhas) responder(['erro' => 'Posto não encontrado.'], 404);

        $combustiveis = [];
        foreach ($linhas as $l) {
            $slug = slugDoCodigo($l['combustivel']);
            $reg = formatar($l, true);
            $combustiveis[$slug] = [
                'combustivel' => COMBUSTIVEIS[$slug]['nome'],
                'produto'     => $reg['produto'],
                'historico'   => $reg['historico'],
            ];
        }
        $primeiro = formatar($linhas[0]);
        responder([
            'estabelecimento' => $primeiro['estabelecimento'],
            'combustiveis'    => $combustiveis,
            'pagina'          => "https://alequizao.com/gasolina/posto/$cnpj",
            'fonte'           => FONTE,
            'licenca'         => LICENCA,
        ]);
    }

    /* ---------- Histórico ---------- */
    if ($rota === 'historico') {
        $cnpj = preg_replace('/\D/', '', $_GET['cnpj'] ?? '');
        if (strlen($cnpj) !== 14) responder(['erro' => 'CNPJ inválido. Use os 14 dígitos.'], 400);
        $slug = $_GET['combustivel'] ?? 'gasolina-comum';
        if (!isset(COMBUSTIVEIS[$slug])) {
            responder(['erro' => 'Combustível desconhecido.', 'validos' => array_keys(COMBUSTIVEIS)], 400);
        }

        $st = banco()->prepare(
            "SELECT valor_declarado, data_venda FROM precos
              WHERE cnpj = ? AND combustivel = ? AND valor_declarado IS NOT NULL
              ORDER BY data_venda"
        );
        $st->execute([$cnpj, COMBUSTIVEIS[$slug]['cod']]);
        $h = $st->fetchAll(PDO::FETCH_ASSOC);
        if (!$h) responder(['erro' => 'Sem histórico para este posto e combustível.'], 404);

        $nome = banco()->prepare("SELECT nome_fantasia, razao_social FROM postos WHERE cnpj = ?");
        $nome->execute([$cnpj]);
        $p = $nome->fetch(PDO::FETCH_ASSOC);

        responder([
            'cnpj'        => $cnpj,
            'posto'       => $p['nome_fantasia'] ?: $p['razao_social'],
            'combustivel' => COMBUSTIVEIS[$slug]['nome'],
            'registros'   => count($h),
            'fonte'       => FONTE,
            'licenca'     => LICENCA,
            'historico'   => array_map(function ($r) {
                return ['preco' => (float)$r['valor_declarado'], 'data' => date('c', strtotime($r['data_venda']))];
            }, $h),
        ]);
    }

    responder(['erro' => 'Rota desconhecida.', 'documentacao' => 'https://alequizao.com/gasolina/api/'], 404);

} catch (Throwable $e) {
    responder(['erro' => 'Falha interna ao consultar os dados.'], 500);
}
