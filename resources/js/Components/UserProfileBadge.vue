<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import { BarChart3, ChevronDown, FileCheck2, LayoutDashboard, LogOut, Settings } from 'lucide-vue-next';

const props = defineProps({
    variant: {
        type: String,
        default: 'light', // 'light' | 'dark'
    },
});

const page = usePage();
const user = computed(() => page.props.auth?.user);
const currentPath = computed(() => (page.url || '/').split('?')[0]);
const isOnDocuments = computed(() => currentPath.value === '/ctq-documents' || currentPath.value.startsWith('/ctq-documents/'));
const isOnDashboard = computed(() => currentPath.value === '/' || currentPath.value.startsWith('/dashboard'));

const showDashboardLink = computed(() => Boolean(user.value?.can_access_dashboard) && !isOnDashboard.value);
const showDocumentsLink = computed(() => Boolean(user.value?.can_access_documents) && !isOnDocuments.value);
const showManageDocumentsLink = computed(() => Boolean(user.value?.can_manage_documents));
const showAdminLink = computed(() => Boolean(user.value?.is_admin));
const hasNavLinks = computed(
    () => showDashboardLink.value || showDocumentsLink.value || showManageDocumentsLink.value || showAdminLink.value,
);

const open = ref(false);
const rootRef = ref(null);

const roleLabel = computed(() => {
    const map = {
        admin: 'Admin',
        document: 'Document',
        auditor: 'Auditor',
        roving: 'Roving',
    };
    return map[user.value?.role] ?? user.value?.role ?? '';
});

const initials = computed(() => {
    const name = user.value?.name || '?';
    return name
        .split(/\s+/)
        .slice(0, 2)
        .map((p) => p[0]?.toUpperCase() ?? '')
        .join('');
});

function handleClickOutside(event) {
    if (rootRef.value && !rootRef.value.contains(event.target)) {
        open.value = false;
    }
}

function logout() {
    open.value = false;
    router.post('/logout');
}

onMounted(() => {
    document.addEventListener('click', handleClickOutside);
});

onBeforeUnmount(() => {
    document.removeEventListener('click', handleClickOutside);
});
</script>

<template>
    <div v-if="user" ref="rootRef" class="relative print:hidden">
        <button
            type="button"
            class="flex items-center gap-2 rounded-xl px-2.5 py-1.5 text-left transition"
            :class="
                variant === 'dark'
                    ? 'border border-white/20 bg-white/10 text-white hover:bg-white/20'
                    : 'border border-slate-200 bg-white text-slate-800 shadow-xs hover:bg-slate-50'
            "
            @click="open = !open"
        >
            <div
                class="flex size-7 shrink-0 items-center justify-center rounded-full text-[11px] font-bold"
                :class="
                    variant === 'dark'
                        ? 'bg-white text-[#2f7ed8]'
                        : 'bg-[#102a43] text-white'
                "
            >
                {{ initials }}
            </div>
            <div class="hidden min-w-0 leading-tight sm:block">
                <div class="max-w-[140px] truncate text-xs font-semibold">
                    {{ user.name }}
                </div>
                <div
                    class="text-[10px] font-medium"
                    :class="variant === 'dark' ? 'text-white/80' : 'text-slate-500'"
                >
                    {{ roleLabel }}
                </div>
            </div>
            <ChevronDown
                class="size-3.5 shrink-0 transition-transform"
                :class="[
                    variant === 'dark' ? 'text-white/80' : 'text-slate-400',
                    open ? 'rotate-180' : '',
                ]"
            />
        </button>

        <transition
            enter-active-class="transition duration-100 ease-out"
            enter-from-class="scale-95 opacity-0"
            enter-to-class="scale-100 opacity-100"
            leave-active-class="transition duration-75 ease-in"
            leave-from-class="scale-100 opacity-100"
            leave-to-class="scale-95 opacity-0"
        >
            <div
                v-if="open"
                class="absolute right-0 z-50 mt-2 w-60 overflow-hidden rounded-xl border border-slate-200 bg-white text-slate-800 shadow-xl"
            >
                <div class="border-b border-slate-100 bg-slate-50/70 px-3.5 py-2.5">
                    <div class="flex items-center justify-between gap-2">
                        <span class="truncate text-xs font-bold text-slate-900">{{ user.name }}</span>
                        <span class="shrink-0 rounded bg-[#102a43]/10 px-1.5 py-0.5 text-[10px] font-semibold text-[#102a43]">
                            {{ roleLabel }}
                        </span>
                    </div>
                    <div class="mt-0.5 truncate text-[11px] text-slate-500">{{ user.email }}</div>
                </div>

                <div class="p-1.5 text-xs">
                    <Link
                        v-if="showDashboardLink"
                        href="/"
                        class="flex items-center gap-2 rounded-lg px-2.5 py-2 font-medium text-slate-700 transition hover:bg-slate-100"
                        @click="open = false"
                    >
                        <BarChart3 class="size-3.5 text-[#2f7ed8]" />
                        <span>CTQ Audit Dashboard</span>
                    </Link>

                    <Link
                        v-if="showDocumentsLink"
                        href="/ctq-documents"
                        class="flex items-center gap-2 rounded-lg px-2.5 py-2 font-medium text-slate-700 transition hover:bg-slate-100"
                        @click="open = false"
                    >
                        <FileCheck2 class="size-3.5 text-[#164b77]" />
                        <span>Portal CTQ Document</span>
                    </Link>

                    <Link
                        v-if="showManageDocumentsLink"
                        href="/admin/ctq-documents"
                        class="flex items-center gap-2 rounded-lg px-2.5 py-2 font-medium text-slate-700 transition hover:bg-slate-100"
                        @click="open = false"
                    >
                        <Settings class="size-3.5 text-slate-600" />
                        <span>Kelola CTQ Document</span>
                    </Link>

                    <Link
                        v-if="showAdminLink"
                        href="/admin"
                        class="flex items-center gap-2 rounded-lg px-2.5 py-2 font-medium text-slate-700 transition hover:bg-slate-100"
                        @click="open = false"
                    >
                        <LayoutDashboard class="size-3.5 text-slate-600" />
                        <span>Admin Panel</span>
                    </Link>

                    <div v-if="hasNavLinks" class="my-1 border-t border-slate-100" />

                    <button
                        type="button"
                        class="flex w-full items-center gap-2 rounded-lg px-2.5 py-2 font-medium text-rose-600 transition hover:bg-rose-50"
                        @click="logout"
                    >
                        <LogOut class="size-3.5" />
                        <span>Keluar</span>
                    </button>
                </div>
            </div>
        </transition>
    </div>
</template>
