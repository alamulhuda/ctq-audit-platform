<script setup>
import { computed, ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { AlertTriangle, ArrowLeft, CheckCircle2, ClipboardCheck, FileText, Layers, Pencil, Trash2 } from 'lucide-vue-next';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import ConfirmDialog from '@/Components/Admin/ConfirmDialog.vue';
import Badge from '@/Components/ui/Badge.vue';
import Button from '@/Components/ui/Button.vue';
import Card from '@/Components/ui/Card.vue';

const props = defineProps({
    inspection: { type: Object, required: true },
});

const groupedItems = computed(() => {
    const map = new Map();
    for (const item of props.inspection.items) {
        if (!map.has(item.area_name)) map.set(item.area_name, []);
        map.get(item.area_name).push(item);
    }
    return Array.from(map.entries());
});

const deleteOpen = ref(false);
const deleting = ref(false);

function confirmDelete() {
    deleting.value = true;
    router.delete(`/admin-v2/rqc-inspections/${props.inspection.id}`, {
        onFinish: () => {
            deleting.value = false;
        },
    });
}

function ctqTypeVariant(name) {
    const val = (name || '').toLowerCase();
    if (val.includes('appearance')) return 'success';
    if (val.includes('function')) return 'warning';
    return 'destructive';
}
</script>

<template>
    <Head :title="`Detail RQC #${inspection.id} — Admin Panel`" />

    <AdminLayout :title="`Detail RQC #${inspection.id}`">
        <div class="mb-5 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div class="flex items-center gap-3">
                <Link
                    href="/admin-v2/rqc-inspections"
                    class="inline-flex size-9 items-center justify-center rounded-md border border-border bg-card text-muted-foreground hover:bg-accent hover:text-foreground"
                >
                    <ArrowLeft class="size-4" />
                </Link>
                <div>
                    <div class="flex flex-wrap items-center gap-2">
                        <ClipboardCheck class="size-5 shrink-0 text-primary" />
                        <h1 class="text-2xl font-semibold tracking-tight text-foreground">
                            {{ inspection.model_name }}
                        </h1>
                        <Badge :variant="inspection.checking_time === 'MORNING' ? 'info' : 'warning'">
                            {{ inspection.checking_time_label }}
                        </Badge>
                    </div>
                    <p class="mt-0.5 text-sm text-muted-foreground">
                        {{ inspection.inspected_date }} &middot; Cell {{ inspection.cell_name }} &middot; Roving {{ inspection.roving_name }}
                    </p>
                </div>
            </div>

            <div class="flex items-center gap-2">
                <Link
                    :href="`/admin-v2/rqc-inspections/${inspection.id}/edit`"
                    class="inline-flex h-8 items-center gap-1.5 rounded-md bg-primary px-3 text-xs font-medium text-primary-foreground shadow-sm hover:bg-primary/90"
                >
                    <Pencil class="size-3.5" />
                    Koreksi Sesi
                </Link>
                <Button variant="outline" size="sm" class="text-destructive hover:bg-destructive/10" @click="deleteOpen = true">
                    <Trash2 class="size-3.5" />
                    Hapus
                </Button>
            </div>
        </div>

        <!-- Ringkasan Sesi -->
        <div class="mb-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <Card gradient class="p-4">
                <div class="flex items-center justify-between gap-2">
                    <span class="text-xs text-muted-foreground">Pass Rate</span>
                    <CheckCircle2 class="size-4 shrink-0 text-emerald-500" />
                </div>
                <div class="mt-1 text-2xl font-bold tabular-nums text-foreground">{{ inspection.pass_rate }}%</div>
                <div class="mt-1 text-xs text-muted-foreground">Defect rate {{ inspection.defect_rate }}%</div>
            </Card>
            <Card gradient class="p-4">
                <div class="flex items-center justify-between gap-2">
                    <span class="text-xs text-muted-foreground">Total Defect / Sampel</span>
                    <AlertTriangle
                        class="size-4 shrink-0"
                        :class="inspection.total_defect > 0 ? 'text-amber-500' : 'text-emerald-500'"
                    />
                </div>
                <div class="mt-1 text-2xl font-bold tabular-nums text-foreground">
                    {{ inspection.total_defect }} <span class="text-base font-normal text-muted-foreground">/ {{ inspection.sample_size }} pcs</span>
                </div>
                <div class="mt-1 text-xs text-muted-foreground">{{ inspection.items.length }} proses diperiksa</div>
            </Card>
            <Card gradient class="p-4">
                <div class="flex items-center justify-between gap-2">
                    <span class="text-xs text-muted-foreground">PO &amp; Artikel</span>
                    <FileText class="size-4 shrink-0 text-primary" />
                </div>
                <div class="mt-1 font-mono text-base font-semibold text-foreground">{{ inspection.po_number }}</div>
                <div class="mt-1 text-xs text-muted-foreground">
                    {{ inspection.article || 'Tanpa artikel' }}
                    <span v-if="inspection.qty_order"> &middot; Qty {{ inspection.qty_order }}</span>
                </div>
            </Card>
            <Card gradient class="p-4">
                <div class="flex items-center justify-between gap-2">
                    <span class="text-xs text-muted-foreground">Area &amp; Input</span>
                    <Layers class="size-4 shrink-0 text-emerald-500" />
                </div>
                <div class="mt-1 flex flex-wrap gap-1">
                    <Badge v-for="a in inspection.areas" :key="a" variant="info">{{ a }}</Badge>
                </div>
                <div class="mt-1.5 text-xs text-muted-foreground">
                    Diinput: {{ inspection.created_by_name || inspection.roving_name }}
                </div>
            </Card>
        </div>

        <Card v-if="inspection.note" class="mb-6 p-4">
            <div class="text-xs font-semibold uppercase tracking-wider text-muted-foreground">Catatan Sesi</div>
            <p class="mt-1 text-sm text-foreground">{{ inspection.note }}</p>
        </Card>

        <!-- Detail Proses per Area -->
        <div class="space-y-5">
            <Card v-for="[areaName, items] in groupedItems" :key="areaName" class="overflow-hidden">
                <div class="border-b border-border bg-muted/30 px-5 py-3">
                    <h2 class="text-base font-semibold text-foreground">{{ areaName }}</h2>
                </div>
                <div class="divide-y divide-border/70">
                    <div v-for="item in items" :key="item.id" class="p-4">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="font-medium text-foreground">{{ item.process_name }}</span>
                                <Badge :variant="ctqTypeVariant(item.ctq_type_name)">{{ item.ctq_type_name }}</Badge>
                                <Badge variant="secondary" class="font-mono">{{ item.qty_check }} pcs</Badge>
                            </div>
                            <Badge :variant="item.qty_defect > 0 ? 'destructive' : 'success'">
                                {{ item.qty_defect > 0 ? `${item.qty_defect} defect` : 'Pass (0 defect)' }}
                            </Badge>
                        </div>

                        <div v-if="item.defects.length" class="mt-3 space-y-2.5">
                            <div
                                v-for="d in item.defects"
                                :key="d.id"
                                class="rounded-lg border border-border bg-muted/20 p-3.5 text-sm"
                            >
                                <div class="flex items-center justify-between gap-2">
                                    <span class="font-semibold text-foreground">{{ d.name }}</span>
                                    <Badge variant="destructive">{{ d.qty }} pcs</Badge>
                                </div>
                                <div class="mt-2 grid gap-2 text-xs sm:grid-cols-2">
                                    <div>
                                        <span class="font-medium text-muted-foreground">Root Cause:</span>
                                        <p class="mt-0.5 text-foreground">{{ d.root_cause || '—' }}</p>
                                    </div>
                                    <div>
                                        <span class="font-medium text-muted-foreground">Action Plan:</span>
                                        <p class="mt-0.5 text-foreground">{{ d.action_plan || '—' }}</p>
                                    </div>
                                    <div v-if="d.stop_line_duration">
                                        <span class="font-medium text-muted-foreground">Stop Line:</span>
                                        <p class="mt-0.5 text-foreground">{{ d.stop_line_duration }}</p>
                                    </div>
                                    <div v-if="d.corrective">
                                        <span class="font-medium text-muted-foreground">Corrective:</span>
                                        <p class="mt-0.5 text-foreground">{{ d.corrective }}</p>
                                    </div>
                                </div>
                                <div v-if="d.photo_url || d.photo_action_plan_url" class="mt-3 flex flex-wrap gap-3">
                                    <a v-if="d.photo_url" :href="d.photo_url" target="_blank" class="block overflow-hidden rounded-md border border-border">
                                        <img :src="d.photo_url" alt="Foto defect" class="h-20 w-20 object-cover" />
                                    </a>
                                    <a v-if="d.photo_action_plan_url" :href="d.photo_action_plan_url" target="_blank" class="block overflow-hidden rounded-md border border-border">
                                        <img :src="d.photo_action_plan_url" alt="Foto action plan" class="h-20 w-20 object-cover" />
                                    </a>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </Card>
        </div>

        <ConfirmDialog
            v-model:open="deleteOpen"
            title="Hapus sesi RQC?"
            description="Item proses, defect, dan area sesi ini akan ikut terhapus permanen."
            confirm-label="Ya, hapus"
            :processing="deleting"
            @confirm="confirmDelete"
        />
    </AdminLayout>
</template>
