<script>
import { reactive as moduleReactive } from 'vue';

let persistedSidebarScrollTop = null;
const persistedOpenGroups = moduleReactive({
    documents: true,
    rqc: true,
    tqc: true,
    setup: true,
    master: true,
    settings: true,
});
</script>

<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import { CollapsibleContent, CollapsibleRoot, CollapsibleTrigger } from 'reka-ui';
import {
    AlertTriangle,
    BarChart3,
    Boxes,
    CheckCircle2,
    ChevronRight,
    ChevronsUpDown,
    ClipboardCheck,
    Database,
    FileCheck2,
    FileSpreadsheet,
    LayoutDashboard,
    Layers,
    LogOut,
    Moon,
    PanelLeft,
    Settings,
    Sun,
    X,
    XCircle,
} from 'lucide-vue-next';
import Button from '@/Components/ui/Button.vue';
import DropdownMenu from '@/Components/ui/DropdownMenu.vue';
import NotificationBell from '@/Components/Admin/NotificationBell.vue';
import PageSkeleton from '@/Components/Admin/PageSkeleton.vue';
import { cn } from '@/lib/utils';

const props = defineProps({
    title: { type: String, default: 'Dashboard' },
});

const page = usePage();
const user = computed(() => page.props.auth?.user);
const isAdmin = computed(() => Boolean(user.value?.is_admin));
const currentUrl = computed(() => page.url.split('?')[0]);

const sidebarCollapsed = ref(typeof window !== 'undefined' && localStorage.getItem('admin_sidebar_collapsed') === '1');
const sidebarNavRef = ref(null);
const mobileOpen = ref(false);
const isDark = ref(typeof window !== 'undefined' && localStorage.getItem('admin_theme') === 'dark');
const toast = ref(null);
let toastTimer = null;

const isNavigating = ref(false);
const showPageSkeleton = ref(false);
let skeletonTimer = null;
let removeStartListener = null;
let removeFinishListener = null;

onMounted(() => {
    removeStartListener = router.on('start', (event) => {
        isNavigating.value = true;
        const visit = event.detail?.visit;
        const isGet = (visit?.method ?? 'get').toLowerCase() === 'get';
        const targetPath = visit?.url?.pathname ?? '';
        const samePage = targetPath === window.location.pathname;

        clearTimeout(skeletonTimer);
        if (isGet && !samePage) {
            skeletonTimer = setTimeout(() => {
                showPageSkeleton.value = true;
            }, 60);
        }
    });

    removeFinishListener = router.on('finish', () => {
        clearTimeout(skeletonTimer);
        isNavigating.value = false;
        showPageSkeleton.value = false;
    });
});

onBeforeUnmount(() => {
    if (sidebarNavRef.value) {
        persistedSidebarScrollTop = sidebarNavRef.value.scrollTop;
        try {
            sessionStorage.setItem('admin_sidebar_scroll', String(persistedSidebarScrollTop));
        } catch {
            // abaikan
        }
    }
    clearTimeout(skeletonTimer);
    removeStartListener?.();
    removeFinishListener?.();
});

const allNavTree = [
    {
        key: 'documents',
        label: 'CTQ Document',
        icon: FileCheck2,
        documentManager: true,
        items: [
            { label: 'Kelola Dokumen', href: '/admin/ctq-documents' },
        ],
    },
    {
        key: 'rqc',
        label: 'RQC',
        icon: ClipboardCheck,
        items: [
            { label: 'Input Data RQC', href: '/admin/rqc-inspections' },
            { label: 'Unggah RQC', href: '/admin/rqc-import' },
        ],
    },
    {
        key: 'tqc',
        label: 'TQC',
        icon: FileSpreadsheet,
        items: [
            { label: 'Unggah TQC', href: '/admin/tqc-import' },
            { label: 'Riwayat Unggah', href: '/admin/tqc-imports' },
            { label: 'Data TQC', href: '/admin/tqc-inspections' },
            { label: 'Kalender Produksi', href: '/admin/tqc-daily-checks' },
        ],
    },
    {
        key: 'setup',
        label: 'Setup CTQ',
        icon: Boxes,
        items: [
            { label: 'Model & Setup', href: '/admin/models' },
            { label: 'Proses CTQ', href: '/admin/model-processes' },
            { label: 'Grup USP', href: '/admin/usp-groups' },
        ],
    },
    {
        key: 'master',
        label: 'Master Data',
        icon: Database,
        items: [
            { label: 'Area', href: '/admin/areas' },
            { label: 'Cell', href: '/admin/cells' },
            { label: 'Tipe CTQ', href: '/admin/ctq-types' },
            { label: 'Artikel', href: '/admin/articles' },
            { label: 'Purchase Order', href: '/admin/purchase-orders' },
        ],
    },
    {
        key: 'settings',
        label: 'Akses & Pengaturan',
        icon: Settings,
        items: [
            { label: 'Pengguna', href: '/admin/users' },
            { label: 'Peran', href: '/admin/roles' },
            { label: 'Pengaturan Domain', href: '/admin/settings' },
            { label: 'Tampilan Dashboard', href: '/admin/dashboard-settings' },
        ],
    },
];

