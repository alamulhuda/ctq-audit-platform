<script setup>
import { computed, reactive } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { ArrowLeft, ClipboardEdit, Lock, Save } from 'lucide-vue-next';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import Badge from '@/Components/ui/Badge.vue';
import Button from '@/Components/ui/Button.vue';
import Card from '@/Components/ui/Card.vue';
import Input from '@/Components/ui/Input.vue';
import Label from '@/Components/ui/Label.vue';
import Select from '@/Components/ui/Select.vue';
import Textarea from '@/Components/ui/Textarea.vue';

const props = defineProps({
    inspection: { type: Object, required: true },
    options: { type: Object, required: true },
});

const form = useForm({
    user_id: String(props.inspection.user_id),
    inspected_date: props.inspection.inspected_date,
    checking_time: props.inspection.checking_time,
    cell_id: String(props.inspection.cell_id),
    model_id: props.inspection.model_id,
    purchase_order_id: String(props.inspection.purchase_order_id),
    area_ids: [...(props.inspection.area_ids ?? [])],
    note: props.inspection.note ?? '',
    items: [],
});

const defectInputs = reactive({});
for (const p of props.options.processes) {
    defectInputs[p.id] = {};
    for (const d of p.defects) {
        const existing = props.inspection.defects?.[p.id]?.[d.id];
        defectInputs[p.id][d.id] = {
            qty: existing?.qty ?? 0,
            root_cause: existing?.root_cause ?? '',
            action_plan: existing?.action_plan ?? '',
            stop_line_duration: existing?.stop_line_duration ?? '',
            corrective: existing?.corrective ?? '',
        };
    }
}

const rovingOptions = computed(() =>
    props.options.rovings.map((r) => ({ value: String(r.id), label: r.nik ? `${r.name} (${r.nik})` : r.name })),
);

const cellOptions = computed(() =>
    props.options.cells.map((c) => ({ value: String(c.id), label: c.factory ? `${c.name} · ${c.factory}` : c.name })),
);

const orderOptions = computed(() =>
    props.options.orders.map((o) => ({ value: String(o.id), label: o.article ? `${o.po_number} · ${o.article}` : o.po_number })),
);

function toggleArea(areaId) {
    if (form.area_ids.includes(areaId)) {
        if (form.area_ids.length <= 1) return;
        form.area_ids = form.area_ids.filter((id) => id !== areaId);
    } else {
        form.area_ids = [...form.area_ids, areaId];
    }
}

const activeProcesses = computed(() =>
    props.options.processes.filter((p) => form.area_ids.includes(p.area_id)),
);

function submit() {
    form.items = activeProcesses.value.map((p) => ({
        model_process_id: p.id,
        defects: p.defects
            .filter((d) => Number(defectInputs[p.id]?.[d.id]?.qty || 0) > 0)
            .map((d) => ({
                process_defect_id: d.id,
                qty: Number(defectInputs[p.id][d.id].qty),
                root_cause: defectInputs[p.id][d.id].root_cause,
                action_plan: defectInputs[p.id][d.id].action_plan,
                stop_line_duration: defectInputs[p.id][d.id].stop_line_duration || null,
                corrective: defectInputs[p.id][d.id].corrective || null,
            })),
    }));

    form.put(`/admin-v2/rqc-inspections/${props.inspection.id}`, { preserveScroll: true });
}
</script>

