<script setup>
import UserAvatar from '@/Components/UserAvatar.vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';

defineProps({
    subtitle: { type: String, default: 'Input RQC' },
});

const page = usePage();
const user = computed(() => page.props.auth.user);
const menuOpen = ref(false);
const menuRef = ref(null);
const navigating = ref(false);
const pendingPath = ref('');

let skeletonTimer = null;
let offStart = null;
let offFinish = null;

const navItems = [
    {
        label: 'Input',
        route: 'rqc.index',
        pattern: 'rqc.index',
        icon: 'M11.35 3.836c-.065.21-.1.433-.1.664 0 .414.336.75.75.75h4.5a.75.75 0 00.75-.75 2.25 2.25 0 00-.1-.664m-5.8 0A2.251 2.251 0 0113.5 2.25H15c1.012 0 1.867.668 2.15 1.586m-5.8 0c-.376.023-.75.05-1.124.08C9.095 4.01 8.25 4.973 8.25 6.108V8.25m8.9-4.414c.376.023.75.05 1.124.08 1.131.094 1.976 1.057 1.976 2.192V16.5A2.25 2.25 0 0118 18.75h-2.25m-7.5-10.5H4.875c-.621 0-1.125.504-1.125 1.125v11.25c0 .621.504 1.125 1.125 1.125h9.75c.621 0 1.125-.504 1.125-1.125V18.75m-7.5-10.5h6.375c.621 0 1.125.504 1.125 1.125v9.375m-8.25-3l1.5 1.5 3-3.75',
    },
    {
        label: 'Riwayat',
        route: 'rqc.history',
        pattern: 'rqc.history*',
        icon: 'M12 6v6h4.5m4.5 0a9 9 0 11-18 0 9 9 0 0118 0z',
    },
    {
        label: 'Profile',
        route: 'rqc.profile',
        pattern: 'rqc.profile',
        icon: 'M15.75 6a3.75 3.75 0 11-7.5 0 3.75 3.75 0 017.5 0zM4.501 20.118a7.5 7.5 0 0114.998 0A17.933 17.933 0 0112 21.75c-2.676 0-5.216-.584-7.499-1.632z',
    },
];

const isFormPage = computed(
    () => route().current('rqc.input.*') || route().current('rqc.history.edit'),
);

function handleClickOutside(event) {
    if (menuRef.value && !menuRef.value.contains(event.target)) {
        menuOpen.value = false;
    }
}

function handleEscape(event) {
    if (event.key === 'Escape') {
        menuOpen.value = false;
    }
}

const RQC_VIEWPORT_CONTENT =
    'width=device-width, initial-scale=1, maximum-scale=1, user-scalable=no, viewport-fit=cover';
const DEFAULT_VIEWPORT_CONTENT =
    'width=device-width, initial-scale=1, viewport-fit=cover';

function preventPinchGesture(event) {
    event.preventDefault();
}

function preventMultiTouchZoom(event) {
    if (event.touches && event.touches.length > 1) {
        event.preventDefault();
    }
}

function isNavActive(item) {
    if (pendingPath.value) {
        if (item.route === 'rqc.index') {
            return pendingPath.value === '/rqc';
        }
        if (item.route === 'rqc.history') {
            return pendingPath.value.startsWith('/rqc/riwayat');
        }
        if (item.route === 'rqc.profile') {
            return pendingPath.value === '/rqc/profil';
        }
    }

    return route().current(item.pattern);
}

function clearSkeleton() {
    if (skeletonTimer) {
        clearTimeout(skeletonTimer);
        skeletonTimer = null;
    }
    navigating.value = false;
    pendingPath.value = '';
}

function setViewportContent(content) {
    const meta = document.querySelector('meta[name="viewport"]');
    if (meta) {
        meta.setAttribute('content', content);
    }
}

onMounted(() => {
    document.documentElement.classList.remove('dark');
    document.documentElement.classList.add('rqc-mobile-app');
    document.body.classList.add('rqc-mobile-app');
    setViewportContent(RQC_VIEWPORT_CONTENT);

    document.addEventListener('click', handleClickOutside);
    document.addEventListener('keydown', handleEscape);
    document.addEventListener('gesturestart', preventPinchGesture, { passive: false });
    document.addEventListener('gesturechange', preventPinchGesture, { passive: false });
    document.addEventListener('gestureend', preventPinchGesture, { passive: false });
    document.addEventListener('touchmove', preventMultiTouchZoom, { passive: false });

    offStart = router.on('start', (event) => {
        const visit = event.detail?.visit;
        if (!visit || visit.method !== 'get' || visit.preserveState) {
            return;
        }
        const nextPath = visit.url?.pathname ?? '';
        if (nextPath && nextPath === window.location.pathname && !visit.url?.search) {
            return;
        }
        menuOpen.value = false;
        pendingPath.value = nextPath;
        if (skeletonTimer) {
            clearTimeout(skeletonTimer);
        }
        skeletonTimer = setTimeout(() => {
            navigating.value = true;
        }, 70);
    });
    offFinish = router.on('finish', clearSkeleton);
});

