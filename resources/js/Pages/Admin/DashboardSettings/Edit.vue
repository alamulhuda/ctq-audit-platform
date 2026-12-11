<script setup>
import { computed } from 'vue';
import { Head, useForm } from '@inertiajs/vue3';
import { Save } from 'lucide-vue-next';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import PageHeader from '@/Components/Admin/PageHeader.vue';
import Button from '@/Components/ui/Button.vue';
import Card from '@/Components/ui/Card.vue';
import Input from '@/Components/ui/Input.vue';
import Label from '@/Components/ui/Label.vue';
import Select from '@/Components/ui/Select.vue';
import Switch from '@/Components/ui/Switch.vue';

const props = defineProps({
    setting: { type: Object, required: true },
    widgetCatalog: { type: Object, required: true },
    limits: { type: Object, required: true },
});

const form = useForm({
    daily_defect_threshold: props.setting.daily_defect_threshold,
    weekly_defect_threshold: props.setting.weekly_defect_threshold,
    chart_point_width: String(props.setting.chart_point_width),
    top_defect_limit: props.setting.top_defect_limit,
    findings_limit: props.setting.findings_limit,
    panel_row_limit: props.setting.panel_row_limit,
    summary_widgets: [...props.setting.summary_widgets],
    rqc_widgets: [...props.setting.rqc_widgets],
});

const chartPointWidthOptions = computed(() => {
    const presets = [
        { value: '56', label: 'Rapat (56 px)' },
        { value: '76', label: 'Standar (76 px)' },
        { value: '96', label: 'Lega (96 px)' },
        { value: '120', label: 'Sangat Lega (120 px)' },
    ];
    const current = String(form.chart_point_width);
    if (current && !presets.some((item) => item.value === current)) {
        return [{ value: current, label: `Saat ini (${current} px)` }, ...presets];
    }
    return presets;
});

function hasWidget(group, key) {
    return form[group].includes(key);
}

function toggleWidget(group, key, enabled) {
    if (enabled) {
        if (!form[group].includes(key)) {
            form[group] = [...form[group], key];
        }
    } else {
        form[group] = form[group].filter((item) => item !== key);
    }
}

function submit() {
    form.put('/admin/dashboard-settings', {
        preserveScroll: true,
    });
}
</script>