<template>
    <Head :title="`Koreksi RQC #${inspection.id} — Admin Panel`" />

    <AdminLayout :title="`Koreksi RQC #${inspection.id}`">
        <div class="mb-5 flex items-center gap-3">
            <Link
                :href="`/admin-v2/rqc-inspections/${inspection.id}`"
                class="inline-flex size-9 items-center justify-center rounded-md border border-border bg-card text-muted-foreground hover:bg-accent hover:text-foreground"
            >
                <ArrowLeft class="size-4" />
            </Link>
            <div>
                <h1 class="flex items-center gap-2 text-2xl font-semibold tracking-tight text-foreground">
                    <ClipboardEdit class="size-5 shrink-0 text-primary" />
                    Koreksi Sesi RQC #{{ inspection.id }}
                </h1>
                <p class="mt-0.5 text-sm text-muted-foreground">
                    Model &amp; snapshot qty check dikunci. Perubahan area/item dicatat otomatis di activity log.
                </p>
            </div>
        </div>

        <form class="space-y-6" @submit.prevent="submit">
            <Card class="p-5">
                <div class="mb-4 flex items-center justify-between gap-2">
                    <h2 class="text-base font-semibold text-foreground">Header Sesi</h2>
                    <Badge variant="outline">
                        <Lock class="size-3" />
                        Model: {{ inspection.model_name }}
                    </Badge>
                </div>

                <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    <div class="space-y-1.5">
                        <Label required>Roving</Label>
                        <Select v-model="form.user_id" :options="rovingOptions" />
                        <p v-if="form.errors.user_id" class="text-xs text-destructive">{{ form.errors.user_id }}</p>
                    </div>

                    <div class="space-y-1.5">
                        <Label for-id="edit-date" required>Tanggal</Label>
                        <Input id="edit-date" v-model="form.inspected_date" type="date" />
                        <p v-if="form.errors.inspected_date" class="text-xs text-destructive">{{ form.errors.inspected_date }}</p>
                    </div>

                    <div class="space-y-1.5">
                        <Label required>Checking Time</Label>
                        <div class="grid grid-cols-2 gap-2">
                            <button
                                v-for="(label, key) in options.checkingTimes"
                                :key="key"
                                type="button"
                                class="h-9 rounded-md border text-xs font-medium transition-colors"
                                :class="
                                    form.checking_time === key
                                        ? 'border-primary bg-primary text-primary-foreground shadow-sm'
                                        : 'border-border bg-card text-muted-foreground hover:bg-accent'
                                "
                                @click="form.checking_time = key"
                            >
                                {{ label }}
                            </button>
                        </div>
                    </div>

                    <div class="space-y-1.5">
                        <Label required>Cell</Label>
                        <Select v-model="form.cell_id" :options="cellOptions" />
                    </div>

                    <div class="space-y-1.5 sm:col-span-2">
                        <Label required>Purchase Order (PO)</Label>
                        <Select v-model="form.purchase_order_id" :options="orderOptions" />
                        <p v-if="form.errors.purchase_order_id" class="text-xs text-destructive">{{ form.errors.purchase_order_id }}</p>
                    </div>
                </div>

                <div class="mt-4 space-y-2 border-t border-border pt-4">
                    <Label required>Area Sesi (minimal 1 area tersisa)</Label>
                    <div class="flex flex-wrap gap-2">
                        <button
                            v-for="area in options.areas"
                            :key="area.id"
                            type="button"
                            class="rounded-md border px-3 py-1.5 text-xs font-medium transition-colors"
                            :class="
                                form.area_ids.includes(area.id)
                                    ? 'border-primary bg-primary text-primary-foreground shadow-sm'
                                    : 'border-border bg-card text-foreground hover:bg-accent'
                            "
                            @click="toggleArea(area.id)"
                        >
                            {{ area.name }}
                        </button>
                    </div>
                </div>

                <div class="mt-4 space-y-1.5">
                    <Label for-id="edit-note">Catatan</Label>
                    <Textarea id="edit-note" v-model="form.note" :rows="2" />
                </div>
            </Card>

            <div class="space-y-4">
                <div class="flex items-center justify-between">
                    <h2 class="text-base font-semibold text-foreground">Proses &amp; Detail Defect</h2>
                    <p v-if="form.errors.items" class="text-xs font-medium text-destructive">{{ form.errors.items }}</p>
                </div>

                <Card v-for="proc in activeProcesses" :key="proc.id" class="p-4">
                    <div class="mb-3 flex flex-wrap items-center gap-2">
                        <span class="font-semibold text-foreground">{{ proc.name }}</span>
                        <Badge variant="outline">{{ proc.area_name }}</Badge>
                        <Badge variant="secondary" class="font-mono">{{ proc.qty_check }} pcs</Badge>
                    </div>

                    <div class="space-y-3">
                        <div
                            v-for="d in proc.defects"
                            :key="d.id"
                            class="rounded-lg border border-border bg-muted/20 p-3"
                        >
                            <div class="flex items-center justify-between gap-3">
                                <span class="text-sm font-medium text-foreground">{{ d.name }}</span>
                                <div class="flex items-center gap-2">
                                    <span class="text-xs text-muted-foreground">Qty:</span>
                                    <Input
                                        v-model="defectInputs[proc.id][d.id].qty"
                                        type="number"
                                        min="0"
                                        :max="proc.qty_check"
                                        class="w-20 text-center"
                                    />
                                </div>
                            </div>

                            <div
                                v-if="Number(defectInputs[proc.id][d.id].qty || 0) > 0"
                                class="mt-3 grid gap-3 border-t border-border pt-3 sm:grid-cols-2"
                            >
                                <div class="space-y-1">
                                    <Label required>Root Cause</Label>
                                    <Input v-model="defectInputs[proc.id][d.id].root_cause" />
                                </div>
                                <div class="space-y-1">
                                    <Label required>Action Plan</Label>
                                    <Input v-model="defectInputs[proc.id][d.id].action_plan" />
                                </div>
                                <div class="space-y-1">
                                    <Label>Durasi Stop Line</Label>
                                    <Input v-model="defectInputs[proc.id][d.id].stop_line_duration" />
                                </div>
                                <div class="space-y-1">
                                    <Label>Corrective</Label>
                                    <Input v-model="defectInputs[proc.id][d.id].corrective" />
                                </div>
                            </div>
                        </div>
                    </div>
                </Card>
            </div>

            <div class="flex items-center justify-end gap-2">
                <Link
                    :href="`/admin-v2/rqc-inspections/${inspection.id}`"
                    class="inline-flex h-9 items-center rounded-md border border-input bg-card px-4 text-sm font-medium text-foreground hover:bg-accent"
                >
                    Batal
                </Link>
                <Button type="submit" :disabled="form.processing">
                    <Save class="size-4" />
                    {{ form.processing ? 'Menyimpan...' : 'Simpan Koreksi' }}
                </Button>
            </div>
        </form>
    </AdminLayout>
</template>
