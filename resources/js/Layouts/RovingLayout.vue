<script setup>
import ApplicationLogo from '@/Components/ApplicationLogo.vue';
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

const page = usePage();
const user = computed(() => page.props.auth.user);

const navItems = [
    { label: 'Input RQC', route: 'rqc.index', pattern: 'rqc.index' },
    { label: 'Riwayat', route: 'rqc.history', pattern: 'rqc.history' },
];
</script>

<template>
    <div class="flex min-h-screen flex-col bg-gray-100">
        <header class="sticky top-0 z-20 border-b border-gray-200 bg-white">
            <div
                class="mx-auto flex w-full max-w-3xl items-center justify-between gap-3 px-4 py-3"
            >
                <Link :href="route('rqc.index')" class="flex items-center gap-2">
                    <ApplicationLogo class="h-8 w-8 fill-current text-gray-700" />
                    <span class="text-sm font-semibold text-gray-800">
                        CTQ Audit
                    </span>
                </Link>

                <div class="flex items-center gap-3">
                    <span class="hidden text-sm text-gray-500 sm:inline">
                        {{ user.name }}
                    </span>
                    <Link
                        :href="route('logout')"
                        method="post"
                        as="button"
                        class="rounded-lg px-3 py-2 text-sm font-medium text-gray-600 hover:bg-gray-100"
                    >
                        Keluar
                    </Link>
                </div>
            </div>
        </header>

        <main class="mx-auto w-full max-w-3xl flex-1 px-4 py-5">
            <slot />
        </main>

        <nav
            v-if="!route().current('rqc.input.*')"
            class="sticky bottom-0 z-20 border-t border-gray-200 bg-white pb-[env(safe-area-inset-bottom)]"
        >
            <div class="mx-auto flex w-full max-w-3xl">
                <Link
                    v-for="item in navItems"
                    :key="item.route"
                    :href="route(item.route)"
                    class="flex flex-1 flex-col items-center gap-1 py-3 text-xs font-medium"
                    :class="
                        route().current(item.pattern)
                            ? 'text-amber-600'
                            : 'text-gray-500'
                    "
                >
                    <span
                        class="h-1.5 w-1.5 rounded-full"
                        :class="
                            route().current(item.pattern)
                                ? 'bg-amber-500'
                                : 'bg-transparent'
                        "
                    />
                    {{ item.label }}
                </Link>
            </div>
        </nav>
    </div>
</template>
