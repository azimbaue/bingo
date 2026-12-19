'use strict';

(function (global) {
    const DB_NAME = 'bingando_local_v1';
    const DB_VERSION = 1;
    const STORE_NAME = 'rounds';
    const ACTIVE_KEY = 'active_round';

    function openDb() {
        return new Promise(function (resolve, reject) {
            if (typeof indexedDB === 'undefined') {
                reject(new Error('IndexedDB não está disponível neste navegador.'));
                return;
            }
            const req = indexedDB.open(DB_NAME, DB_VERSION);
            req.onupgradeneeded = function (ev) {
                const db = ev.target.result;
                if (!db.objectStoreNames.contains(STORE_NAME)) {
                    db.createObjectStore(STORE_NAME, { keyPath: 'id' });
                }
            };
            req.onsuccess = function (ev) {
                resolve(ev.target.result);
            };
            req.onerror = function () {
                reject(req.error || new Error('Não foi possível abrir o banco local (IndexedDB).'));
            };
        });
    }

    async function loadActiveRound() {
        const db = await openDb();
        return new Promise(function (resolve, reject) {
            const tx = db.transaction(STORE_NAME, 'readonly');
            const store = tx.objectStore(STORE_NAME);
            const req = store.get(ACTIVE_KEY);
            req.onsuccess = function () {
                resolve(req.result || null);
            };
            req.onerror = function () {
                reject(req.error || new Error('Erro ao ler a rodada local no IndexedDB.'));
            };
            tx.oncomplete = function () {
                db.close();
            };
        });
    }

    /**
     * Grava a rodada completa em transação readwrite e só resolve quando tx.oncomplete
     * confirmar a gravação em disco — garante que cada bola seja salva antes de exibir.
     */
    async function saveActiveRound(round) {
        const db = await openDb();
        const record = JSON.parse(JSON.stringify(round));
        record.id = ACTIVE_KEY;
        record.updated_at = new Date().toISOString();

        return new Promise(function (resolve, reject) {
            const tx = db.transaction(STORE_NAME, 'readwrite');
            const store = tx.objectStore(STORE_NAME);
            store.put(record);
            tx.oncomplete = function () {
                db.close();
                resolve(record);
            };
            tx.onerror = function () {
                db.close();
                reject(tx.error || new Error('Falha ao salvar a rodada local no IndexedDB.'));
            };
            tx.onabort = function () {
                db.close();
                reject(tx.error || new Error('Transação local abortada ao salvar a rodada.'));
            };
        });
    }

    async function clearActiveRound() {
        const db = await openDb();
        return new Promise(function (resolve, reject) {
            const tx = db.transaction(STORE_NAME, 'readwrite');
            tx.objectStore(STORE_NAME).delete(ACTIVE_KEY);
            tx.oncomplete = function () {
                db.close();
                resolve();
            };
            tx.onerror = function () {
                db.close();
                reject(tx.error || new Error('Falha ao limpar a rodada local.'));
            };
        });
    }

    const api = {
        DB_NAME,
        ACTIVE_KEY,
        loadActiveRound,
        saveActiveRound,
        clearActiveRound,
    };

    if (typeof module !== 'undefined' && module.exports) {
        module.exports = api;
    } else {
        global.BingandoLocalDB = api;
    }
})(typeof window !== 'undefined' ? window : globalThis);
