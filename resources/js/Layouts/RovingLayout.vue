<script setup>
import UserAvatar from '@/Components/UserAvatar.vue';
import { Link, usePage } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';

defineProps({
    subtitle: { type: String, default: 'Input RQC' },
});

const page = usePage();
const user = computed(() => page.props.auth.user);
const menuOpen = ref(false);
const menuRef = ref(null);

const navItems = [
    {
        label: 'Input RQC',
        route: 'rqc.index',
        pattern: 'rqc.index',
        icon: 'M11.35 3.836c-.065.21-.1.433-.1.664 0 .414.336.75.75.75h4.5a.75.75 0 00.75-.75 2.25 2.25 0 00-.1-.664m-5.8 0A2.251 2.251 0 0113.5 2.25H15c1.012 0 1.867.668 2.15 1.586m-5.8 0c-.376.023-.75.05-1.124.08C9.095 4.01 8.25 4.973 8.25 6.108V8.25m8.9-4.414c.376.023.75.05 1.124.08 1.131.094 1.976 1.057 1.976 2.192V16.5A2.25 2.25 0 0118 18.75h-2.25m-7.5-10.5H4.875c-.621 0-1.125.504-1.125 1.125v11.25c0 .621.504 1.125 1.125 1.125h9.75c.621 0 1.125-.504 1.125-1.125V18.75m-7.5-10.5h6.375c.621 0 1.125.504 1.125 1.125v9.375m-8.25-3l1.5 1.5 3-3.75',
    },
    {
        label: 'Riwayat',
        route: 'rqc.history',
        pattern: 'rqc.history*',
        icon: 'M12 6v6l4 2m5-2a9 9 0 11-18 0 9 9 0 0118 0z',
    },
];

const isInputPage = computed(() => route().current('rqc.input.*'));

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

onMounted(() => {
    document.addEventListener('click', handleClickOutside);
    document.addEventListener('keydown', handleEscape);
});

onBeforeUnmount(() => {
    document.removeEventListener('click', handleClickOutside);
    document.removeEventListener('keydown', handleEscape);
});
</script>

<template>
    <div class="flex min-h-screen flex-col bg-[#f5f7fb]">
        <header
            class="sticky top-0 z-20 border-b border-slate-200/70 bg-white/95 backdrop-blur"
        >
            <div
                class="mx-auto flex w-full max-w-3xl items-center justify-between gap-3 px-4 py-3"
            >
                <component
                    :is="isInputPage ? 'div' : Link"
                    :href="isInputPage ? undefined : route('rqc.index')"
                    class="flex min-w-0 items-center gap-2.5"
                >
                    <span
                        class="flex h-11 w-11 shrink-0 items-center justify-center rounded-2xl bg-[#16324f] shadow-sm shadow-slate-900/20"
                    >
                        <svg
                            class="h-6 w-6 text-white"
                            fill="none"
                            viewBox="0 0 24 24"
                            stroke-width="1.7"
                            stroke="currentColor"
                        >
                            <path
                                stroke-linecap="round"
                                stroke-linejoin="round"
                                d="M4 7.5A2.5 2.5 0 016.5 5h11A2.5 2.5 0 0120 7.5v9a2.5 2.5 0 01-2.5 2.5h-11A2.5 2.5 0 014 16.5v-9z"
                            />
                            <path
                                stroke-linecap="round"
                                stroke-linejoin="round"
                                d="M8 12.25l2.75 2.75L16 9.5"
                            />
                        </svg>
                    </span>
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
                                    :href="route('profile.edit')"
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
            :class="isInputPage ? 'pb-0' : 'pb-28'"
        >
            <slot />
        </main>

        <nav
            v-if="!isInputPage"
            class="fixed inset-x-0 bottom-0 z-20 border-t border-slate-200 bg-white pb-[env(safe-area-inset-bottom)]"
        >
            <div class="mx-auto grid w-full max-w-3xl grid-cols-2">
                <Link
                    v-for="item in navItems"
                    :key="item.route"
                    :href="route(item.route)"
                    class="relative flex flex-col items-center gap-1 pb-2.5 pt-3 text-xs active:bg-slate-50"
                    :class="
                        route().current(item.pattern)
                            ? 'font-semibold text-[#16324f]'
                            : 'font-medium text-slate-400'
                    "
                >
                    <span
                        v-if="route().current(item.pattern)"
                        class="absolute left-1/2 top-0 h-[3px] w-16 -translate-x-1/2 rounded-full bg-[#16324f]"
                    />
                    <span
                        class="flex h-9 w-9 items-center justify-center rounded-xl transition"
                        :class="
                            route().current(item.pattern)
                                ? 'bg-brand-50 text-[#16324f]'
                                : 'text-slate-400'
                        "
                    >
                        <svg
                            class="h-6 w-6"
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
