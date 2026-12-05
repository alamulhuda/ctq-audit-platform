<script setup>
import { ref } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import { Activity, AlertTriangle, ArrowLeft, CalendarCheck2 } from 'lucide-vue-next';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import Badge from '@/Components/ui/Badge.vue';
import Card from '@/Components/ui/Card.vue';

defineProps({
    check: { type: Object, required: true },
    inspections: { type: Array, required: true },
    defects: { type: Array, required: true },
});

const activeTab = ref('defects');
</script>

<template>
    <Head :title="`Detail Kalender TQC — ${check.check_date_label}`" />

    <AdminLayout :title="`Kalender ${check.check_date_label}`">
        <div class="mb-5 flex items-center gap-3">
            <Link
                href="/admin-v2/tqc-daily-checks"
                class="inline-flex size-9 items-center justify-center rounded-md border border-border bg-card text-muted-foreground hover:bg-accent hover:text-foreground"
            >
                <ArrowLeft class="size-4" />
            </Link>
            <div>
                <div class="flex flex-wrap items-center gap-2">
                    <CalendarCheck2 class="size-5 shrink-0 text-primary" />
                    <h1 class="text-2xl font-semibold tracking-tight text-foreground">
                        {{ check.check_date_label }} &middot; {{ check.cell_name }}
                    </h1>
                    <Badge variant="info">{{ check.model_name }}</Badge>
                    <Badge :variant="check.origin === 'manual' ? 'warning' : 'secondary'">{{ check.origin_label }}</Badge>
                </div>
                <p class="mt-0.5 text-sm text-muted-foreground">
                    Penyebut {{ check.target_per_hour }} × {{ check.hours }} jam = <strong>{{ check.qty_check.toLocaleString('id-ID') }} pcs</strong>.
                </p>
            </div>
        </div>

        <div class="mb-6 grid gap-4 sm:grid-cols-3">
            <Card gradient class="p-4">
                <div class="flex items-center justify-between gap-2">
                    <span class="text-xs text-muted-foreground">Penyebut Kalender</span>
                    <CalendarCheck2 class="size-4 shrink-0 text-emerald-500" />
                </div>
                <div class="mt-1 text-2xl font-bold tabular-nums">{{ check.qty_check.toLocaleString('id-ID') }} pcs</div>
            </Card>
            <Card gradient class="p-4">
                <div class="flex items-center justify-between gap-2">
                    <span class="text-xs text-muted-foreground">Total Defect TQC</span>
                    <AlertTriangle class="size-4 shrink-0 text-destructive" />
                </div>
                <div class="mt-1 text-2xl font-bold tabular-nums text-destructive">{{ check.total_defect.toLocaleString('id-ID') }} pcs</div>
            </Card>
            <Card gradient class="p-4">
                <div class="flex items-center justify-between gap-2">
                    <span class="text-xs text-muted-foreground">Defect Rate Harian</span>
                    <Activity class="size-4 shrink-0 text-primary" />
                </div>
                <div class="mt-1 text-2xl font-bold tabular-nums">{{ check.defect_rate }}%</div>
            </Card>
        </div>

        <div class="mb-4 inline-flex rounded-lg border border-border bg-card p-1 shadow-sm">
            <button
                type="button"
                class="rounded-md px-3.5 py-1.5 text-xs font-medium transition-colors"
                :class="activeTab === 'defects' ? 'bg-primary text-primary-foreground shadow-sm' : 'text-muted-foreground hover:bg-accent'"
                @click="activeTab = 'defects'"
            >
                Defect TQC ({{ defects.length }})
            </button>
            <button
                type="button"
                class="rounded-md px-3.5 py-1.5 text-xs font-medium transition-colors"
                :class="activeTab === 'inspections' ? 'bg-primary text-primary-foreground shadow-sm' : 'text-muted-foreground hover:bg-accent'"
                @click="activeTab = 'inspections'"
            >
                Pemeriksaan TQC ({{ inspections.length }})
            </button>
        </div>

        <Card v-if="activeTab === 'defects'" class="overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead>
                        <tr class="border-b border-border bg-muted/40 text-xs uppercase text-muted-foreground">
                            <th class="px-4 py-2.5">Jam</th>
                            <th class="px-4 py-2.5">PO</th>
                            <th class="px-4 py-2.5">Kategori</th>
                            <th class="px-4 py-2.5">Defect</th>
                            <th class="px-4 py-2.5">Asal</th>
                            <th class="px-4 py-2.5 text-right">Qty</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border/70">
                        <tr v-for="d in defects" :key="d.id">
                            <td class="px-4 py-2.5 font-mono text-xs">{{ d.hour_label }}</td>
                            <td class="px-4 py-2.5 font-mono text-xs">{{ d.po_number }}</td>
                            <td class="px-4 py-2.5">{{ d.category || '—' }}</td>
                            <td class="px-4 py-2.5 font-medium">
                                {{ d.defect_name }}
                                <span v-if="d.defect_code" class="ml-1 font-mono text-xs text-muted-foreground">({{ d.defect_code }})</span>
                            </td>
                            <td class="px-4 py-2.5">
                                <Badge :variant="d.origin === 'manual' ? 'warning' : 'secondary'">
                                    {{ d.origin === 'manual' ? 'Manual' : 'Impor' }}
                                </Badge>
                            </td>
                            <td class="px-4 py-2.5 text-right font-semibold tabular-nums">{{ d.qty }}</td>
                        </tr>
                        <tr v-if="!defects.length">
                            <td colspan="6" class="px-4 py-8 text-center text-sm text-muted-foreground">Tidak ada defect TQC pada hari ini.</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </Card>

        <Card v-else class="overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead>
                        <tr class="border-b border-border bg-muted/40 text-xs uppercase text-muted-foreground">
                            <th class="px-4 py-2.5">Jam</th>
                            <th class="px-4 py-2.5">PO &amp; Artikel</th>
                            <th class="px-4 py-2.5">Seq</th>
                            <th class="px-4 py-2.5">Kategori</th>
                            <th class="px-4 py-2.5 text-right">Total Defect</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border/70">
                        <tr v-for="i in inspections" :key="i.id">
                            <td class="px-4 py-2.5 font-mono text-xs">{{ i.hour_label }}</td>
                            <td class="px-4 py-2.5 font-mono text-xs">
                                {{ i.po_number }}<span v-if="i.article"> · {{ i.article }}</span>
                            </td>
                            <td class="px-4 py-2.5 font-mono text-xs">{{ i.seq }}</td>
                            <td class="px-4 py-2.5">{{ i.category || '—' }}</td>
                            <td class="px-4 py-2.5 text-right font-semibold tabular-nums">{{ i.defects_qty }}</td>
                        </tr>
                        <tr v-if="!inspections.length">
                            <td colspan="5" class="px-4 py-8 text-center text-sm text-muted-foreground">Tidak ada pemeriksaan TQC pada hari ini.</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </Card>
    </AdminLayout>
</template>
