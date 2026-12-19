'use strict';

/**
 * Gerencia o registro do Service Worker, verifica se TODOS os recursos offline
 * estão efetivamente salvos no Cache Storage antes de exibir "Pronto para jogar sem internet"
 * e oferece o botão de instalação no Chrome (Android) além das instruções para Safari (iPhone).
 */
(function () {
    const elStatus = document.getElementById('pwa-offline-status');
    const btnInstall = document.getElementById('btn-pwa-install');
    const elInstallHint = document.getElementById('pwa-install-hint');

    let deferredPrompt = null;

    function setOfflineStatus(state, text) {
        if (!elStatus) return;
        elStatus.textContent = text;
        elStatus.className = 'badge pwa-status-' + state;
    }

    function isStandaloneMode() {
        return (window.matchMedia && window.matchMedia('(display-mode: standalone)').matches)
            || window.navigator.standalone === true;
    }

    function querySwOfflineReady(worker) {
        return new Promise(function (resolve) {
            if (!worker || typeof MessageChannel === 'undefined') {
                resolve(false);
                return;
            }
            const channel = new MessageChannel();
            const timer = window.setTimeout(function () { resolve(false); }, 3000);
            channel.port1.onmessage = function (ev) {
                window.clearTimeout(timer);
                resolve(Boolean(ev.data && ev.data.ready));
            };
            try {
                worker.postMessage({ type: 'CHECK_OFFLINE_READY' }, [channel.port2]);
            } catch (_) {
                window.clearTimeout(timer);
                resolve(false);
            }
        });
    }

    async function refreshOfflineBadge(registration) {
        const activeWorker = navigator.serviceWorker.controller || (registration && registration.active);
        if (!activeWorker) {
            setOfflineStatus('loading', 'Preparando modo sem internet...');
            return;
        }
        const ready = await querySwOfflineReady(activeWorker);
        if (ready) {
            setOfflineStatus('ready', 'Pronto para jogar sem internet');
        } else {
            setOfflineStatus('loading', 'Salvando recursos para uso offline...');
        }
    }

    window.addEventListener('beforeinstallprompt', function (ev) {
        ev.preventDefault();
        deferredPrompt = ev;
        if (btnInstall) {
            btnInstall.classList.remove('hidden');
        }
    });

    window.addEventListener('appinstalled', function () {
        deferredPrompt = null;
        if (btnInstall) {
            btnInstall.classList.add('hidden');
        }
        if (elInstallHint) {
            elInstallHint.textContent = 'Bingando instalado neste aparelho! Abra pelo ícone na tela inicial quando quiser jogar.';
        }
    });

    if (btnInstall) {
        btnInstall.addEventListener('click', async function () {
            if (!deferredPrompt) return;
            btnInstall.disabled = true;
            try {
                deferredPrompt.prompt();
                await deferredPrompt.userChoice;
            } catch (_) {
            } finally {
                deferredPrompt = null;
                btnInstall.disabled = false;
                btnInstall.classList.add('hidden');
            }
        });
    }

    if (isStandaloneMode() && elInstallHint) {
        elInstallHint.textContent = 'Você já está usando o Bingando instalado como aplicativo.';
    }

    function updateOfflineLinkHints() {
        const isOffline = (typeof navigator !== 'undefined' && navigator.onLine === false);
        document.querySelectorAll('.offline-links-hint').forEach(function (el) {
            el.classList.toggle('hidden', !isOffline);
        });
    }
    window.addEventListener('online', updateOfflineLinkHints);
    window.addEventListener('offline', updateOfflineLinkHints);
    updateOfflineLinkHints();

    if ('serviceWorker' in navigator) {
        setOfflineStatus('loading', 'Preparando modo sem internet...');

        navigator.serviceWorker.addEventListener('message', function (ev) {
            if (ev.data && ev.data.type === 'OFFLINE_STATUS') {
                if (ev.data.ready) {
                    setOfflineStatus('ready', 'Pronto para jogar sem internet');
                }
            }
        });

        navigator.serviceWorker.addEventListener('controllerchange', function () {
            navigator.serviceWorker.getRegistration().then(function (reg) {
                refreshOfflineBadge(reg);
            });
        });

        window.addEventListener('load', function () {
            navigator.serviceWorker.register('./sw.js', { scope: './' })
                .then(function (registration) {
                    if (registration.installing) {
                        registration.installing.addEventListener('statechange', function () {
                            if (this.state === 'activated') {
                                refreshOfflineBadge(registration);
                            }
                        });
                    }
                    return navigator.serviceWorker.ready.then(function (readyReg) {
                        return refreshOfflineBadge(readyReg);
                    });
                })
                .catch(function () {
                    setOfflineStatus('warn', 'Modo offline requer conexão segura (HTTPS)');
                });
        });
    } else {
        setOfflineStatus('warn', 'Navegador sem suporte a instalação offline');
    }
})();