<template>
    <Head title="Tampilan Dashboard — Admin Panel" />

    <AdminLayout title="Tampilan Dashboard">
        <PageHeader
            title="Pengaturan Tampilan Dashboard"
            description="Atur ambang batas defect, kepadatan chart, batas baris panel, dan visibilitas widget pada Dashboard Auditor."
        >
            <template #actions>
                <Button size="sm" :disabled="form.processing" @click="submit">
                    <Save class="size-4" />
                    {{ form.processing ? 'Menyimpan...' : 'Simpan Pengaturan' }}
                </Button>
            </template>
        </PageHeader>

        <form class="space-y-8" @submit.prevent="submit">
            <!-- Section 1: Ambang & Chart -->
            <div class="grid gap-6 lg:grid-cols-12">
                <div class="lg:col-span-4">
                    <h2 class="text-base font-semibold text-foreground">Ambang &amp; Grafik</h2>
                    <p class="mt-1 text-sm leading-relaxed text-muted-foreground">
                        Garis batas defect rate harian/mingguan dan lebar minimum per titik tanggal pada grafik.
                    </p>
                </div>

                <Card class="p-5 lg:col-span-8">
                    <div class="grid gap-4 sm:grid-cols-3">
                        <div class="space-y-1.5">
                            <Label for-id="daily_defect_threshold" required>Ambang harian (%)</Label>
                            <Input id="daily_defect_threshold" v-model="form.daily_defect_threshold" type="number" step="0.5" min="0" max="100" />
                            <p v-if="form.errors.daily_defect_threshold" class="text-xs text-destructive">{{ form.errors.daily_defect_threshold }}</p>
                        </div>

                        <div class="space-y-1.5">
                            <Label for-id="weekly_defect_threshold" required>Ambang mingguan (%)</Label>
                            <Input id="weekly_defect_threshold" v-model="form.weekly_defect_threshold" type="number" step="0.5" min="0" max="100" />
                            <p v-if="form.errors.weekly_defect_threshold" class="text-xs text-destructive">{{ form.errors.weekly_defect_threshold }}</p>
                        </div>

                        <div class="space-y-1.5">
                            <Label for-id="chart_point_width" required>Lebar titik chart</Label>
                            <Select
                                id="chart_point_width"
                                v-model="form.chart_point_width"
                                :options="chartPointWidthOptions"
                                placeholder="Pilih kepadatan chart"
                            />
                            <p v-if="form.errors.chart_point_width" class="text-xs text-destructive">{{ form.errors.chart_point_width }}</p>
                        </div>
                    </div>
                </Card>
            </div>

            <!-- Section 2: Batas Baris -->
            <div class="grid gap-6 border-t border-border pt-6 lg:grid-cols-12">
                <div class="lg:col-span-4">
                    <h2 class="text-base font-semibold text-foreground">Batas Baris Panel</h2>
                    <p class="mt-1 text-sm leading-relaxed text-muted-foreground">
                        Sisanya otomatis diringkas ke baris “Lainnya (n)” agar dashboard tetap satu layar tanpa kehilangan total.
                    </p>
                </div>

                <Card class="p-5 lg:col-span-8">
                    <div class="grid gap-4 sm:grid-cols-3">
                        <div class="space-y-1.5">
                            <Label for-id="panel_row_limit" required>Baris panel RQC/TQC</Label>
                            <Input id="panel_row_limit" v-model="form.panel_row_limit" type="number" min="1" max="30" />
                            <p v-if="form.errors.panel_row_limit" class="text-xs text-destructive">{{ form.errors.panel_row_limit }}</p>
                        </div>

                        <div class="space-y-1.5">
                            <Label for-id="top_defect_limit" required>Batas top defect</Label>
                            <Input id="top_defect_limit" v-model="form.top_defect_limit" type="number" min="1" max="50" />
                            <p v-if="form.errors.top_defect_limit" class="text-xs text-destructive">{{ form.errors.top_defect_limit }}</p>
                        </div>

                        <div class="space-y-1.5">
                            <Label for-id="findings_limit" required>Batas baris temuan</Label>
                            <Input id="findings_limit" v-model="form.findings_limit" type="number" min="1" max="200" />
                            <p v-if="form.errors.findings_limit" class="text-xs text-destructive">{{ form.errors.findings_limit }}</p>
                        </div>
                    </div>
                </Card>
            </div>

            <!-- Section 3: Visibilitas Widget -->
            <div class="grid gap-6 border-t border-border pt-6 lg:grid-cols-12">
                <div class="lg:col-span-4">
                    <h2 class="text-base font-semibold text-foreground">Visibilitas Widget</h2>
                    <p class="mt-1 text-sm leading-relaxed text-muted-foreground">
                        Tampilkan atau sembunyikan blok tertentu di halaman Ringkasan (`/dashboard`) dan RQC Inline (`/dashboard/rqc`).
                    </p>
                </div>

                <div class="grid gap-4 sm:grid-cols-2 lg:col-span-8">
                    <Card class="p-5">
                        <h3 class="mb-3 text-xs font-semibold uppercase tracking-wider text-muted-foreground">
                            Halaman Ringkasan
                        </h3>
                        <div class="divide-y divide-border/70">
                            <div
                                v-for="(label, key) in widgetCatalog.summary"
                                :key="key"
                                class="flex items-center justify-between gap-3 py-2.5"
                            >
                                <span class="text-sm text-foreground">{{ label }}</span>
                                <Switch
                                    :model-value="hasWidget('summary_widgets', key)"
                                    @update:model-value="(val) => toggleWidget('summary_widgets', key, val)"
                                />
                            </div>
                        </div>
                    </Card>

                    <Card class="p-5">
                        <h3 class="mb-3 text-xs font-semibold uppercase tracking-wider text-muted-foreground">
                            Halaman RQC Inline
                        </h3>
                        <div class="divide-y divide-border/70">
                            <div
                                v-for="(label, key) in widgetCatalog.rqc"
                                :key="key"
                                class="flex items-center justify-between gap-3 py-2.5"
                            >
                                <span class="text-sm text-foreground">{{ label }}</span>
                                <Switch
                                    :model-value="hasWidget('rqc_widgets', key)"
                                    @update:model-value="(val) => toggleWidget('rqc_widgets', key, val)"
                                />
                            </div>
                        </div>
                    </Card>
                </div>
            </div>
        </form>
    </AdminLayout>
</template>
