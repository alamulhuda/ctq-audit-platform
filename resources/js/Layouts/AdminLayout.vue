<script setup>
import { computed, onMounted, ref, watch } from 'vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import {
    AlertTriangle,
    BarChart3,
    Boxes,
    CalendarDays,
    CheckCircle2,
    ChevronLeft,
    ChevronRight,
    ClipboardCheck,
    FileSpreadsheet,
    FileUp,
    FolderTree,
    History,
    LayoutDashboard,
    Layers,
    LogOut,
    Menu,
    Moon,
    Settings,
    Shield,
    SlidersHorizontal,
    Sun,
    Tag,
    Upload,
    Users,
    X,
    XCircle,
} from 'lucide-vue-next';
import Badge from '@/Components/ui/Badge.vue';
import Button from '@/Components/ui/Button.vue';
import DropdownMenu from '@/Components/ui/DropdownMenu.vue';
import { cn } from '@/lib/utils';

const props = defineProps({
    title: { type: String, default: 'Admin Panel' },
});

const page = usePage();
const user = computed(() => page.props.auth?.user);
const currentUrl = computed(() => page.url);

const sidebarCollapsed = ref(false);
const mobileOpen = ref(false);
const isDark = ref(false);
const toast = ref(null);
let toastTimer = null;

onMounted(() => {
    sidebarCollapsed.value = localStorage.getItem('admin_sidebar_collapsed') === '1';
    isDark.value = localStorage.getItem('admin_theme') === 'dark';
    document.documentElement.classList.toggle('dark', isDark.value);
});

function toggleSidebar() {
    sidebarCollapsed.value = !sidebarCollapsed.value;
    localStorage.setItem('admin_sidebar_collapsed', sidebarCollapsed.value ? '1' : '0');
}

function toggleTheme() {
    isDark.value = !isDark.value;
    localStorage.setItem('admin_theme', isDark.value ? 'dark' : 'light');
    document.documentElement.classList.toggle('dark', isDark.value);
}

watch(
    () => page.props.flash,
    (flash) => {
        if (!flash) return;
        const entry = flash.error
            ? { type: 'error', message: flash.error }
            : flash.warning
                ? { type: 'warning', message: flash.warning }
                : flash.success
                    ? { type: 'success', message: flash.success }
                    : null;

        if (!entry) return;
        toast.value = entry;
        clearTimeout(toastTimer);
        toastTimer = setTimeout(() => {
            toast.value = null;
        }, 5000);
    },
    { immediate: true, deep: true },
);

const navGroups = [
    {
        label: 'Utama',
        items: [
            { label: 'Dashboard', href: '/admin-v2', icon: LayoutDashboard, exact: true },
        ],
    },
    {
        label: 'RQC',
        items: [
            { label: 'Input Data RQC', href: '/admin-v2/rqc-inspections', icon: ClipboardCheck, soon: true },
            { label: 'Unggah RQC', href: '/admin-v2/rqc-import', icon: Upload, soon: true },
        ],
    },
    {
        label: 'TQC',
        items: [
            { label: 'Unggah TQC', href: '/admin-v2/tqc-import', icon: FileUp, soon: true },
            { label: 'Riwayat Unggah', href: '/admin-v2/tqc-imports', icon: History, soon: true },
            { label: 'Data TQC', href: '/admin-v2/tqc-inspections', icon: FileSpreadsheet, soon: true },
            { label: 'Kalender Produksi', href: '/admin-v2/tqc-daily-checks', icon: CalendarDays, soon: true },
        ],
    },
    {
        label: 'Setup CTQ',
        items: [
            { label: 'Model & Setup', href: '/admin-v2/models', icon: Boxes, soon: true },
            { label: 'Proses CTQ', href: '/admin-v2/model-processes', icon: FolderTree, soon: true },
            { label: 'Grup USP', href: '/admin-v2/usp-groups', icon: Layers, soon: true },
        ],
    },
    {
        label: 'Master',
        items: [
            { label: 'Area', href: '/admin-v2/areas', icon: Layers, soon: true },
            { label: 'Cell', href: '/admin-v2/cells', icon: Boxes, soon: true },
            { label: 'Tipe CTQ', href: '/admin-v2/ctq-types', icon: Tag, soon: true },
            { label: 'Artikel', href: '/admin-v2/articles', icon: Tag, soon: true },
            { label: 'Purchase Order', href: '/admin-v2/purchase-orders', icon: FileSpreadsheet, soon: true },
        ],
    },
    {
        label: 'Akses & Pengaturan',
        items: [
            { label: 'Pengguna', href: '/admin-v2/users', icon: Users },
            { label: 'Peran', href: '/admin-v2/roles', icon: Shield },
            { label: 'Pengaturan Domain', href: '/admin-v2/settings', icon: Settings },
            { label: 'Tampilan Dashboard', href: '/admin-v2/dashboard-settings', icon: SlidersHorizontal },
        ],
    },
];

