<script setup>
import { computed, reactive } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import {
    Activity,
    ArrowUpRight,
    CalendarCheck,
    ClipboardCheck,
    FileSpreadsheet,
    Filter,
    LayoutDashboard,
    RotateCcw,
    ShieldCheck,
    TrendingDown,
    Users,
} from 'lucide-vue-next';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import DefectTrendChart from '@/Components/Admin/Dashboard/DefectTrendChart.vue';
import MiniSparkline from '@/Components/Admin/Dashboard/MiniSparkline.vue';
import Badge from '@/Components/ui/Badge.vue';
import Button from '@/Components/ui/Button.vue';
import Card from '@/Components/ui/Card.vue';
import DateRangePicker from '@/Components/ui/DateRangePicker.vue';
import Select from '@/Components/ui/Select.vue';

const props = defineProps({
    filters: { type: Object, required: true },
    options: { type: Object, required: true },
    threshold: { type: Number, required: true },
    overview: { type: Object, required: true },
    charts: { type: Object, required: true },
    todayRovings: { type: Object, required: true },
    recentImports: { type: Object, required: true },
    access: { type: Object, required: true },
    activities: { type: Object, required: true },
});

const form = reactive({
    from: props.filters.from,
    to: props.filters.to,
    model_id: props.filters.model_id ? String(props.filters.model_id) : '',
    cell_id: props.filters.cell_id ? String(props.filters.cell_id) : '',
});

const modelOptions = computed(() => [
    { value: '', label: 'Semua model' },
    ...props.options.models.map((m) => ({
        value: String(m.id),
        label: m.is_active ? m.name : `${m.name} (Nonaktif)`,
    })),
]);

const cellOptions = computed(() => [
    { value: '', label: 'Semua cell' },
    ...props.options.cells.map((c) => ({
        value: String(c.id),
        label: c.factory ? `${c.name} · ${c.factory}` : c.name,
    })),
]);