const navTree = computed(() =>
    isAdmin.value ? allNavTree : allNavTree.filter((group) => group.documentManager),
);

const openGroups = persistedOpenGroups;

function handleSidebarScroll(event) {
    const top = event.target?.scrollTop ?? 0;
    persistedSidebarScrollTop = top;
    try {
        sessionStorage.setItem('admin_sidebar_scroll', String(top));
    } catch {
        // abaikan bila sessionStorage tidak tersedia
    }
}

function restoreSidebarScroll() {
    const nav = sidebarNavRef.value;
    if (!nav) return;

    if (persistedSidebarScrollTop === null) {
        try {
            const raw = sessionStorage.getItem('admin_sidebar_scroll');
            persistedSidebarScrollTop = raw !== null ? Number(raw) || 0 : 0;
        } catch {
            persistedSidebarScrollTop = 0;
        }
    }

    if (persistedSidebarScrollTop > 0) {
        nav.scrollTop = persistedSidebarScrollTop;
    } else {
        const activeEl = nav.querySelector('[data-sidebar-active="true"]');
        activeEl?.scrollIntoView({ block: 'nearest' });
    }
}

function isItemActive(href) {
    if (href === '/admin') {
        return currentUrl.value === '/admin';
    }
    return currentUrl.value === href || currentUrl.value.startsWith(href + '/');
}

function isGroupActive(group) {
    return group.items.some((item) => !item.soon && isItemActive(item.href));
}

const activeBreadcrumb = computed(() => {
    if (currentUrl.value === '/admin') {
        return { group: 'Platform', page: 'Dashboard' };
    }
    for (const group of navTree.value) {
        const match = group.items.find((item) => !item.soon && isItemActive(item.href));
        if (match) {
            return { group: group.label, page: props.title || match.label };
        }
    }
    return { group: 'Platform', page: props.title };
});

onMounted(() => {
    sidebarCollapsed.value = localStorage.getItem('admin_sidebar_collapsed') === '1';
    isDark.value = localStorage.getItem('admin_theme') === 'dark';
    restoreSidebarScroll();
    document.documentElement.classList.toggle('dark', isDark.value);

    // Pastikan grup yang sedang aktif otomatis terbuka
    for (const group of navTree.value) {
        if (isGroupActive(group)) {
            openGroups[group.key] = true;
        }
    }
});

function toggleSidebar() {
    if (window.innerWidth < 1024) {
        mobileOpen.value = !mobileOpen.value;
        return;
    }
    sidebarCollapsed.value = !sidebarCollapsed.value;
    localStorage.setItem('admin_sidebar_collapsed', sidebarCollapsed.value ? '1' : '0');
}

function toggleTheme() {
    isDark.value = !isDark.value;
    localStorage.setItem('admin_theme', isDark.value ? 'dark' : 'light');
    document.documentElement.classList.toggle('dark', isDark.value);
}

function showToast(type, message) {
    toast.value = { type, message };
    clearTimeout(toastTimer);
    toastTimer = setTimeout(() => {
        toast.value = null;
    }, 5000);
}

function handleLiveNotification(item) {
    const type = item.severity === 'danger' ? 'error' : item.severity === 'warning' ? 'warning' : 'success';
    showToast(type, `${item.title} — ${item.message}`);
}

