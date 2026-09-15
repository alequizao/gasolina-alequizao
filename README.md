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

| Celular | Menu |
|:---:|:---:|
| <img src="docs/img/mobile.png" width="300"> | <img src="docs/img/menu-mobile.png" width="300"> |

| Posto no mapa | Página do álcool |
|:---:|:---:|
| <img src="docs/img/mapa-posto.png" width="300"> | <img src="docs/img/alcool.png" width="300"> |

</details>

## Recursos

- **Preços oficiais da SEFAZ-AL**, atualizados todo dia.
- **Mapa interativo** (Leaflet + OpenStreetMap, sem chave paga) com todos os postos,
  o preço em cada ponto, cores por faixa de preço e agrupamento por região.
- **Ordenação pelo mais barato** e distância até você, via geolocalização do navegador.
- **Histórico de preço** de cada posto, com indicação de alta ou queda.
- **Atualização automática** a cada 3 minutos, sem recarregar a página.
- **PWA**: instalável na tela inicial e funciona offline com a última consulta.
- **Compartilhar no WhatsApp** o preço encontrado.
- **SEO**: uma página por combustível, conteúdo renderizado no servidor, dados
  estruturados schema.org (`GasStation`, `ItemList`, `FAQPage`) e sitemap.

## Como funciona

```
Navegador ──► index.php?consulta=precos ──► proxy Economiza Alagoas ──► SEFAZ-AL
                     │                              │
                     └── cache de 15 min            └── AppToken e histórico
```

O `index.php` acumula três papéis: **proxy autenticado** (o token nunca chega ao
navegador), **cache** de 15 minutos por combustível e região, e **tradutor** da resposta
da SEFAZ para o formato que o front consome. Quando a API falha, ele serve o último
cache válido em vez de quebrar a tela.

## Instalação

```bash
git clone https://github.com/alequizao/gasolina-alequizao.git
cd gasolina-alequizao
cp .env.example .env     # coloque seu AppToken da SEFAZ-AL
mkdir -p cache && chmod 755 cache
```

Requer **PHP 7.4+** com cURL e um Apache com `mod_rewrite` (o `.htaccess` cuida das
rotas por combustível). Para manter o cache sempre quente, agende:

```cron
17 * * * * /caminho/do/projeto/cron_gasolina.sh >> /var/log/gasolina-cron.log 2>&1
```

## Estrutura

| Arquivo | Função |
|---|---|
| `index.php` | Proxy da API, cache, SSR, SEO e toda a interface |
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
