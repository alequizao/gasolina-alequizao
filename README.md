# ⛽ ALEQUIZÃO — Preço dos combustíveis em Maceió e Alagoas

Consulta do preço da **gasolina, álcool, diesel e GNV** nos postos de Maceió e região,
com dados oficiais da **SEFAZ-AL** (programa Economiza Alagoas). Mostra os postos mais
baratos perto de você, a distância até cada um, o histórico de preço do posto e um mapa
com tudo isso.

🔗 **Online:** <https://alequizao.com/gasolina/>

## 📸 Telas do sistema

| Início | Mapa dos postos |
|:---:|:---:|
| <img src="docs/img/desktop.png" width="420"> | <img src="docs/img/mapa.png" width="420"> |

<details>
<summary>Mais telas</summary>

| API pública | Página de um posto |
|:---:|:---:|
| <img src="docs/img/api.png" width="420"> | <img src="docs/img/posto.png" width="300"> |

| Celular | Menu |
|:---:|:---:|
| <img src="docs/img/mobile.png" width="300"> | <img src="docs/img/menu-mobile.png" width="300"> |

| Posto no mapa | Página do álcool |
|:---:|:---:|
| <img src="docs/img/mapa-posto.png" width="300"> | <img src="docs/img/alcool.png" width="300"> |

</details>

## 🔌 API pública e dados abertos

Os preços ficam num banco MySQL alimentado de hora em hora e são publicados de graça,
sem chave, com CORS liberado — na **mesma estrutura da API Economiza Alagoas da SEFAZ-AL**,
para quem já consome a deles não precisar mudar nada.

📖 **Documentação:** <https://alequizao.com/gasolina/api-docs>

```bash
# Os 5 postos com álcool mais barato
curl 'https://alequizao.com/gasolina/api/precos?combustivel=alcool&limite=5'

# Postos num raio de 3 km, com a distância calculada
curl 'https://alequizao.com/gasolina/api/precos?lat=-9.6498&lon=-35.7089&raio=3'

# Um posto, com histórico de preço
curl 'https://alequizao.com/gasolina/api/posto/17698076000135'

# Os 5 mais baratos perto de você, resposta mínima (usada pelo app Gasolina Perto do relógio Garmin)
# c = 1 gasolina comum, 2 aditivada, 3 álcool, 4 diesel comum, 5 diesel aditivado, 6 GNV
curl 'https://alequizao.com/gasolina/api/perto?lat=-9.6498&lon=-35.7089&c=1&n=5'
# {"c":1,"r":5,"t":1790337491,"m":6.65,"p":[["Nicolau Ferreira",6.65,3.8,-9.62842,-35.73597,1790292962,"Cidade Alta"], ...]}
#   cada posto: [nome curto, preço, km, lat, lon, data do preço (unix), bairro]; o raio dobra (5→40 km) se vier pouco
```

Também em arquivo de URL fixa: `dados/gasolina-comum.json` e `.csv` (um par por
combustível, mais o catálogo em `dados/index.json`).

**Licença dos dados:** públicos, da SEFAZ-AL. Uso livre, inclusive por sistemas de IA,
com atribuição a <https://alequizao.com/gasolina/>.

## Recursos

- **Preços oficiais da SEFAZ-AL**, atualizados todo dia.
- **Mapa interativo** (Leaflet + OpenStreetMap, sem chave paga) com todos os postos,
  o preço em cada ponto, cores por faixa de preço e agrupamento por região.
- **Ordenação pelo mais barato** e distância até você, via geolocalização do navegador.
- **Histórico de preço** de cada posto, com indicação de alta ou queda.
- **Atualização automática** a cada 3 minutos, sem recarregar a página.
- **PWA**: instalável na tela inicial e funciona offline com a última consulta.
- **Compartilhar no WhatsApp** o preço encontrado.
- **SEO**: uma página por combustível e **uma página por posto**, conteúdo renderizado
  no servidor, dados estruturados schema.org (`GasStation`, `ItemList`, `FAQPage`,
  `Dataset`), `llms.txt` e sitemap com todas as URLs.

## Como funciona

```
        de hora em hora                        sob demanda
SEFAZ-AL ──► sincronizar.php ──► MySQL ──┬──► index.php   (site)
                                         ├──► api.php     (API pública)
                                         ├──► posto.php   (página do posto)
                                         └──► gerar_dados.php ──► dados/*.json|csv
```

O **banco é a fonte de verdade**: guarda os postos, o preço atual de cada combustível e
o histórico completo — que a API da SEFAZ não devolve. Site, API e arquivos de dados leem
dele, então mostram sempre os mesmos números, e a consulta responde em milissegundos.

Duas particularidades que valem saber:

- A API da SEFAZ **limita a busca por geolocalização a 15 km**, o que deixava de fora
  parte dos postos do próprio município. A coleta combina busca por raio e por município
  e une por CNPJ (em Maceió: 87 → 129 postos).
- O histórico só recebe uma linha nova **quando o preço muda**. Gravar toda coleta
  encheria o banco com ~12 mil linhas por dia sem informação nova.

## Instalação

```bash
git clone https://github.com/alequizao/gasolina-alequizao.git
cd gasolina-alequizao

cp .env.example .env              # AppToken da SEFAZ-AL
cp config.example.php config.php  # acesso ao banco
mysql -e "CREATE DATABASE \`gasolina-api\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
mysql "gasolina-api" < schema.sql
mkdir -p cache dados && chmod 755 cache dados

php sincronizar.php && php gerar_dados.php   # primeira carga
```

Requer **PHP 7.4+** com cURL e PDO/MySQL, **MySQL 5.7+** e Apache com `mod_rewrite`.
Agende a coleta:

```cron
17 * * * * /caminho/do/projeto/cron_gasolina.sh >> /var/log/gasolina-cron.log 2>&1
```

## Estrutura

| Arquivo | Função |
|---|---|
| `index.php` | Site: consulta, mapa, SSR, SEO e a interface toda |
| `api.php` | API pública (`/api/...`) |
| `api-docs.php` | Documentação da API e dos dados abertos (`/api-docs`) |
| `posto.php` | Página de um posto (`/posto/{cnpj}`) |
| `sincronizar.php` | Coleta na SEFAZ e grava no banco |
| `gerar_dados.php` | Publica os JSON e CSV de `/dados/` |
| `limpar.php` | Remove do histórico preços repetidos |
| `schema.sql` | Estrutura do banco |
| `llms.txt` | Guia da API e dos dados para agentes de IA |
| `sitemap.php` | Sitemap gerado na hora (`/sitemap.xml` via rewrite) |
| `sw.js` | Service worker do PWA (página e preços em network-first) |
| `manifest.webmanifest` | Manifesto do PWA |
| `cron_gasolina.sh` | Aquece o cache dos 6 combustíveis |
| `.htaccess` | Rotas, MIME, cache e bloqueio de arquivos internos |

## Rotas

`/gasolina/` · `/gasolina/aditivada` · `/alcool` · `/diesel/comum` · `/diesel/aditivado` · `/gnv`

## 👨‍💻 Desenvolvedor

Sistema desenvolvido sob medida por **Alequizao**.

- **E-mail:** alequizao.dev@gmail.com
- **GitHub:** [@alequizao](https://github.com/alequizao)

Quer um sistema como este para o seu negócio? Entre em contato.

---

© 2026 Alequizao · Código proprietário, desenvolvido sob encomenda.
Uso, cópia ou redistribuição somente com autorização.
Preços são de domínio público, fornecidos pela SEFAZ-AL.
