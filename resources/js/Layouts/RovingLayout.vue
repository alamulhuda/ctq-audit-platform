<script setup>
import UserAvatar from '@/Components/UserAvatar.vue';
import { Link, usePage } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';

const page = usePage();
const user = computed(() => page.props.auth.user);
const menuOpen = ref(false);
const menuRef = ref(null);

const navItems = [
    {
        label: 'Input RQC',
        route: 'rqc.index',
        pattern: 'rqc.index',
        icon: 'M12 4.5v15m7.5-7.5h-15',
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
    <div class="flex min-h-screen flex-col bg-gray-100">
        <header
            class="sticky top-0 z-20 border-b border-gray-200/80 bg-white/90 backdrop-blur"
        >
            <div
                class="mx-auto flex w-full max-w-3xl items-center justify-between gap-3 px-4 py-2.5"
            >
                <component
                    :is="isInputPage ? 'div' : Link"
                    :href="isInputPage ? undefined : route('rqc.index')"
                    class="flex min-w-0 items-center gap-2.5"
                >
                    <span
                        class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-gray-900 shadow-sm"
                    >
                        <span class="text-[10px] font-bold tracking-wide text-white">
                            CTQ
                        </span>
                    </span>
                    <span class="min-w-0">
                        <span class="block truncate text-sm font-semibold text-gray-900">
                            CTQ Audit
                        </span>
                        <span class="block text-[11px] font-medium text-gray-500">
                            Input RQC
                        </span>
                    </span>
                </component>

                <div ref="menuRef" class="relative shrink-0">
                    <button
                        type="button"
                        class="flex items-center gap-2 rounded-full py-1 pl-1 pr-1.5 ring-1 ring-transparent transition hover:bg-gray-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-600"
                        aria-haspopup="menu"
                        :aria-expanded="menuOpen"
                        @click="menuOpen = !menuOpen"
                    >
                        <UserAvatar :name="user?.name" size="sm" />
                        <span class="hidden text-left leading-tight sm:block">
                            <span
                                class="block max-w-32 truncate text-sm font-medium text-gray-800"
                            >
                                {{ user?.name }}
                            </span>
                            <span class="block text-[11px] capitalize text-gray-500">
                                {{ user?.role }}
                            </span>
                        </span>
                        <svg
                            class="h-4 w-4 text-gray-400 transition"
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
                            class="absolute right-0 z-30 mt-2 w-60 origin-top-right overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-lg ring-1 ring-black/5"
                            role="menu"
                        >
                            <div class="flex items-center gap-2.5 border-b border-gray-100 px-3 py-3">
                                <UserAvatar :name="user?.name" size="md" />
                                <div class="min-w-0">
                                    <p class="truncate text-sm font-semibold text-gray-900">
                                        {{ user?.name }}
                                    </p>
                                    <p class="truncate text-xs text-gray-500">
                                        {{ user?.email }}
                                    </p>
                                </div>
                            </div>

                            <div class="p-1.5">
                                <Link
                                    :href="route('profile.edit')"
                                    class="flex items-center gap-2 rounded-xl px-2.5 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50"
                                    role="menuitem"
                                    @click="menuOpen = false"
                                >
                                    <svg
                                        class="h-4 w-4 text-gray-400"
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
                                            d="M15.75 9V5.25A2.25 2.25 0 0013.5 3h-6a2.25 2.25 0 00-2.25 2.25v13.5A2.25 2.25 0 007.5 21h6a2.25 2.25 0 002.25-2.25V15M12 9l-3 3m0 0l3 3m-3-3h12.75"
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
            :class="isInputPage ? 'pb-0' : 'pb-24'"
        >
            <slot />
        </main>

        <nav
            v-if="!isInputPage"
            class="fixed inset-x-0 bottom-0 z-20 border-t border-gray-200 bg-white pb-[env(safe-area-inset-bottom)]"
        >
            <div class="mx-auto grid w-full max-w-3xl grid-cols-2">
                <Link
                    v-for="item in navItems"
                    :key="item.route"
                    :href="route(item.route)"
                    class="relative flex flex-col items-center gap-1 py-2.5 text-xs font-medium active:bg-gray-50"
                    :class="
                        route().current(item.pattern)
                            ? 'text-brand-700'
                            : 'text-gray-500'
                    "
                >
                    <span
                        v-if="route().current(item.pattern)"
                        class="absolute inset-x-6 top-0 h-0.5 rounded-full bg-brand-600"
                    />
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
                    {{ item.label }}
                </Link>
            </div>
        </nav>
    </div>
</template>
