import { onBeforeUnmount, onMounted } from 'vue';

const MOBILE_APP_VIEWPORT =
    'width=device-width, initial-scale=1, maximum-scale=1, user-scalable=no, viewport-fit=cover';
const DEFAULT_VIEWPORT =
    'width=device-width, initial-scale=1, viewport-fit=cover';

function preventPinchGesture(event) {
    event.preventDefault();
}

function preventMultiTouchZoom(event) {
    if (event.touches && event.touches.length > 1) {
        event.preventDefault();
    }
}

function setMetaContent(name, content) {
    const meta = document.querySelector(`meta[name="${name}"]`);
    if (meta) {
        meta.setAttribute('content', content);
    }
}

export function useMobileAppLock({ themeColor = '#ffffff' } = {}) {
    onMounted(() => {
        document.documentElement.classList.remove('dark');
        document.documentElement.classList.add('rqc-mobile-app');
        document.body.classList.add('rqc-mobile-app');
        setMetaContent('viewport', MOBILE_APP_VIEWPORT);
        setMetaContent('theme-color', themeColor);

        document.addEventListener('gesturestart', preventPinchGesture, {
            passive: false,
        });
        document.addEventListener('gesturechange', preventPinchGesture, {
            passive: false,
        });
        document.addEventListener('gestureend', preventPinchGesture, {
            passive: false,
        });
        document.addEventListener('touchmove', preventMultiTouchZoom, {
            passive: false,
        });
    });

    onBeforeUnmount(() => {
        document.documentElement.classList.remove('rqc-mobile-app');
        document.body.classList.remove('rqc-mobile-app');
        setMetaContent('viewport', DEFAULT_VIEWPORT);
        setMetaContent('theme-color', '#ffffff');

        document.removeEventListener('gesturestart', preventPinchGesture);
        document.removeEventListener('gesturechange', preventPinchGesture);
        document.removeEventListener('gestureend', preventPinchGesture);
        document.removeEventListener('touchmove', preventMultiTouchZoom);
    });
}
