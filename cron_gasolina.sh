#!/bin/bash
# ALEQUIZÃO Combustíveis · Desenvolvido por Alequizao <alequizao.dev@gmail.com>
# https://github.com/alequizao · © 2026 Alequizao. Todos os direitos reservados.
#
# Rotina horária: coleta na SEFAZ, grava no banco, publica os arquivos de dados
# e deixa o cache do site quente.
set -u
PASTA="$(cd "$(dirname "$0")" && pwd)"

echo "=== $(date '+%F %T') sincronizando com a SEFAZ"
php "$PASTA/sincronizar.php"

echo "=== gerando os arquivos públicos de dados"
php "$PASTA/gerar_dados.php"

echo "=== aquecendo o cache do site"
for c in 1 2 3 4 5 6; do
  curl -s -m 120 -o /dev/null \
    -X POST "http://127.0.0.1/gasolina/index.php?consulta=precos" \
    -H "Host: alequizao.com" -H "Content-Type: application/json" \
    -d "{\"codTipoCombustivel\":$c,\"latitude\":-9.6432331,\"longitude\":-35.7190686,\"raio\":15}"
done
echo "=== $(date '+%F %T') concluído"