function applyFilters() {
    const query = {};
    if (form.from) query.from = form.from;
    if (form.to) query.to = form.to;
    if (form.model_id) query.model_id = form.model_id;
    if (form.cell_id) query.cell_id = form.cell_id;

    router.get('/admin', query, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
}

const activePreset = computed(() => {
    if (!form.from || !form.to) return null;
    const diff = Math.round((new Date(form.to) - new Date(form.from)) / 86400000) + 1;
    return [7, 14, 30].includes(diff) ? diff : null;
});

function applyPreset(days) {
    const end = new Date();
    const start = new Date();
    start.setDate(end.getDate() - (days - 1));

    const fmt = (d) => d.toISOString().slice(0, 10);
    form.from = fmt(start);
    form.to = fmt(end);
    applyFilters();
}

function resetFilters() {
    form.model_id = '';
    form.cell_id = '';
    applyPreset(14);
}

function formatRate(rate) {
    if (rate === null || rate === undefined) return '—';
    return `${Number(rate).toLocaleString('id-ID', { minimumFractionDigits: 1, maximumFractionDigits: 1 })}%`;
}

function initials(name) {
    return (name || '?')
        .split(/\s+/)
        .slice(0, 2)
        .map((p) => p[0]?.toUpperCase() ?? '')
        .join('');
}
</script>

<template>
    <Head title="Dashboard Admin — CTQ Audit" />

    <AdminLayout title="Dashboard">
        <!-- Header & Compact shadcn Filter Toolbar -->
        <div class="mb-6 flex flex-col gap-4">
            <div class="flex flex-col gap-2 sm:flex-row sm:items-end sm:justify-between">
                <div class="flex items-start gap-3">
                    <div
                        class="mt-0.5 flex size-10 shrink-0 items-center justify-center rounded-lg border border-primary/20 bg-primary/10 text-primary"
                    >
                        <LayoutDashboard class="size-5" />
                    </div>
                    <div>
                        <h1 class="text-2xl font-semibold tracking-tight text-foreground">
                            Ringkasan Operasional
                        </h1>
                        <p class="mt-0.5 text-sm text-muted-foreground">
                            Periode <span class="font-medium text-foreground">{{ filters.range_label }}</span>
                            &middot; memantau RQC, TQC, dan aktivitas sistem secara terpusat.
                        </p>
                    </div>
                </div>

                <div class="flex items-center gap-1 rounded-lg border border-border bg-card p-1 shadow-sm">
                    <button
                        v-for="days in [7, 14, 30]"
                        :key="days"
                        type="button"
                        class="rounded-md px-2.5 py-1 text-xs font-medium transition-colors"
                        :class="
                            activePreset === days
                                ? 'bg-primary text-primary-foreground shadow-sm'
                                : 'text-muted-foreground hover:bg-accent hover:text-foreground'
                        "
                        @click="applyPreset(days)"
                    >
                        {{ days }}H
                    </button>
                </div>
            </div>

            <!-- Inline filter bar -->
            <Card class="p-3">
                <div class="grid grid-cols-1 gap-2.5 sm:grid-cols-2 lg:grid-cols-12">
                    <div class="lg:col-span-3">
                        <label class="mb-1 block text-xs font-medium text-muted-foreground">Model</label>
                        <Select
                            v-model="form.model_id"
                            :options="modelOptions"
                            placeholder="Semua model"
                            @change="applyFilters"
                        />
                    </div>

                    <div class="lg:col-span-3">
                        <label class="mb-1 block text-xs font-medium text-muted-foreground">Cell</label>
                        <Select
                            v-model="form.cell_id"
                            :options="cellOptions"
                            placeholder="Semua cell"
                            @change="applyFilters"
                        />
                    </div>

                    <div class="sm:col-span-2 lg:col-span-4">
                        <label class="mb-1 block text-xs font-medium text-muted-foreground">Rentang Tanggal</label>
                        <DateRangePicker
                            v-model:from="form.from"
                            v-model:to="form.to"
                            :clearable="false"
                            @change="applyFilters"
                        />
                    </div>

                    <div class="flex items-end gap-2 lg:col-span-2">
                        <Button variant="outline" size="sm" class="h-9 w-full" @click="resetFilters">
                            <RotateCcw class="size-3.5" />
                            Reset
                        </Button>
                    </div>
                </div>
            </Card>
        </div>

        <!-- Row 1: 4 KPI Metric Cards -->
        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <Card class="p-4">
                <div class="flex items-center justify-between text-xs font-medium text-muted-foreground">
                    <span>Sesi RQC</span>
                    <ClipboardCheck class="size-4 text-muted-foreground/70" />
                </div>
                <div class="mt-2 flex items-end justify-between gap-2">
                    <div>
                        <div class="text-2xl font-bold tracking-tight tabular-nums text-foreground">
                            {{ overview.rqc_sessions.toLocaleString('id-ID') }}
                        </div>
                        <p class="mt-1 text-xs text-muted-foreground">
                            {{ overview.rqc_models }} model aktif pada periode ini
                        </p>
                    </div>
                    <MiniSparkline :data="overview.sparklines.sessions" color="#0057b8" />
                </div>
            </Card>

            <Card class="p-4">
                <div class="flex items-center justify-between text-xs font-medium text-muted-foreground">
                    <span>Defect Rate RQC</span>
                    <TrendingDown class="size-4 text-muted-foreground/70" />
                </div>
                <div class="mt-2 flex items-end justify-between gap-2">
                    <div>
                        <div class="flex items-center gap-2">
                            <span
                                class="text-2xl font-bold tracking-tight tabular-nums"
                                :class="overview.rqc_over_threshold ? 'text-rose-600 dark:text-rose-400' : 'text-foreground'"
                            >
                                {{ formatRate(overview.rqc_rate) }}
                            </span>
                            <span
                                v-if="overview.rqc_rate !== null"
                                class="size-2 rounded-full"
                                :class="overview.rqc_over_threshold ? 'bg-rose-500' : 'bg-emerald-500'"
                            />
                        </div>
                        <p class="mt-1 text-xs text-muted-foreground tabular-nums">
                            {{ overview.rqc_defect.toLocaleString('id-ID') }} defect / {{ overview.rqc_sample.toLocaleString('id-ID') }} sampel
                        </p>
                    </div>
                    <MiniSparkline
                        :data="overview.sparklines.rqc_rate"
                        :color="overview.rqc_over_threshold ? '#e11d48' : '#10b981'"
                    />
                </div>
            </Card>

            <Card class="p-4">
                <div class="flex items-center justify-between text-xs font-medium text-muted-foreground">
                    <span>Defect Rate TQC</span>
                    <FileSpreadsheet class="size-4 text-muted-foreground/70" />
                </div>
                <div class="mt-2 flex items-end justify-between gap-2">
                    <div>
                        <div class="flex items-center gap-2">
                            <span
                                class="text-2xl font-bold tracking-tight tabular-nums"
                                :class="overview.tqc_over_threshold ? 'text-rose-600 dark:text-rose-400' : 'text-foreground'"
                            >
                                {{ formatRate(overview.tqc_rate) }}
                            </span>
                            <span
                                v-if="overview.tqc_rate !== null"
                                class="size-2 rounded-full"
                                :class="overview.tqc_over_threshold ? 'bg-rose-500' : 'bg-emerald-500'"
                            />
                        </div>
                        <p class="mt-1 text-xs text-muted-foreground tabular-nums">
                            {{
                                overview.tqc_sample > 0
                                    ? `${overview.tqc_defect.toLocaleString('id-ID')} defect / ${overview.tqc_sample.toLocaleString('id-ID')} cek`
                                    : 'Belum ada kalender'
                            }}
                        </p>
                    </div>
                    <MiniSparkline
                        :data="overview.sparklines.tqc_rate"
                        :color="overview.tqc_over_threshold ? '#e11d48' : '#0284c7'"
                    />
                </div>
            </Card>

            <Card class="p-4">
                <div class="flex items-center justify-between text-xs font-medium text-muted-foreground">
                    <span>Cakupan Kalender TQC</span>
                    <CalendarCheck class="size-4 text-muted-foreground/70" />
                </div>
                <div class="mt-2">
                    <div class="text-2xl font-bold tracking-tight tabular-nums text-foreground">
                        {{ formatRate(overview.calendar_coverage) }}
                    </div>
                    <div class="mt-2 h-1.5 w-full overflow-hidden rounded-full bg-muted">
                        <div
                            class="h-full rounded-full transition-all"
                            :class="
                                (overview.calendar_coverage ?? 0) >= 90
                                    ? 'bg-emerald-500'
                                    : (overview.calendar_coverage ?? 0) >= 50
                                        ? 'bg-amber-500'
                                        : 'bg-rose-500'
                            "
                            :style="{ width: `${Math.min(100, overview.calendar_coverage ?? 0)}%` }"
                        />
                    </div>
                    <p class="mt-1.5 text-xs text-muted-foreground tabular-nums">
                        {{ overview.calendar_recorded }} / {{ overview.calendar_workdays }} hari kerja bulan ini
                    </p>
                </div>
            </Card>
        </div>

        <!-- Row 2: Side-by-side Trend Charts (shadcn-vue Unovis) -->
        <div class="mt-6 grid gap-4 lg:grid-cols-2">
            <DefectTrendChart
                title="Tren Defect Rate Harian — RQC"
                subtitle="Total defect dibagi total qty check proses per hari."
                :labels="charts.rqc.labels"
                :values="charts.rqc.values"
                :threshold="threshold"
                accent-color="#3b82f6"
            />
            <DefectTrendChart
                title="Tren Defect Rate Harian — TQC"
                subtitle="Total defect dibagi penyebut kalender produksi per hari."
                :labels="charts.tqc.labels"
                :values="charts.tqc.values"
                :threshold="threshold"
                accent-color="#60a5fa"
            />
        </div>

        <!-- Row 3: Today Roving Status + Recent TQC Imports -->
        <div class="mt-6 grid gap-4 lg:grid-cols-12">
            <Card class="overflow-hidden lg:col-span-7">
                <div class="flex items-center justify-between gap-2 border-b border-border px-5 py-3.5">
                    <div>
                        <h3 class="text-base font-semibold tracking-tight text-foreground">Status Input Hari Ini</h3>
                        <p class="text-sm text-muted-foreground">Target 2 sesi per roving (Morning &amp; Afternoon). Roving belum input tampil teratas.</p>
                    </div>
                    <Badge :variant="todayRovings.without_input > 0 ? 'destructive' : 'success'">
                        {{ todayRovings.without_input > 0 ? `${todayRovings.without_input} belum input` : 'Semua terisi' }}
                    </Badge>
                </div>

                <div class="max-h-[380px] overflow-x-auto overflow-y-auto">
                    <table class="w-full text-left text-sm">
                        <thead>
                            <tr class="border-b border-border bg-muted/30 text-[11px] font-medium uppercase tracking-wider text-muted-foreground">
                                <th class="px-5 py-2">Roving</th>
                                <th class="px-4 py-2 text-center">Sesi</th>
                                <th class="px-4 py-2 text-right">Defect Rate</th>
                                <th class="px-5 py-2 text-right">Status</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-border/70">
                            <tr v-for="roving in todayRovings.rows" :key="roving.id" class="hover:bg-muted/30">
                                <td class="px-5 py-2.5">
                                    <div class="font-medium text-foreground">{{ roving.name }}</div>
                                    <div v-if="roving.nik" class="text-[11px] text-muted-foreground">{{ roving.nik }}</div>
                                </td>
                                <td class="px-4 py-2.5 text-center font-mono text-xs tabular-nums">
                                    {{ roving.sessions }} / 2
                                </td>
                                <td class="px-4 py-2.5 text-right text-xs font-medium tabular-nums">
                                    <span :class="roving.over_threshold ? 'text-rose-600 dark:text-rose-400' : 'text-foreground'">
                                        {{ formatRate(roving.defect_rate) }}
                                    </span>
                                </td>
                                <td class="px-5 py-2.5 text-right">
                                    <Badge
                                        :variant="
                                            roving.status === 'Lengkap'
                                                ? 'success'
                                                : roving.status === 'Sebagian'
                                                    ? 'warning'
                                                    : 'destructive'
                                        "
                                    >
                                        {{ roving.status }}
                                    </Badge>
                                </td>
                            </tr>
                            <tr v-if="!todayRovings.rows.length">
                                <td colspan="4" class="px-5 py-8 text-center text-xs text-muted-foreground">
                                    Belum ada akun roving aktif.
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </Card>

            <Card class="overflow-hidden lg:col-span-5">
                <div class="flex items-center justify-between gap-2 border-b border-border px-5 py-3.5">
                    <div>
                        <h3 class="text-base font-semibold tracking-tight text-foreground">Unggahan TQC Terbaru</h3>
                        <p class="text-sm text-muted-foreground">6 impor terakhir dari ERP / template XLSX.</p>
                    </div>
                    <Badge :variant="recentImports.failed_7d > 0 ? 'warning' : 'outline'">
                        {{ recentImports.failed_7d > 0 ? `${recentImports.failed_7d} ada gagal (7H)` : 'Stabil' }}
                    </Badge>
                </div>

                <div class="divide-y divide-border/70">
                    <div
                        v-for="imp in recentImports.rows"
                        :key="imp.id"
                        class="flex items-center justify-between gap-3 px-5 py-3 text-sm hover:bg-muted/30"
                    >
                        <div class="min-w-0">
                            <div class="truncate font-medium text-foreground">{{ imp.file_name }}</div>
                            <div class="mt-0.5 text-[11px] text-muted-foreground">
                                {{ imp.uploader }} &middot; {{ imp.created_at }}
                            </div>
                        </div>
                        <div class="shrink-0 text-right">
                            <Badge :variant="imp.rows_failed > 0 ? 'warning' : 'success'">
                                {{ imp.rows_imported }} baris
                            </Badge>
                            <div v-if="imp.rows_failed > 0" class="mt-0.5 text-[11px] text-rose-600 dark:text-rose-400">
                                {{ imp.rows_failed }} gagal
                            </div>
                        </div>
                    </div>
                    <div v-if="!recentImports.rows.length" class="px-5 py-10 text-center text-xs text-muted-foreground">
                        Belum ada unggahan TQC.
                    </div>
                </div>
            </Card>
        </div>

        <!-- Row 4: Access & Users + Activity Log -->
        <div class="mt-6 grid gap-4 lg:grid-cols-12">
            <Card class="overflow-hidden lg:col-span-5">
                <div class="flex items-center justify-between gap-2 border-b border-border px-5 py-3.5">
                    <div class="flex items-center gap-2">
                        <Users class="size-4 text-muted-foreground" />
                        <h3 class="text-sm font-semibold tracking-tight text-foreground">Akses &amp; Pengguna</h3>
                    </div>
                    <Link
                        href="/admin/users"
                        class="inline-flex items-center gap-1 text-xs font-medium text-primary hover:underline"
                    >
                        Kelola
                        <ArrowUpRight class="size-3.5" />
                    </Link>
                </div>

                <div class="grid grid-cols-4 divide-x divide-border border-b border-border py-3 text-center">
                    <div class="px-2">
                        <div class="text-base font-bold tabular-nums text-foreground">{{ access.summary.admin }}</div>
                        <div class="text-[11px] text-muted-foreground">Admin</div>
                    </div>
                    <div class="px-2">
                        <div class="text-base font-bold tabular-nums text-foreground">{{ access.summary.roving }}</div>
                        <div class="text-[11px] text-muted-foreground">Roving</div>
                    </div>
                    <div class="px-2">
                        <div class="text-base font-bold tabular-nums text-foreground">{{ access.summary.auditor }}</div>
                        <div class="text-[11px] text-muted-foreground">Auditor</div>
                    </div>
                    <div class="px-2">
                        <div class="text-base font-bold tabular-nums text-muted-foreground">{{ access.summary.inactive }}</div>
                        <div class="text-[11px] text-muted-foreground">Nonaktif</div>
                    </div>
                </div>

                <div class="divide-y divide-border/70">
                    <div v-for="u in access.users" :key="u.id" class="flex items-center justify-between gap-3 px-5 py-2.5">
                        <div class="flex min-w-0 items-center gap-2.5">
                            <div class="flex size-7 shrink-0 items-center justify-center rounded-full bg-muted text-[11px] font-semibold text-foreground">
                                {{ initials(u.name) }}
                            </div>
                            <div class="min-w-0">
                                <div class="truncate text-sm font-medium text-foreground">{{ u.name }}</div>
                                <div class="truncate text-[11px] text-muted-foreground">{{ u.nik || u.email }}</div>
                            </div>
                        </div>
                        <div class="flex shrink-0 items-center gap-2">
                            <Badge variant="outline">{{ u.role_label }}</Badge>
                            <span
                                class="size-2 rounded-full"
                                :class="u.is_active ? 'bg-emerald-500' : 'bg-slate-300 dark:bg-slate-600'"
                                :title="u.is_active ? 'Aktif' : 'Nonaktif'"
                            />
                        </div>
                    </div>
                </div>
            </Card>

            <Card class="overflow-hidden lg:col-span-7">
                <div class="flex items-center justify-between gap-2 border-b border-border px-5 py-3.5">
                    <div class="flex items-center gap-2">
                        <Activity class="size-4 text-muted-foreground" />
                        <h3 class="text-sm font-semibold tracking-tight text-foreground">Aktivitas Terakhir</h3>
                    </div>
                    <Badge :variant="activities.today > 0 ? 'default' : 'outline'">
                        {{ activities.today > 0 ? `${activities.today} hari ini` : 'Belum ada hari ini' }}
                    </Badge>
                </div>

                <div class="divide-y divide-border/70">
                    <div
                        v-for="act in activities.rows"
                        :key="act.id"
                        class="flex items-start justify-between gap-3 px-5 py-3 text-sm hover:bg-muted/30"
                    >
                        <div class="min-w-0 space-y-0.5">
                            <div class="flex flex-wrap items-center gap-1.5">
                                <span class="font-medium text-foreground">{{ act.causer }}</span>
                                <Badge :variant="act.tone">{{ act.action }}</Badge>
                                <span class="text-foreground">{{ act.subject }}</span>
                            </div>
                            <p v-if="act.changes" class="text-xs text-muted-foreground">
                                {{ act.changes }}
                            </p>
                        </div>
                        <div class="shrink-0 text-right text-[11px] text-muted-foreground">
                            <div>{{ act.created_at }}</div>
                        </div>
                    </div>
                    <div v-if="!activities.rows.length" class="px-5 py-10 text-center text-xs text-muted-foreground">
                        Belum ada catatan aktivitas.
                    </div>
                </div>
            </Card>
        </div>
    </AdminLayout>
</template>
