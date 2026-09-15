/*
 * ALEQUIZÃO Combustíveis · Desenvolvido por Alequizao <alequizao.dev@gmail.com>
 * https://github.com/alequizao · © 2026 Alequizao. Todos os direitos reservados.
 */
/* ALEQUIZÃO - service worker (PWA)
   v2: a PÁGINA passa a ser network-first. Assim uma atualização no servidor
   chega ao visitante na mesma hora, em vez de ficar presa no cache. */
const VERSION = 'alequizao-gasolina-v2';
const SHELL = [
  '/gasolina/manifest.webmanifest',
  '/gasolina/favicon.svg',
  '/gasolina/icons/icon-192.png',
  '/gasolina/icons/icon-512.png'
];

self.addEventListener('install', (e) => {
  e.waitUntil(caches.open(VERSION).then((c) => c.addAll(SHELL)).then(() => self.skipWaiting()));
});

self.addEventListener('activate', (e) => {
  e.waitUntil(
    caches.keys()
      .then((ks) => Promise.all(ks.filter((k) => k !== VERSION).map((k) => caches.delete(k))))
      .then(() => self.clients.claim())
  );
});

self.addEventListener('message', (e) => {
  if (e.data === 'pular-espera') self.skipWaiting();
});

self.addEventListener('fetch', (e) => {
  const req = e.request;
  const isApi = req.url.includes('consulta=precos');
  const isPagina = req.mode === 'navigate' || (req.headers.get('accept') || '').includes('text/html');

  if (req.method !== 'GET' && !isApi) return;

  // Página e preços: rede primeiro, cache só como rede de segurança (offline).
  if (isApi || isPagina) {
    const chave = isApi ? 'ultima-consulta' : '/gasolina/';
    e.respondWith(
      fetch(req).then((res) => {
        const copia = res.clone();
        caches.open(VERSION).then((c) => c.put(chave, copia));
        return res;
      }).catch(() => caches.open(VERSION).then((c) => c.match(chave)))
    );
    return;
  }

  // Ícones, CSS e afins: cache primeiro (não mudam).
  e.respondWith(
    caches.match(req).then((hit) => hit || fetch(req).then((res) => {
      if (res.ok && req.url.startsWith(self.location.origin)) {
        const copia = res.clone();
        caches.open(VERSION).then((c) => c.put(req, copia));
      }
      return res;
    }))
  );
});
