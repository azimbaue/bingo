'use strict';

/**
 * Service Worker do Bingando — Diversão em família.
 *
 * - Pré-armazena apenas recursos públicos estáticos e o shell do modo local (zero CDN).
 * - NUNCA armazena em cache respostas da API (api.php), salas online autenticadas (sala.php),
 *   painel de acompanhamento (acompanhar.php), PDFs privados (pdf.php), credenciais do Instagram,
 *   chaves de recuperação ou requisições POST.
 */

const CACHE_NAME = 'bingando-offline-v4';

const PRECACHE_URLS = [
    './',
    './local.php',
    './manifest.webmanifest',
    './assets/css/style.css',
    './assets/js/home.js',
    './assets/js/pwa.js',
    './assets/js/local-db.js',
    './assets/js/local-rules.js',
    './assets/js/pdf-local.js',
    './assets/js/local-app.js',
    './img/logo_gambare.png',
    './img/Bingando_Tela_Inicial_WhatsApp.webp',
    './img/Bingando_02_Escolha_Modo.webp',
    './img/Bingando_03_Configuracao.webp',
    './img/Bingando_04_Cartelas.webp',
    './img/Bingando_05_Sorteio.webp',
    './img/Bingando_06_Encerramento.webp',
    './img/Bingando_Icone_192.png',
    './img/Bingando_Icone_512.png',
    './img/Bingando_Icone_180.png',
];

function isForbiddenToCache(urlObj) {
    const p = urlObj.pathname.toLowerCase();
    const s = urlObj.search.toLowerCase();

    // Nunca guardar API, salas online, painel ao vivo, PDFs autenticados ou segredos
    if (
        p.endsWith('/api.php') ||
        p.endsWith('/sala.php') ||
        p.endsWith('/acompanhar.php') ||
        p.endsWith('/pdf.php') ||
        p.includes('/config/') ||
        p.includes('/storage/') ||
        s.includes('token') ||
        s.includes('secret') ||
        s.includes('chave') ||
        s.includes('recuperar') ||
        s.includes('sala=')
    ) {
        return true;
    }
    return false;
}

async function areAllPrecacheAssetsStored() {
    const cache = await caches.open(CACHE_NAME);
    for (let i = 0; i < PRECACHE_URLS.length; i++) {
        const reqUrl = new URL(PRECACHE_URLS[i], self.registration.scope).href;
        const match = await cache.match(reqUrl, { ignoreSearch: false });
        if (!match) {
            return false;
        }
    }
    return true;
}

self.addEventListener('install', function (event) {
    event.waitUntil(
        caches.open(CACHE_NAME).then(function (cache) {
            // Garante requisição limpa sem cache HTTP antigo durante instalação
            const requests = PRECACHE_URLS.map(function (u) {
                return new Request(u, { cache: 'reload', credentials: 'omit' });
            });
            return cache.addAll(requests);
        }).then(function () {
            return self.skipWaiting();
        })
    );
});

self.addEventListener('activate', function (event) {
    event.waitUntil(
        caches.keys().then(function (keys) {
            return Promise.all(
                keys.map(function (key) {
                    if (key !== CACHE_NAME && key.indexOf('bingando-offline-') === 0) {
                        return caches.delete(key);
                    }
                    return Promise.resolve();
                })
            );
        }).then(function () {
            return self.clients.claim();
        }).then(async function () {
            const ready = await areAllPrecacheAssetsStored();
            const clients = await self.clients.matchAll({ type: 'window' });
            clients.forEach(function (client) {
                client.postMessage({ type: 'OFFLINE_STATUS', ready: ready, cacheName: CACHE_NAME });
            });
        })
    );
});

self.addEventListener('message', function (event) {
    const msg = event.data || {};
    if (msg.type === 'CHECK_OFFLINE_READY') {
        event.waitUntil(
            areAllPrecacheAssetsStored().then(function (ready) {
                if (event.ports && event.ports[0]) {
                    event.ports[0].postMessage({ ready: ready, cacheName: CACHE_NAME });
                } else if (event.source) {
                    event.source.postMessage({ type: 'OFFLINE_STATUS', ready: ready, cacheName: CACHE_NAME });
                }
            })
        );
    }
});

self.addEventListener('fetch', function (event) {
    const request = event.request;
    if (request.method !== 'GET') {
        return;
    }

    const url = new URL(request.url);
    if (url.origin !== self.location.origin) {
        return;
    }

    if (isForbiddenToCache(url)) {
        // Rede pura: nunca guarda em cache respostas privadas da API, salas ou credenciais
        return;
    }

    // Normaliza /index.php para ./ no cache
    const scopePath = new URL('./', self.registration.scope).pathname;
    const isHomePage = (url.pathname === scopePath || url.pathname === scopePath + 'index.php') && url.search === '';
    const isLocalPage = url.pathname === scopePath + 'local.php' && url.search === '';

    if (isHomePage || isLocalPage) {
        const cacheKey = new URL(isLocalPage ? './local.php' : './', self.registration.scope).href;
        event.respondWith(
            fetch(request, { credentials: 'omit' })
                .then(function (networkResp) {
                    if (networkResp && networkResp.ok && networkResp.status === 200) {
                        const copy = networkResp.clone();
                        caches.open(CACHE_NAME).then(function (cache) {
                            cache.put(cacheKey, copy);
                        });
                    }
                    return networkResp;
                })
                .catch(function () {
                    return caches.match(cacheKey);
                })
        );
        return;
    }

    // Recursos estáticos do modo local (CSS, JS, logo, ícones, manifesto): cache-first
    event.respondWith(
        caches.match(request).then(function (cached) {
            if (cached) {
                return cached;
            }
            return fetch(request);
        })
    );
});