watch(
    () => page.props.flash,
    (flash) => {
        if (!flash) return;
        if (flash.error) showToast('error', flash.error);
        else if (flash.warning) showToast('warning', flash.warning);
        else if (flash.success) showToast('success', flash.success);
    },
    { immediate: true, deep: true },
);

const workspaceItems = computed(() => {
    if (isAdmin.value) {
        return [
            { key: 'admin', label: 'Admin Panel', icon: LayoutDashboard },
            { key: 'auditor', label: 'Dashboard Auditor', icon: BarChart3 },
            { key: 'documents', label: 'Portal CTQ Document', icon: FileCheck2 },
        ];
    }

    return [
        { key: 'admin-documents', label: 'Kelola CTQ Document', icon: FileCheck2 },
        { key: 'documents', label: 'Portal CTQ Document', icon: Layers },
        { key: 'auditor', label: 'Dashboard Auditor', icon: BarChart3 },
    ];
});

function handleWorkspace(item) {
    if (item.key === 'admin') router.visit('/admin');
    else if (item.key === 'admin-documents') router.visit('/admin/ctq-documents');
    else if (item.key === 'auditor') router.visit('/');
    else if (item.key === 'documents') router.visit('/ctq-documents');
}

const userMenuItems = computed(() => {
    const items = [
        { key: 'theme', label: isDark.value ? 'Mode Terang' : 'Mode Gelap', icon: isDark.value ? Sun : Moon },
        { key: 'auditor', label: 'Dashboard Auditor', icon: BarChart3 },
        { key: 'documents', label: 'Portal CTQ Document', icon: FileCheck2 },
        { separator: true },
        { key: 'logout', label: 'Keluar', icon: LogOut, destructive: true },
    ];
    return items;
});

function handleUserMenu(item) {
    if (item.key === 'auditor') router.visit('/');
    else if (item.key === 'documents') router.visit('/ctq-documents');
    else if (item.key === 'theme') toggleTheme();
    else if (item.key === 'logout') router.post('/logout');
}

function initials(name) {
    return (name || 'A')
        .split(/\s+/)
        .slice(0, 2)
        .map((p) => p[0]?.toUpperCase() ?? '')
        .join('');
}
</script>