onBeforeUnmount(() => {
    clearSkeleton();
    offStart?.();
    offFinish?.();

    document.documentElement.classList.remove('rqc-mobile-app');
    document.body.classList.remove('rqc-mobile-app');
    setViewportContent(DEFAULT_VIEWPORT_CONTENT);

    document.removeEventListener('click', handleClickOutside);
    document.removeEventListener('keydown', handleEscape);
    document.removeEventListener('gesturestart', preventPinchGesture);
    document.removeEventListener('gesturechange', preventPinchGesture);
    document.removeEventListener('gestureend', preventPinchGesture);
    document.removeEventListener('touchmove', preventMultiTouchZoom);
});
</script>

<template>
    <div class="flex min-h-[100dvh] w-full max-w-full flex-col overflow-x-clip bg-[#f5f7fb]">
        <header
            class="sticky top-0 z-20 border-b border-slate-200/70 bg-white/95 pt-[env(safe-area-inset-top)] backdrop-blur"
        >
            <div
                class="mx-auto flex w-full max-w-3xl items-center justify-between gap-3 px-4 py-3"
            >
                <component
                    :is="isFormPage ? 'div' : Link"
                    :href="isFormPage ? undefined : route('rqc.index')"
                    class="flex min-w-0 items-center gap-2.5"
                >
                    <img
                        src="/images/ap-logo.png"
                        alt="AP"
                        class="h-11 w-11 shrink-0 rounded-2xl object-cover shadow-sm shadow-slate-900/20"
                        draggable="false"
                    />
                    <span class="min-w-0">
                        <span class="flex items-center gap-1.5">
                            <span
                                class="truncate text-[17px] font-extrabold leading-tight tracking-tight text-slate-900"
                            >
                                CTQ Audit
                            </span>
                            <span
                                class="rounded-md bg-emerald-100 px-1.5 py-0.5 text-[10px] font-bold uppercase leading-none tracking-wide text-emerald-700"
                            >
                                RQC
                            </span>
                        </span>
                        <span class="mt-0.5 block text-xs font-medium text-slate-500">
                            {{ subtitle }}
                        </span>
                    </span>
                </component>

                <div ref="menuRef" class="relative shrink-0">
                    <button
                        type="button"
                        class="flex items-center gap-1 rounded-full bg-slate-100 py-1 pl-1 pr-2 transition hover:bg-slate-200/70 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-600"
                        aria-haspopup="menu"
                        :aria-expanded="menuOpen"
                        @click="menuOpen = !menuOpen"
                    >
                        <UserAvatar :name="user?.name" size="sm" />
                        <svg
                            class="h-4 w-4 text-slate-500 transition"
                            :class="menuOpen ? 'rotate-180' : ''"
                            fill="none"
                            viewBox="0 0 24 24"
                            stroke-width="1.8"
                            stroke="currentColor"
                        >
                            <path
                                stroke-linecap="round"
                                stroke-linejoin="round"
                                d="M19.5 8.25l-7.5 7.5-7.5-7.5"
                            />
                        </svg>
                    </button>

                    <Transition
                        enter-active-class="transition duration-100 ease-out"
                        enter-from-class="scale-95 opacity-0"
                        enter-to-class="scale-100 opacity-100"
                        leave-active-class="transition duration-75 ease-in"
                        leave-from-class="scale-100 opacity-100"
                        leave-to-class="scale-95 opacity-0"
                    >
                        <div
                            v-if="menuOpen"
                            class="absolute right-0 z-30 mt-2 w-60 origin-top-right overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-lg ring-1 ring-black/5"
                            role="menu"
                        >
                            <div class="flex items-center gap-2.5 border-b border-slate-100 px-3 py-3">
                                <UserAvatar :name="user?.name" size="md" />
                                <div class="min-w-0">
                                    <p class="truncate text-sm font-semibold text-slate-900">
                                        {{ user?.name }}
                                    </p>
                                    <p class="truncate text-xs text-slate-500">
                                        {{ user?.email }}
                                    </p>
                                </div>
                            </div>

                            <div class="p-1.5">
                                <Link
                                    :href="route('rqc.profile')"
                                    class="flex items-center gap-2 rounded-xl px-2.5 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                                    role="menuitem"
                                    @click="menuOpen = false"
                                >
                                    <svg
                                        class="h-4 w-4 text-slate-400"
                                        fill="none"
                                        viewBox="0 0 24 24"
                                        stroke-width="1.7"
                                        stroke="currentColor"
                                    >
                                        <path
                                            stroke-linecap="round"
                                            stroke-linejoin="round"
                                            d="M15.75 6a3.75 3.75 0 11-7.5 0 3.75 3.75 0 017.5 0zM4.501 20.118a7.5 7.5 0 0114.998 0A17.933 17.933 0 0112 21.75c-2.676 0-5.216-.584-7.499-1.632z"
                                        />
                                    </svg>
                                    Profil
                                </Link>
                                <Link
                                    :href="route('logout')"
                                    method="post"
                                    as="button"
                                    class="flex w-full items-center gap-2 rounded-xl px-2.5 py-2 text-left text-sm font-medium text-red-600 hover:bg-red-50"
                                    role="menuitem"
                                >
                                    <svg
                                        class="h-4 w-4 text-red-400"
                                        fill="none"
                                        viewBox="0 0 24 24"
                                        stroke-width="1.7"
                                        stroke="currentColor"
                                    >
                                        <path
                                            stroke-linecap="round"
                                            stroke-linejoin="round"
                                            d="M15.75 9V5.25A2.25 2.25 0 0013.5 3h-6a2.25 2.25 0 00-2.25 2.25v13.5A2.25 2.25 0 007.5 21h6a2.25 2.25 0 002.25-2.25V15m3 0l3-3m0 0l-3-3m3 3H9"
                                        />
                                    </svg>
                                    Keluar
                                </Link>
                            </div>
                        </div>
                    </Transition>
                </div>
            </div>
        </header>

        <main
            class="mx-auto w-full max-w-3xl flex-1 px-4 py-5"
            :class="isFormPage ? 'pb-0' : 'pb-32'"
        >
            <div
                v-if="navigating"
                class="animate-pulse space-y-4"
                aria-busy="true"
                aria-label="Memuat halaman"
            >
                <div class="space-y-2 pt-1">
                    <div class="h-7 w-44 rounded-xl bg-slate-200/80" />
                    <div class="h-3.5 w-60 rounded-lg bg-slate-200/60" />
                </div>

                <div
                    class="rounded-3xl bg-white p-4 shadow-sm ring-1 ring-slate-200/60"
                >
                    <div class="flex items-center justify-between gap-3">
                        <div class="h-4 w-32 rounded-lg bg-slate-200/80" />
                        <div class="h-6 w-20 rounded-full bg-slate-100" />
                    </div>
                    <div class="mt-4 grid grid-cols-2 gap-2.5">
                        <div class="h-16 rounded-2xl bg-slate-100" />
                        <div class="h-16 rounded-2xl bg-slate-100" />
                    </div>
                </div>

                <div class="space-y-3">
                    <div
                        v-for="n in 3"
                        :key="n"
                        class="flex items-center gap-3 rounded-3xl bg-white p-4 shadow-sm ring-1 ring-slate-200/60"
                    >
                        <div class="h-11 w-11 shrink-0 rounded-2xl bg-slate-100" />
                        <div class="min-w-0 flex-1 space-y-2">
                            <div class="h-4 w-3/5 rounded-lg bg-slate-200/80" />
                            <div class="h-3 w-2/5 rounded-lg bg-slate-100" />
                        </div>
                        <div class="h-8 w-16 shrink-0 rounded-xl bg-slate-100" />
                    </div>
                </div>
            </div>

            <slot v-else />
        </main>

        <nav
            v-if="!isFormPage"
            class="pointer-events-none fixed inset-x-0 bottom-3 z-20 pb-[env(safe-area-inset-bottom)]"
        >
            <div
                class="pointer-events-auto mx-auto flex w-fit items-center gap-0.5 rounded-full border border-white/70 bg-white/95 p-1 shadow-[0_10px_24px_-10px_rgba(15,23,42,0.35)] ring-1 ring-slate-200/70 backdrop-blur"
            >
                <Link
                    v-for="item in navItems"
                    :key="item.route"
                    :href="route(item.route)"
                    class="flex min-w-[62px] flex-col items-center rounded-full px-2.5 py-1.5 text-[10px] transition"
                    :class="
                        isNavActive(item)
                            ? 'bg-blue-50 font-semibold text-blue-700'
                            : 'font-medium text-slate-500 active:bg-slate-50'
                    "
                >
                    <span class="flex h-6 w-6 items-center justify-center">
                        <svg
                            class="h-5 w-5"
                            fill="none"
                            viewBox="0 0 24 24"
                            stroke-width="1.7"
                            stroke="currentColor"
                        >
                            <path
                                stroke-linecap="round"
                                stroke-linejoin="round"
                                :d="item.icon"
                            />
                        </svg>
                    </span>
                    {{ item.label }}
                </Link>
            </div>
        </nav>
    </div>
</template>
