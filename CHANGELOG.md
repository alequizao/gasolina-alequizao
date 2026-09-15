# Changelog

## v2.1.0 — 2026-09-15

### Corrigido
- **Postos faltando na lista.** A API da SEFAZ limita a busca por geolocalização a
  15 km de raio, então parte dos postos do próprio município ficava de fora. Agora
  o backend combina a busca por raio com a busca por município (os dois municípios
  mais representados na região) e une os resultados por CNPJ, sem duplicar.
  Em Maceió: de 87 para 129 postos na gasolina comum, 128 no álcool, 22 no GNV.

## v2.0.0 — 2026-09-15

Reescrita do backend e do que estava quebrado ou faltando.

### Corrigido
- **Backend migrado para a API Economiza Alagoas.** A API antiga da SEFAZ
  (`sfz_nfce_api`) foi desativada e respondia 403/404 — o site vinha servindo
  cache de junho ou erro 502.
- **Token da SEFAZ exposto no JavaScript** da página: removido (o PHP já era o
  proxy autenticado).
- **Backup `.bak` servido em texto puro** pela web, com o token dentro. Removido,
  e `.htaccess` passou a bloquear arquivos internos.
- **SSR não injetava nada** (apontava para o cache antigo): a página chegava vazia
  ao Google.
- **Menu hamburguer não abria** no celular e os itens do menu eram links mortos.
- **Clique em âncora refazia a consulta inteira** e jogava a rolagem fora.

### Adicionado
- Mapa interativo (Leaflet + OpenStreetMap) com todos os postos, preço em cada
  ponto, cores por faixa de preço, agrupamento por região, distância até você,
  avaliações e rota.
- Atualização automática dos preços a cada 3 minutos, sem recarregar a página.
- PWA: manifest, ícones e service worker (funciona offline com a última consulta).
- Favicon próprio em SVG, ICO e PNG.
- Página própria por combustível (título, descrição, H1 e canonical), tabela dos
  10 postos mais baratos no HTML, dados estruturados schema.org e sitemap.