<template>
    <div class="admin-content flex min-h-screen bg-background text-foreground">
        <!-- Mobile backdrop -->
        <div
            v-if="mobileOpen"
            class="fixed inset-0 z-40 bg-black/60 backdrop-blur-[1px] lg:hidden"
            @click="mobileOpen = false"
        />

        <!-- shadcn-vue Sidebar -->
        <aside
            :class="
                cn(
                    'fixed inset-y-0 left-0 z-50 flex flex-col border-r border-border bg-card transition-all duration-200 lg:sticky lg:top-0 lg:h-screen lg:translate-x-0',
                    sidebarCollapsed ? 'lg:w-16' : 'lg:w-64',
                    mobileOpen ? 'w-64 translate-x-0' : '-translate-x-full',
                )
            "
        >
            <!-- Sidebar Header: Workspace Switcher (shadcn sidebar-07 style) -->
            <div class="p-2.5">
                <DropdownMenu align="start" label="Pindah Ruang Kerja" :items="workspaceItems" @select="handleWorkspace">
                    <template #trigger>
                        <button
                            type="button"
                            class="flex w-full items-center gap-2.5 rounded-lg p-1.5 text-left transition-colors hover:bg-accent"
                        >
                            <div class="flex size-8 shrink-0 items-center justify-center rounded-lg bg-primary text-xs font-bold text-primary-foreground shadow-sm">
                                CTQ
                            </div>
                            <div v-if="!sidebarCollapsed || mobileOpen" class="grid min-w-0 flex-1 leading-tight">
                                <span class="truncate text-sm font-semibold text-foreground">CTQ Audit</span>
                                <span class="truncate text-xs text-muted-foreground">Admin Panel</span>
                            </div>
                            <ChevronsUpDown v-if="!sidebarCollapsed || mobileOpen" class="size-4 shrink-0 text-muted-foreground" />
                        </button>
                    </template>
                </DropdownMenu>
            </div>

            <!-- Sidebar Content: Platform + Collapsible Tree -->
            <nav
                ref="sidebarNavRef"
                class="flex-1 space-y-1 overflow-y-auto px-2.5 py-2"
                @scroll.passive="handleSidebarScroll"
            >
                <div
                    v-if="!sidebarCollapsed || mobileOpen"
                    class="px-2 pb-1 text-xs font-medium text-muted-foreground"
                >
                    Platform
                </div>

                <!-- Dashboard top-level item -->
                <Link
                    v-if="isAdmin"
                    href="/admin"
                    :data-sidebar-active="isItemActive('/admin') ? 'true' : undefined"
                    :title="sidebarCollapsed ? 'Dashboard' : undefined"
                    :class="
                        cn(
                            'flex items-center gap-2.5 rounded-md px-2 py-1.5 text-sm font-medium transition-colors',
                            isItemActive('/admin')
                                ? 'bg-primary text-primary-foreground shadow-sm'
                                : 'text-muted-foreground hover:bg-accent hover:text-foreground',
                        )
                    "
                    @click="mobileOpen = false"
                >
                    <LayoutDashboard class="size-4 shrink-0" />
                    <span v-if="!sidebarCollapsed || mobileOpen" class="truncate">Dashboard</span>
                </Link>

                <!-- Collapsible Groups (exact shadcn-vue sidebar tree with left guide line) -->
                <div class="space-y-0.5 pt-1">
                    <CollapsibleRoot
                        v-for="group in navTree"
                        :key="group.key"
                        v-model:open="openGroups[group.key]"
                    >
                        <CollapsibleTrigger
                            :title="sidebarCollapsed ? group.label : undefined"
                            :class="
                                cn(
                                    'flex w-full items-center gap-2.5 rounded-md px-2 py-1.5 text-sm font-medium transition-colors',
                                    isGroupActive(group)
                                        ? 'text-foreground'
                                        : 'text-muted-foreground hover:bg-accent hover:text-foreground',
                                )
                            "
                            @click="sidebarCollapsed && (sidebarCollapsed = false)"
                        >
                            <component :is="group.icon" class="size-4 shrink-0" />
                            <span v-if="!sidebarCollapsed || mobileOpen" class="flex-1 truncate text-left">
                                {{ group.label }}
                            </span>
                            <ChevronRight
                                v-if="!sidebarCollapsed || mobileOpen"
                                class="size-4 shrink-0 text-muted-foreground transition-transform duration-200"
                                :class="openGroups[group.key] && 'rotate-90'"
                            />
                        </CollapsibleTrigger>

                        <CollapsibleContent v-if="!sidebarCollapsed || mobileOpen">
                            <ul class="ml-3.5 mt-0.5 space-y-0.5 border-l border-border pl-2.5 py-0.5">
                                <li v-for="item in group.items" :key="item.href">
                                    <span
                                        v-if="item.soon"
                                        class="flex cursor-not-allowed items-center justify-between rounded-md px-2 py-1.5 text-sm text-muted-foreground/50"
                                    >
                                        <span class="truncate">{{ item.label }}</span>
                                        <span class="text-[10px]">Segera</span>
                                    </span>

                                    <Link
                                        v-else
                                        :href="item.href"
                                        :data-sidebar-active="isItemActive(item.href) ? 'true' : undefined"
                                        :class="
                                            cn(
                                                'flex items-center rounded-md px-2 py-1.5 text-sm transition-colors',
                                                isItemActive(item.href)
                                                    ? 'bg-primary font-medium text-primary-foreground shadow-sm'
                                                    : 'text-muted-foreground hover:bg-accent hover:text-foreground',
                                            )
                                        "
                                        @click="mobileOpen = false"
                                    >
                                        <span class="truncate">{{ item.label }}</span>
                                    </Link>
                                </li>
                            </ul>
                        </CollapsibleContent>
                    </CollapsibleRoot>
                </div>
            </nav>

            <!-- Sidebar Footer: User Profile Dropdown (shadcn sidebar-07 style) -->
            <div v-if="user" class="border-t border-border p-2.5">
                <DropdownMenu align="start" :label="user.email" :items="userMenuItems" @select="handleUserMenu">
                    <template #trigger>
                        <button
                            type="button"
                            class="flex w-full items-center gap-2.5 rounded-lg p-1.5 text-left transition-colors hover:bg-accent"
                        >
                            <div class="flex size-8 shrink-0 items-center justify-center rounded-lg bg-primary/15 text-xs font-semibold text-primary">
                                {{ initials(user.name) }}
                            </div>
                            <div v-if="!sidebarCollapsed || mobileOpen" class="grid min-w-0 flex-1 leading-tight">
                                <span class="truncate text-sm font-medium text-foreground">{{ user.name }}</span>
                                <span class="truncate text-xs text-muted-foreground">{{ user.email }}</span>
                            </div>
                            <ChevronsUpDown v-if="!sidebarCollapsed || mobileOpen" class="size-4 shrink-0 text-muted-foreground" />
                        </button>
                    </template>
                </DropdownMenu>
            </div>
        </aside>

        <!-- Inset Main Content -->
        <div class="flex min-w-0 flex-1 flex-col">
            <!-- Topbar with PanelLeft trigger + Vertical Separator + Breadcrumb -->
            <header class="sticky top-0 z-30 flex h-14 items-center justify-between gap-3 border-b border-border bg-background/85 px-4 backdrop-blur">
                <div class="flex min-w-0 items-center gap-2">
                    <Button variant="ghost" size="icon" class="size-8" title="Toggle sidebar" @click="toggleSidebar">
                        <PanelLeft class="size-4" />
                    </Button>
                    <div class="mx-1 h-4 w-px bg-border" />
                    <nav class="flex min-w-0 items-center gap-1.5 text-sm">
                        <span class="hidden truncate text-muted-foreground sm:inline">
                            {{ activeBreadcrumb.group }}
                        </span>
                        <ChevronRight class="hidden size-3.5 shrink-0 text-muted-foreground sm:inline" />
                        <span class="truncate font-medium text-foreground">
                            {{ activeBreadcrumb.page }}
                        </span>
                    </nav>
                </div>

                <div class="flex items-center gap-1.5">
                    <NotificationBell v-if="isAdmin" @new-notification="handleLiveNotification" />
                    <Button variant="ghost" size="icon" class="size-8" :title="isDark ? 'Mode terang' : 'Mode gelap'" @click="toggleTheme">
                        <Sun v-if="isDark" class="size-4" />
                        <Moon v-else class="size-4" />
                    </Button>
                </div>
            </header>

            <!-- Topbar with slim loading progress bar -->
            <div v-if="isNavigating" class="fixed inset-x-0 top-0 z-50 h-0.5 overflow-hidden bg-primary/15">
                <div class="h-full w-1/3 animate-pulse bg-primary" style="animation-duration: 0.9s;" />
            </div>

            <!-- Page body -->
            <main class="flex-1 p-4 sm:p-6">
                <div class="mx-auto w-full max-w-7xl">
                    <PageSkeleton v-if="showPageSkeleton" />
                    <slot v-else />
                </div>
            </main>
        </div>

        <!-- Flash toast -->
        <transition
            enter-active-class="transition duration-200 ease-out"
            enter-from-class="translate-y-2 opacity-0"
            enter-to-class="translate-y-0 opacity-100"
            leave-active-class="transition duration-150 ease-in"
            leave-from-class="translate-y-0 opacity-100"
            leave-to-class="translate-y-2 opacity-0"
        >
            <div
                v-if="toast"
                class="fixed bottom-4 right-4 z-50 flex max-w-sm items-start gap-2.5 rounded-lg border bg-card p-3.5 text-sm shadow-lg"
                :class="{
                    'border-emerald-500/40': toast.type === 'success',
                    'border-amber-500/40': toast.type === 'warning',
                    'border-rose-500/40': toast.type === 'error',
                }"
            >
                <CheckCircle2 v-if="toast.type === 'success'" class="mt-0.5 size-4 shrink-0 text-emerald-500" />
                <AlertTriangle v-else-if="toast.type === 'warning'" class="mt-0.5 size-4 shrink-0 text-amber-500" />
                <XCircle v-else class="mt-0.5 size-4 shrink-0 text-rose-500" />
                <p class="flex-1 text-foreground">{{ toast.message }}</p>
                <button type="button" class="text-muted-foreground hover:text-foreground" @click="toast = null">
                    <X class="size-3.5" />
                </button>
            </div>
        </transition>
    </div>
</template>