function isActive(item) {
    const cleanUrl = currentUrl.value.split('?')[0];
    if (item.exact) {
        return cleanUrl === item.href;
    }
    return cleanUrl === item.href || cleanUrl.startsWith(item.href + '/');
}

function logout() {
    router.post('/logout');
}

const userMenuItems = computed(() => [
    { key: 'auditor', label: 'Dashboard Auditor', icon: BarChart3 },
    { key: 'filament', label: 'Panel Filament (Lama)', icon: Layers },
    { separator: true },
    { key: 'theme', label: isDark.value ? 'Mode Terang' : 'Mode Gelap', icon: isDark.value ? Sun : Moon },
    { separator: true },
    { key: 'logout', label: 'Keluar', icon: LogOut, destructive: true },
]);

function handleUserMenu(item) {
    if (item.key === 'auditor') router.visit('/');
    else if (item.key === 'filament') window.location.href = '/admin';
    else if (item.key === 'theme') toggleTheme();
    else if (item.key === 'logout') logout();
}
</script>

<template>
    <div class="flex min-h-screen bg-background text-foreground">
        <!-- Mobile backdrop -->
        <div
            v-if="mobileOpen"
            class="fixed inset-0 z-40 bg-slate-950/50 backdrop-blur-[1px] lg:hidden"
            @click="mobileOpen = false"
        />

        <!-- Sidebar -->
        <aside
            :class="
                cn(
                    'fixed inset-y-0 left-0 z-50 flex flex-col border-r border-border bg-card transition-all duration-200 lg:static lg:translate-x-0',
                    sidebarCollapsed ? 'lg:w-16' : 'lg:w-64',
                    mobileOpen ? 'w-64 translate-x-0' : '-translate-x-full',
                )
            "
        >
            <!-- Brand header -->
            <div class="flex h-14 items-center justify-between border-b border-border px-3.5">
                <Link href="/admin-v2" class="flex min-w-0 items-center gap-2.5">
                    <div class="flex size-8 shrink-0 items-center justify-center rounded-lg bg-primary text-xs font-bold text-primary-foreground shadow-sm">
                        CTQ
                    </div>
                    <div v-if="!sidebarCollapsed || mobileOpen" class="min-w-0">
                        <div class="truncate text-sm font-semibold leading-tight text-foreground">
                            CTQ Audit
                        </div>
                        <div class="truncate text-[11px] text-muted-foreground">
                            Admin Panel v2
                        </div>
                    </div>
                </Link>

                <button
                    type="button"
                    class="hidden rounded-md p-1 text-muted-foreground hover:bg-accent hover:text-foreground lg:inline-flex"
                    :title="sidebarCollapsed ? 'Perluas sidebar' : 'Ciutkan sidebar'"
                    @click="toggleSidebar"
                >
                    <ChevronRight v-if="sidebarCollapsed" class="size-4" />
                    <ChevronLeft v-else class="size-4" />
                </button>

                <button
                    type="button"
                    class="rounded-md p-1 text-muted-foreground hover:bg-accent hover:text-foreground lg:hidden"
                    @click="mobileOpen = false"
                >
                    <X class="size-4" />
                </button>
            </div>

            <!-- Navigation -->
            <nav class="flex-1 space-y-4 overflow-y-auto px-2.5 py-3">
                <div v-for="group in navGroups" :key="group.label">
                    <div
                        v-if="!sidebarCollapsed || mobileOpen"
                        class="mb-1 px-2 text-[11px] font-semibold uppercase tracking-wider text-muted-foreground/80"
                    >
                        {{ group.label }}
                    </div>
                    <div class="space-y-0.5">
                        <template v-for="item in group.items" :key="item.href">
                            <span
                                v-if="item.soon"
                                :title="sidebarCollapsed ? `${item.label} (Segera)` : undefined"
                                class="flex cursor-not-allowed items-center justify-between rounded-md px-2.5 py-1.5 text-sm text-muted-foreground/55"
                            >
                                <span class="flex min-w-0 items-center gap-2.5">
                                    <component :is="item.icon" class="size-4 shrink-0" />
                                    <span v-if="!sidebarCollapsed || mobileOpen" class="truncate">{{ item.label }}</span>
                                </span>
                                <span
                                    v-if="!sidebarCollapsed || mobileOpen"
                                    class="rounded bg-muted px-1.5 py-0.5 text-[10px] font-medium text-muted-foreground"
                                >
                                    Tahap berikutnya
                                </span>
                            </span>

                            <Link
                                v-else
                                :href="item.href"
                                :title="sidebarCollapsed ? item.label : undefined"
                                :class="
                                    cn(
                                        'flex items-center gap-2.5 rounded-md px-2.5 py-1.5 text-sm font-medium transition-colors',
                                        isActive(item)
                                            ? 'bg-primary text-primary-foreground shadow-sm'
                                            : 'text-muted-foreground hover:bg-accent hover:text-foreground',
                                    )
                                "
                                @click="mobileOpen = false"
                            >
                                <component :is="item.icon" class="size-4 shrink-0" />
                                <span v-if="!sidebarCollapsed || mobileOpen" class="truncate">{{ item.label }}</span>
                            </Link>
                        </template>
                    </div>
                </div>
            </nav>

            <!-- Footer links -->
            <div class="space-y-1 border-t border-border p-2.5">
                <Link
                    href="/"
                    :title="sidebarCollapsed ? 'Dashboard Auditor' : undefined"
                    class="flex items-center gap-2.5 rounded-md px-2.5 py-1.5 text-xs font-medium text-muted-foreground transition-colors hover:bg-accent hover:text-foreground"
                >
                    <BarChart3 class="size-4 shrink-0" />
                    <span v-if="!sidebarCollapsed || mobileOpen" class="truncate">Dashboard Auditor</span>
                </Link>
                <a
                    href="/admin"
                    :title="sidebarCollapsed ? 'Panel Filament (Lama)' : undefined"
                    class="flex items-center gap-2.5 rounded-md px-2.5 py-1.5 text-xs font-medium text-muted-foreground transition-colors hover:bg-accent hover:text-foreground"
                >
                    <Layers class="size-4 shrink-0" />
                    <span v-if="!sidebarCollapsed || mobileOpen" class="truncate">Panel Filament (Lama)</span>
                </a>
            </div>
        </aside>

        <!-- Main content -->
        <div class="flex min-w-0 flex-1 flex-col">
            <!-- Topbar -->
            <header class="sticky top-0 z-30 flex h-14 items-center justify-between gap-3 border-b border-border bg-card/85 px-4 backdrop-blur">
                <div class="flex items-center gap-2.5">
                    <Button variant="ghost" size="icon" class="lg:hidden" @click="mobileOpen = true">
                        <Menu class="size-5" />
                    </Button>
                    <span class="text-sm font-medium text-foreground">{{ title }}</span>
                    <Badge variant="outline" class="hidden sm:inline-flex">Vue 3 + shadcn-vue</Badge>
                </div>

                <div class="flex items-center gap-2">
                    <Button variant="ghost" size="icon" :title="isDark ? 'Mode terang' : 'Mode gelap'" @click="toggleTheme">
                        <Sun v-if="isDark" class="size-4" />
                        <Moon v-else class="size-4" />
                    </Button>

                    <DropdownMenu
                        v-if="user"
                        :label="`${user.name} · Admin`"
                        :items="userMenuItems"
                        @select="handleUserMenu"
                    >
                        <template #trigger>
                            <Button variant="outline" size="sm" class="gap-2">
                                <span class="flex size-5 items-center justify-center rounded-full bg-primary text-[10px] font-semibold text-primary-foreground">
                                    {{ user.name?.slice(0, 1)?.toUpperCase() || 'A' }}
                                </span>
                                <span class="hidden max-w-[120px] truncate sm:inline">{{ user.name }}</span>
                            </Button>
                        </template>
                    </DropdownMenu>
                </div>
            </header>

            <!-- Page body -->
            <main class="flex-1 p-4 sm:p-6">
                <div class="mx-auto w-full max-w-7xl">
                    <slot />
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
                    'border-emerald-200 dark:border-emerald-800': toast.type === 'success',
                    'border-amber-200 dark:border-amber-800': toast.type === 'warning',
                    'border-rose-200 dark:border-rose-800': toast.type === 'error',
                }"
            >
                <CheckCircle2 v-if="toast.type === 'success'" class="mt-0.5 size-4 shrink-0 text-emerald-600" />
                <AlertTriangle v-else-if="toast.type === 'warning'" class="mt-0.5 size-4 shrink-0 text-amber-600" />
                <XCircle v-else class="mt-0.5 size-4 shrink-0 text-rose-600" />
                <p class="flex-1 text-foreground">{{ toast.message }}</p>
                <button type="button" class="text-muted-foreground hover:text-foreground" @click="toast = null">
                    <X class="size-3.5" />
                </button>
            </div>
        </transition>
    </div>
</template>
