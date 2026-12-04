<script setup>
import { computed, reactive, ref, watch } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { ExternalLink, Power, Search } from 'lucide-vue-next';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import PageHeader from '@/Components/Admin/PageHeader.vue';
import DataTable from '@/Components/Admin/DataTable.vue';
import Badge from '@/Components/ui/Badge.vue';
import Button from '@/Components/ui/Button.vue';
import Input from '@/Components/ui/Input.vue';
import Select from '@/Components/ui/Select.vue';

const props = defineProps({
    processes: { type: Object, required: true },
    options: { type: Object, required: true },
    filters: { type: Object, required: true },
});

const filterForm = reactive({
    search: props.filters.search ?? '',
    model_id: props.filters.model_id ? String(props.filters.model_id) : '',
    area_id: props.filters.area_id ? String(props.filters.area_id) : '',
    status: props.filters.status ?? '',
});

const selectedIds = ref([]);

const modelOptions = computed(() => [
    { value: '', label: 'Semua model' },
    ...props.options.models.map((m) => ({ value: String(m.id), label: m.name })),
]);

const areaOptions = computed(() => [
    { value: '', label: 'Semua area' },
    ...props.options.areas.map((a) => ({ value: String(a.id), label: a.name })),
]);

let timer = null;
watch(
    () => filterForm.search,
    () => {
        clearTimeout(timer);
        timer = setTimeout(applyFilters, 280);
    },
);

function applyFilters() {
    const q = {};
    if (filterForm.search) q.search = filterForm.search;
    if (filterForm.model_id) q.model_id = filterForm.model_id;
    if (filterForm.area_id) q.area_id = filterForm.area_id;
    if (filterForm.status) q.status = filterForm.status;
    router.get('/admin-v2/model-processes', q, { preserveState: true, preserveScroll: true, replace: true });
}

function bulkToggle(isActive) {
    if (!selectedIds.value.length) return;
    router.post(
        '/admin-v2/model-processes/bulk-status',
        { ids: selectedIds.value, is_active: isActive },
        {
            preserveScroll: true,
            onSuccess: () => {
                selectedIds.value = [];
            },
        },
    );
}

function ctqTypeVariant(name) {
    const val = (name || '').toLowerCase();
    if (val.includes('appearance')) return 'success';
    if (val.includes('function')) return 'warning';
    return 'destructive';
}

const columns = [
    { key: 'name', label: 'Proses' },
    { key: 'model_name', label: 'Model' },
    { key: 'area_name', label: 'Area' },
    { key: 'ctq_type_name', label: 'Tipe CTQ' },
    { key: 'qty_check_default', label: 'Qty Check', align: 'center' },
    { key: 'defects_count', label: 'Defect', align: 'center' },
    { key: 'status', label: 'Status' },
    { key: 'actions', label: '', align: 'right' },
];
</script>

<template>
    <Head title="Proses CTQ — Admin Panel" />

    <AdminLayout title="Proses CTQ">
        <PageHeader
            title="Direktori Proses CTQ"
            description="Lihat dan aktif/nonaktifkan proses lintas model. Untuk edit detail & defect, buka workspace Model."
        />

        <DataTable
            v-model:selected-ids="selectedIds"
            :columns="columns"
            :rows="processes.data"
            :pagination="processes"
            selectable
            empty-text="Tidak ada proses CTQ yang cocok."
        >
            <template #toolbar>
                <div class="flex flex-col gap-2.5 lg:flex-row lg:items-center lg:justify-between">
                    <div class="grid flex-1 grid-cols-1 gap-2 sm:grid-cols-3">
                        <div class="relative">
                            <Search class="pointer-events-none absolute left-2.5 top-2.5 size-4 text-muted-foreground" />
                            <Input v-model="filterForm.search" placeholder="Cari nama proses..." class="pl-8" />
                        </div>
                        <Select v-model="filterForm.model_id" :options="modelOptions" placeholder="Semua model" @change="applyFilters" />
                        <Select v-model="filterForm.area_id" :options="areaOptions" placeholder="Semua area" @change="applyFilters" />
                    </div>

                    <div v-if="selectedIds.length" class="flex items-center gap-2">
                        <Badge variant="default">{{ selectedIds.length }} dipilih</Badge>
                        <Button variant="outline" size="sm" @click="bulkToggle(true)">
                            <Power class="size-3.5 text-emerald-500" />
                            Aktifkan
                        </Button>
                        <Button variant="outline" size="sm" @click="bulkToggle(false)">
                            <Power class="size-3.5 text-muted-foreground" />
                            Nonaktifkan
                        </Button>
                    </div>
                </div>
            </template>

            <template #cell-name="{ row }">
                <div class="flex items-center gap-1.5">
                    <span class="font-medium text-foreground">{{ row.name }}</span>
                    <Badge v-if="row.is_usp" variant="destructive" class="text-[10px]">USP</Badge>
                </div>
            </template>

            <template #cell-ctq_type_name="{ row }">
                <Badge v-if="row.ctq_type_name" :variant="ctqTypeVariant(row.ctq_type_name)">{{ row.ctq_type_name }}</Badge>
                <span v-else class="text-xs text-muted-foreground">—</span>
            </template>

            <template #cell-qty_check_default="{ row }">
                <span class="font-mono text-xs tabular-nums">{{ row.qty_check_default }} pcs</span>
            </template>

            <template #cell-defects_count="{ row }">
                <Badge variant="destructive" class="tabular-nums">{{ row.defects_count }}</Badge>
            </template>

            <template #cell-status="{ row }">
                <span class="inline-flex items-center gap-1.5 text-xs font-medium">
                    <span class="size-2 rounded-full" :class="row.is_active ? 'bg-emerald-500' : 'bg-muted-foreground/40'" />
                    {{ row.is_active ? 'Aktif' : 'Nonaktif' }}
                </span>
            </template>

            <template #cell-actions="{ row }">
                <Link
                    :href="`/admin-v2/models/${row.model_id}`"
                    class="inline-flex items-center gap-1 text-xs font-medium text-primary hover:underline"
                >
                    Buka Model
                    <ExternalLink class="size-3.5" />
                </Link>
            </template>
        </DataTable>
    </AdminLayout>
</template>
