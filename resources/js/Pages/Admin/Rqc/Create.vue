<script setup>
import { computed, reactive, ref, watch } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { ArrowLeft, Camera, ClipboardPlus, Save, X } from 'lucide-vue-next';
import axios from 'axios';
import { compressImage } from '@/Support/compressImage';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import Badge from '@/Components/ui/Badge.vue';
import Button from '@/Components/ui/Button.vue';
import Card from '@/Components/ui/Card.vue';
import DatePicker from '@/Components/ui/DatePicker.vue';
import Input from '@/Components/ui/Input.vue';
import Label from '@/Components/ui/Label.vue';
import Select from '@/Components/ui/Select.vue';
import Skeleton from '@/Components/ui/Skeleton.vue';
import Textarea from '@/Components/ui/Textarea.vue';

const props = defineProps({
    today: { type: String, required: true },
    rovings: { type: Array, required: true },
    cells: { type: Array, required: true },
    checkingTimes: { type: Object, required: true },
});

const form = useForm({
    user_id: '',
    inspected_date: props.today,
    checking_time: 'MORNING',
    cell_id: '',
    model_id: '',
    purchase_order_id: '',
    area_ids: [],
    note: '',
    items: [],
});

const setupLoading = ref(false);
const modelOrders = ref([]);
const modelAreas = ref([]);
const modelProcesses = ref([]);
const defectInputs = reactive({});

const selectedRoving = computed(() =>
    props.rovings.find((r) => String(r.id) === String(form.user_id)) ?? null,
);

const rovingOptions = computed(() =>
    props.rovings.map((r) => ({
        value: String(r.id),
        label: r.nik ? `${r.name} (${r.nik})` : r.name,
    })),
);

const modelOptions = computed(() =>
    (selectedRoving.value?.models ?? []).map((m) => ({
        value: String(m.id),
        label: m.name,
    })),
);

const cellOptions = computed(() =>
    props.cells.map((c) => ({
        value: String(c.id),
        label: c.factory ? `${c.name} · ${c.factory}` : c.name,
    })),
);

const orderOptions = computed(() =>
    modelOrders.value.map((o) => ({
        value: String(o.id),
        label: o.article
            ? `${o.po_number} · ${o.article_name ? `${o.article} (${o.article_name})` : o.article}`
            : o.article_name
              ? `${o.po_number} · ${o.article_name}`
              : o.po_number,
    })),
);

watch(
    () => form.user_id,
    () => {
        form.model_id = '';
        form.purchase_order_id = '';
        form.area_ids = [];
        modelOrders.value = [];
        modelAreas.value = [];
        modelProcesses.value = [];
    },
);

watch(
    () => form.model_id,
    async (modelId) => {
        form.purchase_order_id = '';
        form.area_ids = [];
        modelOrders.value = [];
        modelAreas.value = [];
        modelProcesses.value = [];
        if (!modelId) return;

        setupLoading.value = true;
        try {
            const { data } = await axios.get(`/admin/rqc-inspections/model-setup/${modelId}`);
            modelOrders.value = data.orders ?? [];
            modelAreas.value = data.areas ?? [];
            modelProcesses.value = data.processes ?? [];
            // Inisialisasi state defect per proses
            for (const p of modelProcesses.value) {
                defectInputs[p.id] ??= {};
                for (const d of p.defects) {
                    defectInputs[p.id][d.id] ??= {
                        qty: 0,
                        root_cause: '',
                        action_plan: '',
                        stop_line_duration: '',
                        corrective: '',
                        photo: null,
                        photo_preview: null,
                        photo_action_plan: null,
                        photo_action_plan_preview: null,
                    };
                }
            }
        } finally {
            setupLoading.value = false;
        }
    },
);

function toggleArea(areaId) {
    if (form.area_ids.includes(areaId)) {
        form.area_ids = form.area_ids.filter((id) => id !== areaId);
    } else {
        form.area_ids = [...form.area_ids, areaId];
    }
}

const activeProcesses = computed(() =>
    modelProcesses.value.filter((p) => form.area_ids.includes(p.area_id)),
);

const totalSample = computed(() =>
    activeProcesses.value.reduce((acc, p) => acc + Number(p.qty_check_default || 0), 0),
);

