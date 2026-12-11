import { computed, ref } from 'vue';

const DISMISS_STORAGE_KEY = 'rqc:pwa-banner-dismissed';

const deferredPrompt = ref(null);
const isStandalone = ref(false);
const isIos = ref(false);
const dismissed = ref(false);
let initialized = false;

function checkStandalone() {
    if (typeof window === 'undefined') {
        return false;
    }

    return (
        window.matchMedia?.('(display-mode: standalone)')?.matches === true ||
        window.navigator?.standalone === true
    );
}

function checkIos() {
    if (typeof window === 'undefined') {
        return false;
    }

    const ua = window.navigator?.userAgent ?? '';
    const platform = window.navigator?.platform ?? '';
    const maxTouchPoints = window.navigator?.maxTouchPoints ?? 0;

    return (
        /iphone|ipad|ipod/i.test(ua) ||
        (platform === 'MacIntel' && maxTouchPoints > 1)
    );
}

function registerServiceWorker() {
    if (typeof window === 'undefined') {
        return;
    }

    if (!('serviceWorker' in window.navigator) || !window.isSecureContext) {
        return;
    }

    const register = () => {
        window.navigator.serviceWorker
            .register('/sw.js', { scope: '/' })
            .catch(() => {});
    };

    if (document.readyState === 'complete') {
        register();
    } else {
        window.addEventListener('load', register, { once: true });
    }
}

export function initPwaSupport() {
    if (typeof window === 'undefined' || initialized) {
        return;
    }

    initialized = true;
    isStandalone.value = checkStandalone();
    isIos.value = checkIos();

    try {
        dismissed.value =
            window.localStorage.getItem(DISMISS_STORAGE_KEY) === '1';
    } catch {
        dismissed.value = false;
    }

    const mediaQuery = window.matchMedia?.('(display-mode: standalone)');
    const handleDisplayModeChange = () => {
        isStandalone.value = checkStandalone();
    };
    mediaQuery?.addEventListener?.('change', handleDisplayModeChange);

    window.addEventListener('beforeinstallprompt', (event) => {
        event.preventDefault();
        deferredPrompt.value = event;
    });

    window.addEventListener('appinstalled', () => {
        deferredPrompt.value = null;
        isStandalone.value = true;
    });

    registerServiceWorker();
}

export function usePwaInstall() {
    if (typeof window !== 'undefined' && !initialized) {
        initPwaSupport();
    }

    const canPromptInstall = computed(
        () => !isStandalone.value && Boolean(deferredPrompt.value),
    );

    const showIosHint = computed(() => isIos.value && !isStandalone.value);

    const shouldShowBanner = computed(
        () =>
            !dismissed.value &&
            (canPromptInstall.value || showIosHint.value),
    );

    async function triggerInstall() {
        const promptEvent = deferredPrompt.value;
        if (!promptEvent) {
            return;
        }

        await promptEvent.prompt();
        try {
            await promptEvent.userChoice;
        } finally {
            deferredPrompt.value = null;
        }
    }

    function dismissBanner() {
        dismissed.value = true;
        try {
            window.localStorage.setItem(DISMISS_STORAGE_KEY, '1');
        } catch {
            // Abaikan bila localStorage diblokir.
        }
    }

    return {
        isStandalone,
        canPromptInstall,
        showIosHint,
        shouldShowBanner,
        triggerInstall,
        dismissBanner,
    };
}