const totalDefect = computed(() => {
    let sum = 0;
    for (const p of activeProcesses.value) {
        const map = defectInputs[p.id] ?? {};
        for (const d of p.defects) {
            sum += Number(map[d.id]?.qty || 0);
        }
    }
    return sum;
});

async function onDefectPhotoChange(procId, defectId, field, event) {
    const file = event.target?.files?.[0];
    if (!file) return;
    const compressed = await compressImage(file);
    const entry = defectInputs[procId][defectId];
    const previewKey = `${field}_preview`;
    if (entry[previewKey]?.startsWith('blob:')) {
        URL.revokeObjectURL(entry[previewKey]);
    }
    entry[field] = compressed;
    entry[previewKey] = URL.createObjectURL(compressed);
    event.target.value = '';
}

function clearDefectPhoto(procId, defectId, field) {
    const entry = defectInputs[procId][defectId];
    const previewKey = `${field}_preview`;
    if (entry[previewKey]?.startsWith('blob:')) {
        URL.revokeObjectURL(entry[previewKey]);
    }
    entry[field] = null;
    entry[previewKey] = null;
}

function submit() {
    form.items = activeProcesses.value.map((p) => ({
        model_process_id: p.id,
        defects: p.defects
            .filter((d) => Number(defectInputs[p.id]?.[d.id]?.qty || 0) > 0)
            .map((d) => {
                const entry = defectInputs[p.id][d.id];
                const payload = {
                    process_defect_id: d.id,
                    qty: Number(entry.qty),
                    root_cause: entry.root_cause,
                    action_plan: entry.action_plan,
                    stop_line_duration: entry.stop_line_duration || null,
                    corrective: entry.corrective || null,
                };
                if (entry.photo) payload.photo = entry.photo;
                if (entry.photo_action_plan) payload.photo_action_plan = entry.photo_action_plan;
                return payload;
            }),
    }));

    form.post('/admin/rqc-inspections', { preserveScroll: true, forceFormData: true });
}
</script>

<template>
    <Head title="Tambah Input RQC — Admin Panel" />

    <AdminLayout title="Tambah Input RQC">
        <div class="mb-5 flex items-center justify-between gap-3">
            <div class="flex items-center gap-3">
                <Link
                    href="/admin/rqc-inspections"
                    class="inline-flex size-9 items-center justify-center rounded-md border border-border bg-card text-muted-foreground hover:bg-accent hover:text-foreground"
                >
                    <ArrowLeft class="size-4" />
                </Link>
                <div>
                    <h1 class="flex items-center gap-2 text-2xl font-semibold tracking-tight text-foreground">
                        <ClipboardPlus class="size-5 shrink-0 text-primary" />
                        Input RQC
                    </h1>
                    <p class="mt-0.5 text-sm text-muted-foreground">
                        Model mengikuti penugasan roving; seluruh validasi diproses lewat RqcInspectionService.
                    </p>
                </div>
            </div>
        </div>

        <form class="space-y-6" @submit.prevent="submit">
            <!-- Header Sesi -->
            <Card class="p-5">
                <h2 class="mb-4 text-base font-semibold text-foreground">Informasi Sesi</h2>
                <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    <div class="space-y-1.5">
                        <Label required>Roving</Label>
                        <Select v-model="form.user_id" :options="rovingOptions" placeholder="Pilih roving..." />
                        <p v-if="form.errors.user_id" class="text-xs text-destructive">{{ form.errors.user_id }}</p>
                    </div>

                    <div class="space-y-1.5">
                        <Label for-id="rqc-date" required>Tanggal Inspeksi</Label>
                        <DatePicker id="rqc-date" v-model="form.inspected_date" />
                        <p v-if="form.errors.inspected_date" class="text-xs text-destructive">{{ form.errors.inspected_date }}</p>
                    </div>

                    <div class="space-y-1.5">
                        <Label required>Checking Time</Label>
                        <div class="grid grid-cols-2 gap-2">
                            <button
                                v-for="(label, key) in checkingTimes"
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
                        <p v-if="form.errors.checking_time" class="text-xs text-destructive">{{ form.errors.checking_time }}</p>
                    </div>

                    <div class="space-y-1.5">
                        <Label required>Cell</Label>
                        <Select v-model="form.cell_id" :options="cellOptions" placeholder="Pilih cell..." />
                        <p v-if="form.errors.cell_id" class="text-xs text-destructive">{{ form.errors.cell_id }}</p>
                    </div>

                    <div class="space-y-1.5">
                        <Label required>Model</Label>
                        <Select
                            v-model="form.model_id"
                            :options="modelOptions"
                            :disabled="!form.user_id"
                            :placeholder="form.user_id ? 'Pilih model...' : 'Pilih roving dulu'"
                        />
                        <p v-if="form.errors.model_id" class="text-xs text-destructive">{{ form.errors.model_id }}</p>
                    </div>

                    <div class="space-y-1.5">
                        <Label required>Purchase Order (PO)</Label>
                        <Select
                            v-model="form.purchase_order_id"
                            :options="orderOptions"
                            :disabled="!form.model_id || setupLoading"
                            :placeholder="form.model_id ? 'Pilih PO...' : 'Pilih model dulu'"
                        />
                        <p v-if="form.errors.purchase_order_id" class="text-xs text-destructive">{{ form.errors.purchase_order_id }}</p>
                    </div>
                </div>

                <!-- Multi-area selector -->
                <div v-if="setupLoading" class="mt-4 space-y-2 border-t border-border pt-4">
                    <Skeleton class="h-3.5 w-48" />
                    <div class="flex flex-wrap gap-2">
                        <Skeleton v-for="n in 3" :key="n" class="h-8 w-24 rounded-md" />
                    </div>
                </div>
                <div v-else-if="modelAreas.length" class="mt-4 space-y-2 border-t border-border pt-4">
                    <Label required>Pilih Area Inspeksi (bisa lebih dari satu)</Label>
                    <div class="flex flex-wrap gap-2">
                        <button
                            v-for="area in modelAreas"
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
                    <p v-if="form.errors.area_ids" class="text-xs text-destructive">{{ form.errors.area_ids }}</p>
                </div>

                <div class="mt-4 space-y-1.5">
                    <Label for-id="rqc-note">Catatan (opsional)</Label>
                    <Textarea id="rqc-note" v-model="form.note" :rows="2" placeholder="Catatan tambahan sesi..." />
                </div>
            </Card>

            <!-- Daftar Proses & Input Defect -->
            <div v-if="setupLoading" class="space-y-4">
                <div class="space-y-1.5">
                    <Skeleton class="h-5 w-48" />
                    <Skeleton class="h-3.5 w-64" />
                </div>
                <Card v-for="n in 2" :key="n" class="space-y-3 p-4">
                    <div class="flex items-center gap-2">
                        <Skeleton class="h-4 w-40" />
                        <Skeleton class="h-5 w-20 rounded-full" />
                        <Skeleton class="h-5 w-14 rounded-full" />
                    </div>
                    <Skeleton class="h-14 w-full rounded-lg" />
                </Card>
            </div>
            <div v-else-if="activeProcesses.length" class="space-y-4">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <h2 class="text-base font-semibold text-foreground">Proses &amp; Temuan Defect</h2>
                        <p class="text-xs text-muted-foreground">
                            Sampel sesi: <strong>{{ totalSample }} pcs</strong> &middot; Total defect: <strong>{{ totalDefect }} pcs</strong>
                        </p>
                    </div>
                    <p v-if="form.errors.items" class="text-xs font-medium text-destructive">{{ form.errors.items }}</p>
                </div>

                <Card v-for="proc in activeProcesses" :key="proc.id" class="p-4">
                    <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="font-semibold text-foreground">{{ proc.name }}</span>
                            <Badge variant="outline">{{ proc.area_name }}</Badge>
                            <Badge variant="secondary" class="font-mono">{{ proc.qty_check_default }} pcs</Badge>
                            <Badge v-if="proc.is_usp" variant="destructive">USP</Badge>
                        </div>
                    </div>

                    <div v-if="proc.defects.length" class="space-y-3">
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
                                        :max="proc.qty_check_default"
                                        class="w-20 text-center"
                                    />
                                </div>
                            </div>

                            <div
                                v-if="Number(defectInputs[proc.id][d.id].qty || 0) > 0"
                                class="mt-3 grid gap-3 border-t border-border pt-3 sm:grid-cols-2"
                            >
                                <div class="space-y-1">
                                    <Label>Root Cause (opsional)</Label>
                                    <Input v-model="defectInputs[proc.id][d.id].root_cause" placeholder="Opsional" />
                                </div>
                                <div class="space-y-1">
                                    <Label required>Action Plan</Label>
                                    <Input v-model="defectInputs[proc.id][d.id].action_plan" placeholder="Wajib diisi saat qty > 0" />
                                </div>
                                <div class="space-y-1">
                                    <Label>Durasi Stop Line (opsional)</Label>
                                    <Input v-model="defectInputs[proc.id][d.id].stop_line_duration" placeholder="mis. 5 menit" />
                                </div>
                                <div class="space-y-1">
                                    <Label>Corrective (opsional)</Label>
                                    <Input v-model="defectInputs[proc.id][d.id].corrective" placeholder="Tindakan perbaikan permanen" />
                                </div>
                                <div class="space-y-1.5">
                                    <Label>Foto Defect (opsional)</Label>
                                    <div class="flex items-center gap-2.5">
                                        <div v-if="defectInputs[proc.id][d.id].photo_preview" class="relative size-14 shrink-0 overflow-hidden rounded-md border border-border">
                                            <img :src="defectInputs[proc.id][d.id].photo_preview" alt="Preview foto defect" class="h-full w-full object-cover" />
                                            <button
                                                type="button"
                                                class="absolute right-0.5 top-0.5 rounded-full bg-black/70 p-0.5 text-white hover:bg-black"
                                                title="Hapus foto"
                                                @click="clearDefectPhoto(proc.id, d.id, 'photo')"
                                            >
                                                <X class="size-3" />
                                            </button>
                                        </div>
                                        <label class="inline-flex cursor-pointer items-center gap-1.5 rounded-md border border-input bg-card px-3 py-1.5 text-xs font-medium text-foreground hover:bg-accent">
                                            <Camera class="size-3.5" />
                                            {{ defectInputs[proc.id][d.id].photo_preview ? 'Ganti Foto' : 'Unggah Foto' }}
                                            <input type="file" accept="image/*" class="hidden" @change="(e) => onDefectPhotoChange(proc.id, d.id, 'photo', e)" />
                                        </label>
                                    </div>
                                </div>
                                <div class="space-y-1.5">
                                    <Label>Foto Action Plan (opsional)</Label>
                                    <div class="flex items-center gap-2.5">
                                        <div v-if="defectInputs[proc.id][d.id].photo_action_plan_preview" class="relative size-14 shrink-0 overflow-hidden rounded-md border border-border">
                                            <img :src="defectInputs[proc.id][d.id].photo_action_plan_preview" alt="Preview foto action plan" class="h-full w-full object-cover" />
                                            <button
                                                type="button"
                                                class="absolute right-0.5 top-0.5 rounded-full bg-black/70 p-0.5 text-white hover:bg-black"
                                                title="Hapus foto"
                                                @click="clearDefectPhoto(proc.id, d.id, 'photo_action_plan')"
                                            >
                                                <X class="size-3" />
                                            </button>
                                        </div>
                                        <label class="inline-flex cursor-pointer items-center gap-1.5 rounded-md border border-input bg-card px-3 py-1.5 text-xs font-medium text-foreground hover:bg-accent">
                                            <Camera class="size-3.5" />
                                            {{ defectInputs[proc.id][d.id].photo_action_plan_preview ? 'Ganti Foto' : 'Unggah Foto' }}
                                            <input type="file" accept="image/*" class="hidden" @change="(e) => onDefectPhotoChange(proc.id, d.id, 'photo_action_plan', e)" />
                                        </label>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <p v-else class="text-xs text-muted-foreground">Proses ini belum memiliki daftar defect aktif.</p>
                </Card>
            </div>

            <div class="flex items-center justify-end gap-2">
                <Link
                    href="/admin/rqc-inspections"
                    class="inline-flex h-9 items-center rounded-md border border-input bg-card px-4 text-sm font-medium text-foreground hover:bg-accent"
                >
                    Batal
                </Link>
                <Button type="submit" :disabled="form.processing || !activeProcesses.length">
                    <Save class="size-4" />
                    {{ form.processing ? 'Menyimpan...' : 'Simpan Sesi RQC' }}
                </Button>
            </div>
        </form>
    </AdminLayout>
</template>
