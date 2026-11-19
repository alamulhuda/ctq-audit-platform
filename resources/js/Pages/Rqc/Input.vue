<script setup>
import RovingLayout from '@/Layouts/RovingLayout.vue';
import { compressImage } from '@/Support/compressImage';
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import axios from 'axios';
import { computed, onBeforeUnmount, ref, watch } from 'vue';

const props = defineProps({
    model: { type: Object, required: true },
    areas: { type: Array, default: () => [] },
    cells: { type: Array, default: () => [] },
    purchaseOrders: { type: Array, default: () => [] },
    checkingTimes: { type: Object, default: () => ({}) },
    today: { type: String, required: true },
    defaultSamplePerProcess: { type: Number, default: 20 },
    dailyThreshold: { type: Number, default: 20 },
    doneToday: { type: Array, default: () => [] },
});

const step = ref(1);
const processes = ref([]);
const loadingSetup = ref(false);
const sessionExists = ref(false);
const sessionMessage = ref('');
const clientError = ref('');
const expanded = ref({});
const previews = ref({});
const photoMeta = ref({});
const draftSavedAt = ref('');
const draftNotice = ref('');
const photoNotice = ref('');
const completed = ref(false);
const submitting = ref(false);
const pendingDraft = ref(null);
const compliance = ref(false);
const complianceError = ref('');
const dateInput = ref(null);

let sessionTimer = null;
let draftTimer = null;
let stopBeforeGuard = null;

const rootCauseOptions = [
    'Suhu mesin press tidak stabil',
    'Setting mesin tidak sesuai standar',
    'Material cacat dari supplier',
    'Metode kerja belum standar',
    'Kelalaian operator',
    'Lingkungan kerja tidak mendukung',
];

const form = useForm({
    inspected_date: props.today,
    checking_time: '',
    cell_id: '',
    area_id: '',
    purchase_order_id: '',
    note: '',
    items: [],
});

const cellOptions = computed(() =>
    props.cells.map((cell) => ({
        value: cell.id,
        label: `${cell.name} — ${cell.factory}`,
    })),
);

const poOptions = computed(() =>
    props.purchaseOrders.map((po) => {
        const parts = [`PO ${po.po_number}`];

        if (Number(po.qty_order) > 0) {
            parts.push(`Qty: ${formatNumber(po.qty_order)} prs`);
        }

        if (po.destination) {
            parts.push(po.destination);
        }

        return {
            value: po.id,
            label: parts.join(' · '),
        };
    }),
);

const selectedCell = computed(() =>
    props.cells.find((cell) => Number(cell.id) === Number(form.cell_id)),
);

const selectedArea = computed(() =>
    props.areas.find((area) => Number(area.id) === Number(form.area_id)),
);

const selectedPo = computed(() =>
    props.purchaseOrders.find(
        (po) => Number(po.id) === Number(form.purchase_order_id),
    ),
);

const doneCombos = computed(
    () =>
        new Set(
            props.doneToday.map(
                (row) =>
                    `${row.inspected_date}|${row.area_id}|${row.checking_time}|${row.cell_id}`,
            ),
        ),
);

const isDoneCombo = computed(
    () =>
        Boolean(
            form.inspected_date &&
                form.area_id &&
                form.checking_time &&
                form.cell_id,
        ) &&
        doneCombos.value.has(
            `${form.inspected_date}|${form.area_id}|${form.checking_time}|${form.cell_id}`,
        ),
);

const totalDefect = computed(() =>
    processes.value.reduce((sum, process, index) => sum + processTotal(index), 0),
);

const totalSample = computed(() =>
    processes.value.reduce(
        (sum, process) => sum + (Number(process.qty_check) || 0),
        0,
    ),
);

const sampleHint = computed(() =>
    processes.value.length
        ? 'Sesuai setup'
        : `Bawaan ${props.defaultSamplePerProcess} pcs`,
);

const totalDefectRate = computed(
    () => totalDefect.value / Math.max(1, totalSample.value),
);

const totalPassRate = computed(() => Math.max(0, 1 - totalDefectRate.value));

const sessionReady = computed(
    () =>
        Boolean(form.inspected_date) &&
        Boolean(form.checking_time) &&
        Boolean(form.cell_id) &&
        Boolean(form.area_id) &&
        Boolean(form.purchase_order_id),
);

const noteLength = computed(() => String(form.note ?? '').length);

const thresholdPercent = computed(() => Number(props.dailyThreshold) || 20);

const backLabel = computed(() => {
    if (step.value === 1) {
        return 'Kembali ke Antrean';
    }

    if (step.value === 2) {
        return 'Kembali ke Sesi';
    }

    return 'Kembali ke Proses';
});

const errorList = computed(() => Object.values(form.errors));

function formatNumber(value) {
    return new Intl.NumberFormat('id-ID').format(Number(value) || 0);
}

function formatPercentValue(value) {
    return `${Number(value).toLocaleString('id-ID', {
        maximumFractionDigits: 2,
    })}%`;
}

function processTotal(index) {
    const item = form.items[index];

    if (!item?.defects) {
        return 0;
    }

    return item.defects.reduce(
        (sum, defect) => sum + (Number(defect.qty) || 0),
        0,
    );
}

function processRate(index) {
    const process = processes.value[index];

    if (!process) {
        return 0;
    }

    return processTotal(index) / Math.max(1, process.qty_check);
}

function processRatePercent(index) {
    return (processRate(index) * 100).toFixed(1);
}

function processOverflow(index) {
    const process = processes.value[index];

    return Boolean(process) && processTotal(index) > process.qty_check;
}

function detailIncomplete(index) {
    const item = form.items[index];

    if (!item || processTotal(index) === 0) {
        return false;
    }

    return (
        !String(item.action_plan ?? '').trim() ||
        !String(item.root_cause ?? '').trim()
    );
}

function firstDefectLabel(index) {
    const process = processes.value[index];
    const item = form.items[index];

    if (!process || !item) {
        return '';
    }

    const defectIndex = item.defects.findIndex(
        (defect) => Number(defect.qty) > 0,
    );

    return process.defects[defectIndex]?.name ?? process.name;
}

function defectSummary(index) {
    const process = processes.value[index];
    const item = form.items[index];

    if (!process || !item) {
        return '';
    }

    return item.defects
        .map((defect, defectIndex) => {
            const qty = Number(defect.qty) || 0;

            if (qty <= 0) {
                return null;
            }

            return `${process.defects[defectIndex]?.name ?? 'Defect'} × ${qty}`;
        })
        .filter(Boolean)
        .join(', ');
}

function adjust(index, defectIndex, delta) {
    const item = form.items[index];

    if (!item) {
        return;
    }

    const current = Number(item.defects[defectIndex].qty) || 0;
    item.defects[defectIndex].qty = Math.max(0, Math.min(1000, current + delta));
    maybeExpand(index);
}

function maybeExpand(index) {
    if (
        form.items[index]?.defects?.some((defect) => Number(defect.qty) > 0)
    ) {
        expanded.value[index] = true;
    }
}

function toggle(index) {
    expanded.value[index] = !expanded.value[index];
}

function setToday() {
    form.inspected_date = props.today;
}

function openDatePicker() {
    if (typeof dateInput.value?.showPicker === 'function') {
        try {
            dateInput.value.showPicker();

            return;
        } catch {
            // Browser menolak showPicker (mis. bukan gesture pengguna).
        }
    }

    dateInput.value?.focus();
}

function formatSessionDate(value) {
    const [year, month, day] = String(value ?? '').split('-');

    if (!year || !month || !day) {
        return value;
    }

    return `${day}/${month}/${year}`;
}

function formatReviewDate(value) {
    if (!value) {
        return '—';
    }

    return new Date(`${value}T00:00:00`).toLocaleDateString('id-ID', {
        day: '2-digit',
        month: 'short',
        year: 'numeric',
    });
}

function sessionLabel() {
    return props.checkingTimes[form.checking_time] ?? '—';
}

function nowTimeLabel() {
    return new Date().toLocaleTimeString('id-ID', {
        hour: '2-digit',
        minute: '2-digit',
    });
}

function formatFileSize(bytes) {
    const size = Number(bytes) || 0;

    if (size >= 1024 * 1024) {
        return `${(size / (1024 * 1024)).toFixed(1)} MB`;
    }

    return `${Math.max(1, Math.round(size / 1024))} KB`;
}

function photoName(index, field = 'photo') {
    const file = form.items[index]?.[field];

    return file instanceof File ? file.name : '';
}

function photoMetaLabel(index, field = 'photo') {
    const meta = photoMeta.value[index]?.[field];

    if (!meta) {
        return '';
    }

    return `${formatFileSize(meta.size)} · ${meta.at} WIB`;
}

function revokePreview(index, field) {
    const url = previews.value[index]?.[field];

    if (url) {
        URL.revokeObjectURL(url);
    }

    if (previews.value[index]) {
        delete previews.value[index][field];
    }
}

async function onPhoto(event, index, field = 'photo') {
    const file = event.target.files?.[0];

    if (!file) {
        return;
    }

    const compressed = await compressImage(file);

    form.items[index][field] = compressed;

    revokePreview(index, field);

    previews.value[index] = previews.value[index] ?? {};
    previews.value[index][field] = URL.createObjectURL(compressed);

    photoMeta.value[index] = photoMeta.value[index] ?? {};
    photoMeta.value[index][field] = {
        size: compressed.size,
        at: nowTimeLabel(),
    };

    event.target.value = '';
}

function removePhoto(index, field = 'photo') {
    form.items[index][field] = null;

    revokePreview(index, field);

    if (photoMeta.value[index]) {
        delete photoMeta.value[index][field];
    }
}

function scrollToProcess(index) {
    window.setTimeout(() => {
        document
            .getElementById(`rqc-process-${index}`)
            ?.scrollIntoView({ behavior: 'smooth', block: 'center' });
    }, 60);
}

async function loadSetup() {
    if (!form.area_id) {
        processes.value = [];
        form.items = [];

        return;
    }

    loadingSetup.value = true;
    clientError.value = '';

    try {
        const { data } = await axios.get(
            route('rqc.input.setup', props.model.id),
            { params: { area_id: form.area_id } },
        );

        processes.value = data.processes;
        form.items = data.processes.map((process) => ({
            model_process_id: process.id,
            defects: process.defects.map((defect) => ({
                process_defect_id: defect.id,
                qty: 0,
            })),
            photo: null,
            photo_action_plan: null,
            action_plan: '',
            stop_line_duration: '',
            root_cause: '',
            corrective: '',
        }));
        expanded.value = {};
        previews.value = {};
        photoMeta.value = {};

        if (pendingDraft.value) {
            applyDraftItems(pendingDraft.value);
            pendingDraft.value = null;
        }
    } catch {
        clientError.value = 'Gagal memuat setup proses. Coba pilih area lagi.';
    } finally {
        loadingSetup.value = false;
    }
}

watch(
    () => form.area_id,
    () => loadSetup(),
);

let sessionRequest = 0;

async function checkSession() {
    const request = ++sessionRequest;

    try {
        const { data } = await axios.get(route('rqc.input.check-session'), {
            params: {
                inspected_date: form.inspected_date,
                checking_time: form.checking_time,
                cell_id: form.cell_id,
                area_id: form.area_id,
            },
        });

        if (request !== sessionRequest) {
            return sessionExists.value;
        }

        sessionExists.value = Boolean(data.exists);
        sessionMessage.value = data.message ?? '';

        return sessionExists.value;
    } catch {
        if (request !== sessionRequest) {
            return sessionExists.value;
        }

        sessionExists.value = false;

        return false;
    }
}

watch(
    () => [form.inspected_date, form.checking_time, form.cell_id, form.area_id],
    () => {
        window.clearTimeout(sessionTimer);
        sessionExists.value = false;
        sessionMessage.value = '';
        sessionRequest += 1;

        if (
            !form.inspected_date ||
            !form.checking_time ||
            !form.cell_id ||
            !form.area_id
        ) {
            return;
        }

        sessionTimer = window.setTimeout(checkSession, 350);
    },
);

const page = usePage();
const draftKey = `rqc:draft:${page.props.auth.user.id}:${props.model.id}`;

function hasDraftContent() {
    if (
        form.checking_time ||
        form.cell_id ||
        form.area_id ||
        form.purchase_order_id ||
        String(form.note ?? '').trim()
    ) {
        return true;
    }

    return form.items.some(
        (item) =>
            item.defects.some((defect) => Number(defect.qty) > 0) ||
            String(item.action_plan ?? '').trim() ||
            String(item.stop_line_duration ?? '').trim() ||
            String(item.root_cause ?? '').trim() ||
            String(item.corrective ?? '').trim() ||
            Boolean(item.photo) ||
            Boolean(item.photo_action_plan),
    );
}

function readDraft() {
    try {
        const raw = window.localStorage.getItem(draftKey);

        return raw ? JSON.parse(raw) : null;
    } catch {
        return null;
    }
}

function saveDraft() {
    if (completed.value || form.processing) {
        return;
    }

    if (!hasDraftContent()) {
        clearDraft();

        return;
    }

    try {
        window.localStorage.setItem(
            draftKey,
            JSON.stringify({
                version: 1,
                saved_at: new Date().toISOString(),
                session: {
                    inspected_date: form.inspected_date,
                    checking_time: form.checking_time,
                    cell_id: form.cell_id,
                    area_id: form.area_id,
                    purchase_order_id: form.purchase_order_id,
                    note: form.note,
                },
                items: form.items.map((item) => ({
                    model_process_id: item.model_process_id,
                    defects: item.defects.map((defect) => ({
                        qty: Number(defect.qty) || 0,
                    })),
                    action_plan: item.action_plan,
                    stop_line_duration: item.stop_line_duration,
                    root_cause: item.root_cause,
                    corrective: item.corrective,
                    has_photo: Boolean(item.photo),
                    has_action_plan_photo: Boolean(item.photo_action_plan),
                })),
            }),
        );

        draftSavedAt.value = nowTimeLabel();
    } catch {
        // localStorage penuh/diblokir: jangan ganggu proses input.
    }
}

function clearDraft() {
    try {
        window.localStorage.removeItem(draftKey);
    } catch {
        // abaikan
    }

    draftSavedAt.value = '';
}

function scheduleDraftSave() {
    window.clearTimeout(draftTimer);
    draftTimer = window.setTimeout(saveDraft, 400);
}

function applyDraftItems(draft) {
    const savedItems = Array.isArray(draft.items) ? draft.items : [];

    savedItems.forEach((saved) => {
        const index = form.items.findIndex(
            (item) => item.model_process_id === saved.model_process_id,
        );

        if (index < 0) {
            return;
        }

        const item = form.items[index];

        (saved.defects ?? []).forEach((savedDefect, defectIndex) => {
            const defect = savedDefect.process_defect_id
                ? item.defects.find(
                      (row) =>
                          row.process_defect_id ===
                          savedDefect.process_defect_id,
                  )
                : item.defects[defectIndex];

            if (!defect) {
                return;
            }

            defect.qty = Math.max(0, Number(savedDefect.qty) || 0);
        });

        item.action_plan = saved.action_plan ?? '';
        item.stop_line_duration = saved.stop_line_duration ?? '';
        item.root_cause = saved.root_cause ?? '';
        item.corrective = saved.corrective ?? '';

        if (processTotal(index) > 0) {
            expanded.value[index] = true;
        }
    });

    if (
        savedItems.some(
            (item) => item.has_photo || item.has_action_plan_photo,
        )
    ) {
        photoNotice.value =
            'Foto tidak ikut dipulihkan dari draft. Ambil ulang bila perlu.';
    }

    if (
        savedItems.some((item) =>
            (item.defects ?? []).some((defect) => Number(defect.qty) > 0),
        )
    ) {
        step.value = 2;
    }
}

function restoreDraft(draft) {
    const session = draft.session ?? {};
    const draftDate = session.inspected_date;

    if (draft.saved_at) {
        draftSavedAt.value = new Date(draft.saved_at).toLocaleTimeString(
            'id-ID',
            { hour: '2-digit', minute: '2-digit' },
        );
    }

    form.inspected_date = props.today;
    form.checking_time = session.checking_time ?? '';
    form.cell_id = session.cell_id ?? '';
    form.purchase_order_id = session.purchase_order_id ?? '';
    form.note = session.note ?? '';

    if (draftDate && draftDate !== props.today) {
        draftNotice.value = `Draft dari tanggal ${formatSessionDate(draftDate)} dipulihkan untuk tanggal hari ini (${formatSessionDate(props.today)}). Tanggal, waktu, cell, area, dan PO sudah dimuat ulang — periksa kembali sebelum menyimpan.`;
    }

    if (!session.area_id) {
        applyDraftItems(draft);

        return;
    }

    pendingDraft.value = draft;
    form.area_id = session.area_id;
}

function handleBeforeUnload(event) {
    if (completed.value || !hasDraftContent()) {
        return;
    }

    event.preventDefault();
    event.returnValue = '';

    return '';
}

function isDraftSession(draft) {
    const session = draft?.session ?? {};

    return Boolean(
        session.checking_time ||
            session.cell_id ||
            session.area_id ||
            session.purchase_order_id ||
            String(session.note ?? '').trim(),
    );
}

watch(
    () => [
        form.inspected_date,
        form.checking_time,
        form.cell_id,
        form.area_id,
        form.purchase_order_id,
        form.note,
        form.items,
    ],
    scheduleDraftSave,
    { deep: true },
);

window.addEventListener('beforeunload', handleBeforeUnload);

stopBeforeGuard = router.on('before', (event) => {
    if (
        completed.value ||
        submitting.value ||
        form.processing ||
        !hasDraftContent()
    ) {
        return;
    }

    if (window.confirm('Ada isian yang belum disimpan. Tinggalkan halaman ini?')) {
        return;
    }

    event.preventDefault?.();

    return false;
});

const savedDraft = readDraft();

if (savedDraft && isDraftSession(savedDraft)) {
    const savedAt = savedDraft.saved_at
        ? new Date(savedDraft.saved_at).toLocaleString('id-ID')
        : 'sesi sebelumnya';
    const savedDate = savedDraft.session?.inspected_date;
    const dateLabel =
        savedDate && savedDate !== props.today
            ? ` tanggal ${formatSessionDate(savedDate)}`
            : '';

    if (
        window.confirm(
            `Lanjutkan draft ${props.model.name}${dateLabel} yang tersimpan ${savedAt}? Isian akan dicatat untuk tanggal hari ini. Pilih Batal untuk membuang draft.`,
        )
    ) {
        restoreDraft(savedDraft);
    } else {
        clearDraft();
    }
}

async function nextStep() {
    clientError.value = '';

    if (step.value === 1) {
        if (!sessionReady.value) {
            clientError.value = 'Lengkapi tanggal, waktu, cell, area, dan PO.';

            return;
        }

        if (isDoneCombo.value || (await checkSession())) {
            clientError.value =
                'Sesi ini sudah diinput untuk tanggal, waktu, cell, dan area yang sama.';

            return;
        }

        if (processes.value.length === 0) {
            clientError.value = 'Belum ada proses untuk area ini.';

            return;
        }
    }

    if (step.value === 2) {
        const overflow = processes.value.findIndex((_, index) =>
            processOverflow(index),
        );

        if (overflow >= 0) {
            clientError.value = `Jumlah defect proses ${processes.value[overflow].name} melebihi qty check.`;
            scrollToProcess(overflow);

            return;
        }

        const incomplete = processes.value.findIndex(
            (_, index) => detailIncomplete(index),
        );

        if (incomplete >= 0) {
            expanded.value[incomplete] = true;
            clientError.value = `Lengkapi Action Plan dan Root Cause untuk proses ${processes.value[incomplete].name}.`;
            scrollToProcess(incomplete);

            return;
        }
    }

    step.value += 1;
    window.scrollTo({ top: 0, behavior: 'smooth' });
}

function previousStep() {
    clientError.value = '';
    complianceError.value = '';
    step.value -= 1;
    window.scrollTo({ top: 0, behavior: 'smooth' });
}

function goBack() {
    if (form.processing || submitting.value) {
        return;
    }

    if (step.value > 1) {
        previousStep();

        return;
    }

    router.visit(route('rqc.index'));
}

function submit() {
    clientError.value = '';

    if (processes.value.some((_, index) => processOverflow(index))) {
        clientError.value = 'Ada proses dengan defect melebihi qty check.';

        return;
    }

    const incomplete = processes.value.findIndex(
        (_, index) => detailIncomplete(index),
    );

    if (incomplete >= 0) {
        expanded.value[incomplete] = true;
        clientError.value = `Lengkapi Action Plan dan Root Cause untuk proses ${processes.value[incomplete].name}.`;
        scrollToProcess(incomplete);

        return;
    }

    if (!compliance.value) {
        complianceError.value =
            'Centang pernyataan kepatuhan sebelum menyimpan sesi.';

        return;
    }

    complianceError.value = '';
    saveDraft();
    submitting.value = true;

    form.post(route('rqc.input.store', props.model.id), {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => {
            completed.value = true;
            clearDraft();
        },
        onError: (errors) => {
            clientError.value = 'Periksa kembali isian yang ditandai merah.';

            const sessionKeys = [
                'inspected_date',
                'checking_time',
                'cell_id',
                'area_id',
                'purchase_order_id',
                'note',
            ];

            step.value = sessionKeys.some((key) => errors[key]) ? 1 : 2;
        },
        onFinish: () => {
            submitting.value = false;
        },
    });
}

onBeforeUnmount(() => {
    window.clearTimeout(sessionTimer);
    window.clearTimeout(draftTimer);
    window.removeEventListener('beforeunload', handleBeforeUnload);
    stopBeforeGuard?.();

    Object.values(previews.value).forEach((fields) => {
        Object.values(fields).forEach((url) => URL.revokeObjectURL(url));
    });
});
</script>

<template>
    <Head :title="`Input RQC — ${model.name}`" />

    <RovingLayout subtitle="Input RQC Inspection">
        <div class="space-y-4 pb-32">
            <section class="pt-1">
                <div class="flex items-start justify-between gap-3">
                    <div class="min-w-0">
                        <button
                            type="button"
                            class="-ml-1 inline-flex items-center gap-1 rounded-lg py-1 pr-2 text-sm font-medium text-slate-500 active:text-slate-800"
                            @click="goBack"
                        >
                            <svg
                                class="h-4 w-4"
                                fill="none"
                                viewBox="0 0 24 24"
                                stroke-width="2"
                                stroke="currentColor"
                            >
                                <path
                                    stroke-linecap="round"
                                    stroke-linejoin="round"
                                    d="M15.75 19.5L8.25 12l7.5-7.5"
                                />
                            </svg>
                            {{ backLabel }}
                        </button>
                        <h1
                            class="mt-2 truncate text-2xl font-extrabold leading-tight tracking-tight text-slate-900"
                        >
                            {{ model.name }}
                        </h1>
                    </div>

                    <span
                        v-if="step === 3"
                        class="mt-1 inline-flex shrink-0 items-center gap-1.5 rounded-full bg-emerald-50 px-2.5 py-1.5 text-[11px] font-semibold text-emerald-700 ring-1 ring-emerald-100"
                    >
                        <span class="h-1.5 w-1.5 rounded-full bg-emerald-500" />
                        Siap difinalisasi
                    </span>
                </div>
            </section>

            <section
                class="rounded-3xl bg-white p-4 shadow-sm ring-1 ring-slate-200/60"
            >
                <ol class="flex items-start">
                    <li
                        v-for="(label, index) in ['Sesi', 'Proses', 'Review']"
                        :key="label"
                        class="relative flex flex-1 flex-col items-center"
                    >
                        <span
                            v-if="index < 2"
                            class="absolute left-1/2 top-4 h-[2px] w-full"
                            :class="
                                step > index + 1
                                    ? 'bg-emerald-500'
                                    : 'bg-slate-200'
                            "
                        />
                        <span
                            class="relative z-10 flex h-9 w-9 items-center justify-center rounded-full text-sm font-bold ring-4 ring-white"
                            :class="
                                step > index + 1
                                    ? 'bg-emerald-500 text-white'
                                    : step === index + 1
                                      ? 'bg-blue-700 text-white'
                                      : 'bg-slate-100 text-slate-400'
                            "
                        >
                            <svg
                                v-if="step > index + 1"
                                class="h-4 w-4"
                                fill="none"
                                viewBox="0 0 24 24"
                                stroke-width="3"
                                stroke="currentColor"
                            >
                                <path
                                    stroke-linecap="round"
                                    stroke-linejoin="round"
                                    d="M4.5 12.75l6 6 9-13.5"
                                />
                            </svg>
                            <template v-else>{{ index + 1 }}</template>
                        </span>
                        <span
                            class="mt-2 whitespace-nowrap text-[11px]"
                            :class="
                                step === index + 1
                                    ? 'font-bold text-slate-900'
                                    : step > index + 1
                                      ? 'font-semibold text-slate-700'
                                      : 'font-medium text-slate-400'
                            "
                        >
                            {{ label }}
                        </span>
                    </li>
                </ol>

                <div
                    class="mt-4 flex items-center justify-between border-t border-slate-100 pt-3 text-[11px]"
                >
                    <span
                        class="flex items-center gap-1.5"
                        :class="
                            draftSavedAt ? 'font-medium text-slate-600' : 'text-slate-400'
                        "
                    >
                        <span
                            class="h-1.5 w-1.5 rounded-full"
                            :class="draftSavedAt ? 'bg-emerald-500' : 'bg-slate-300'"
                        />
                        Draft tersimpan otomatis
                    </span>
                    <span v-if="draftSavedAt" class="font-medium text-slate-400">
                        {{ draftSavedAt }} WIB
                    </span>
                </div>
            </section>

            <div
                v-if="draftNotice"
                class="rounded-2xl bg-amber-50 px-4 py-3 text-sm text-amber-800 ring-1 ring-amber-100"
            >
                {{ draftNotice }}
            </div>

            <div
                v-if="photoNotice"
                class="rounded-2xl bg-brand-50 px-4 py-3 text-sm text-brand-800 ring-1 ring-brand-100"
            >
                {{ photoNotice }}
            </div>

            <div
                v-if="clientError"
                class="rounded-2xl bg-red-50 px-4 py-3 text-sm font-medium text-red-700 ring-1 ring-red-100"
            >
                {{ clientError }}
            </div>

            <div
                v-if="errorList.length"
                class="rounded-2xl bg-red-50 px-4 py-3 text-sm text-red-700 ring-1 ring-red-100"
            >
                <p class="font-semibold">Periksa isian:</p>
                <ul class="mt-1 list-inside list-disc">
                    <li v-for="message in errorList" :key="message">
                        {{ message }}
                    </li>
                </ul>
            </div>

            <!-- Langkah 1: sesi -->
            <section v-if="step === 1" class="space-y-4">
                <div
                    class="space-y-5 rounded-3xl bg-white p-4 shadow-sm ring-1 ring-slate-200/60"
                >
                    <div>
                        <div class="flex items-center justify-between gap-2">
                            <label
                                for="rqc-date"
                                class="text-[11px] font-bold uppercase tracking-wide text-slate-600"
                            >
                                Tanggal Audit
                                <span class="text-red-500">*</span>
                            </label>
                            <button
                                v-if="form.inspected_date !== today"
                                type="button"
                                class="text-xs font-semibold text-brand-700 active:text-brand-800"
                                @click="setToday"
                            >
                                Hari Ini
                            </button>
                        </div>
                        <div class="relative mt-2">
                            <input
                                id="rqc-date"
                                ref="dateInput"
                                v-model="form.inspected_date"
                                type="date"
                                class="h-12 w-full rounded-xl border-slate-200 bg-white pl-3 pr-11 text-base font-medium text-slate-900 focus:border-brand-500 focus:ring-brand-500 [&::-webkit-calendar-picker-indicator]:hidden"
                            />
                            <button
                                type="button"
                                class="absolute right-2 top-1/2 flex h-8 w-8 -translate-y-1/2 items-center justify-center rounded-lg text-slate-400 active:bg-slate-100"
                                aria-label="Buka kalender"
                                @click="openDatePicker"
                            >
                                <svg
                                    class="h-5 w-5"
                                    fill="none"
                                    viewBox="0 0 24 24"
                                    stroke-width="1.7"
                                    stroke="currentColor"
                                >
                                    <path
                                        stroke-linecap="round"
                                        stroke-linejoin="round"
                                        d="M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 012.25-2.25h13.5A2.25 2.25 0 0121 7.5v11.25m-18 0A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75m-18 0v-7.5A2.25 2.25 0 015.25 9h13.5A2.25 2.25 0 0121 11.25v7.5"
                                    />
                                </svg>
                            </button>
                        </div>
                        <p
                            v-if="form.inspected_date && form.inspected_date !== today"
                            class="mt-1.5 text-xs text-amber-600"
                        >
                            Sesi akan dicatat untuk
                            {{ formatSessionDate(form.inspected_date) }}, bukan
                            hari ini.
                        </p>
                        <p
                            v-if="form.errors.inspected_date"
                            class="mt-1.5 text-xs font-medium text-red-600"
                        >
                            {{ form.errors.inspected_date }}
                        </p>
                    </div>

                    <div>
                        <span
                            class="text-[11px] font-bold uppercase tracking-wide text-slate-600"
                        >
                            Checking Time
                            <span class="text-red-500">*</span>
                        </span>
                        <div
                            class="mt-2 grid grid-cols-2 gap-2 rounded-2xl bg-slate-100/80 p-1.5"
                        >
                            <button
                                v-for="(label, key) in checkingTimes"
                                :key="key"
                                type="button"
                                class="flex h-12 items-center justify-center gap-2 rounded-xl border text-sm font-semibold transition"
                                :class="
                                    form.checking_time === key
                                        ? 'border-brand-300 bg-white text-brand-700 shadow-sm'
                                        : 'border-transparent text-slate-500'
                                "
                                @click="form.checking_time = key"
                            >
                                <svg
                                    v-if="key === 'MORNING'"
                                    class="h-4 w-4 text-amber-500"
                                    fill="none"
                                    viewBox="0 0 24 24"
                                    stroke-width="1.7"
                                    stroke="currentColor"
                                >
                                    <path
                                        stroke-linecap="round"
                                        stroke-linejoin="round"
                                        d="M12 3v2.25m6.364.386l-1.591 1.591M21 12h-2.25m-.386 6.364l-1.591-1.591M12 18.75V21m-4.773-4.227l-1.591 1.591M5.25 12H3m4.227-4.773L5.636 5.636M15.75 12a3.75 3.75 0 11-7.5 0 3.75 3.75 0 017.5 0z"
                                    />
                                </svg>
                                <svg
                                    v-else
                                    class="h-4 w-4 text-indigo-500"
                                    fill="none"
                                    viewBox="0 0 24 24"
                                    stroke-width="1.7"
                                    stroke="currentColor"
                                >
                                    <path
                                        stroke-linecap="round"
                                        stroke-linejoin="round"
                                        d="M21.752 15.002A9.718 9.718 0 0118 15.75c-5.385 0-9.75-4.365-9.75-9.75 0-1.33.266-2.597.748-3.752A9.753 9.753 0 003 11.25C3 16.635 7.365 21 12.75 21a9.753 9.753 0 009.002-5.998z"
                                    />
                                </svg>
                                {{ label }}
                            </button>
                        </div>
                        <p
                            v-if="form.errors.checking_time"
                            class="mt-1.5 text-xs font-medium text-red-600"
                        >
                            {{ form.errors.checking_time }}
                        </p>
                    </div>

                    <div>
                        <label
                            for="rqc-cell"
                            class="text-[11px] font-bold uppercase tracking-wide text-slate-600"
                        >
                            Cell Produksi
                            <span class="text-red-500">*</span>
                        </label>
                        <div class="relative mt-2">
                            <select
                                id="rqc-cell"
                                v-model="form.cell_id"
                                class="h-12 w-full appearance-none rounded-xl border-slate-200 bg-white pl-3 pr-10 text-base font-medium text-slate-900 focus:border-brand-500 focus:ring-brand-500"
                            >
                                <option value="">Pilih cell</option>
                                <option
                                    v-for="option in cellOptions"
                                    :key="option.value"
                                    :value="option.value"
                                >
                                    {{ option.label }}
                                </option>
                            </select>
                            <svg
                                class="pointer-events-none absolute right-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400"
                                fill="none"
                                viewBox="0 0 24 24"
                                stroke-width="1.8"
                                stroke="currentColor"
                            >
                                <path
                                    stroke-linecap="round"
                                    stroke-linejoin="round"
                                    d="M19.5 8.25l-7.5 7.5-7.5-7.5"
                                />
                            </svg>
                        </div>
                        <p
                            v-if="form.errors.cell_id"
                            class="mt-1.5 text-xs font-medium text-red-600"
                        >
                            {{ form.errors.cell_id }}
                        </p>
                    </div>

                    <div>
                        <label
                            for="rqc-area"
                            class="text-[11px] font-bold uppercase tracking-wide text-slate-600"
                        >
                            Area Kerja
                            <span class="text-red-500">*</span>
                        </label>
                        <div class="relative mt-2">
                            <select
                                id="rqc-area"
                                v-model="form.area_id"
                                class="h-12 w-full appearance-none rounded-xl border-slate-200 bg-white pl-3 pr-10 text-base font-medium text-slate-900 focus:border-brand-500 focus:ring-brand-500"
                            >
                                <option value="">Pilih area</option>
                                <option
                                    v-for="area in areas"
                                    :key="area.id"
                                    :value="area.id"
                                >
                                    {{ area.name }}
                                </option>
                            </select>
                            <svg
                                class="pointer-events-none absolute right-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400"
                                fill="none"
                                viewBox="0 0 24 24"
                                stroke-width="1.8"
                                stroke="currentColor"
                            >
                                <path
                                    stroke-linecap="round"
                                    stroke-linejoin="round"
                                    d="M19.5 8.25l-7.5 7.5-7.5-7.5"
                                />
                            </svg>
                        </div>
                        <p
                            class="mt-1.5 flex items-start gap-1.5 text-xs leading-relaxed text-slate-500"
                        >
                            <svg
                                class="mt-0.5 h-3.5 w-3.5 shrink-0 text-brand-500"
                                fill="none"
                                viewBox="0 0 24 24"
                                stroke-width="1.7"
                                stroke="currentColor"
                            >
                                <path
                                    stroke-linecap="round"
                                    stroke-linejoin="round"
                                    d="M11.25 11.25l.041-.02a.75.75 0 011.063.852l-.708 2.836a.75.75 0 001.063.853l.041-.021M21 12a9 9 0 11-18 0 9 9 0 0118 0zm-9-3.75h.008v.008H12V8.25z"
                                />
                            </svg>
                            Hanya area yang punya setup untuk model ini.
                        </p>
                        <p
                            v-if="form.errors.area_id"
                            class="mt-1.5 text-xs font-medium text-red-600"
                        >
                            {{ form.errors.area_id }}
                        </p>
                    </div>

                    <div>
                        <label
                            for="rqc-po"
                            class="text-[11px] font-bold uppercase tracking-wide text-slate-600"
                        >
                            Nomor PO (Production Order)
                            <span class="text-red-500">*</span>
                        </label>
                        <div class="relative mt-2">
                            <select
                                id="rqc-po"
                                v-model="form.purchase_order_id"
                                class="h-12 w-full appearance-none rounded-xl border-slate-200 bg-white pl-3 pr-10 text-base font-medium text-slate-900 focus:border-brand-500 focus:ring-brand-500"
                            >
                                <option value="">Pilih PO</option>
                                <option
                                    v-for="option in poOptions"
                                    :key="option.value"
                                    :value="option.value"
                                >
                                    {{ option.label }}
                                </option>
                            </select>
                            <svg
                                class="pointer-events-none absolute right-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400"
                                fill="none"
                                viewBox="0 0 24 24"
                                stroke-width="1.8"
                                stroke="currentColor"
                            >
                                <path
                                    stroke-linecap="round"
                                    stroke-linejoin="round"
                                    d="M19.5 8.25l-7.5 7.5-7.5-7.5"
                                />
                            </svg>
                        </div>
                        <p
                            v-if="form.errors.purchase_order_id"
                            class="mt-1.5 text-xs font-medium text-red-600"
                        >
                            {{ form.errors.purchase_order_id }}
                        </p>
                    </div>

                    <div
                        v-if="selectedPo"
                        class="flex items-center justify-between gap-3 rounded-xl bg-slate-50 px-3 py-3"
                    >
                        <div class="min-w-0">
                            <p
                                class="text-[10px] font-semibold uppercase tracking-wide text-slate-500"
                            >
                                Qty Check
                            </p>
                            <p class="mt-0.5 truncate text-[11px] text-slate-500">
                                Sampel acak per proses
                            </p>
                        </div>
                        <span
                            class="shrink-0 rounded-lg bg-emerald-50 px-3 py-1.5 text-sm font-bold text-emerald-700 ring-1 ring-emerald-100"
                        >
                            {{ sampleHint }}
                        </span>
                    </div>

                    <p
                        v-if="selectedPo && processes.length"
                        class="text-[11px] leading-relaxed text-slate-500"
                    >
                        {{ processes.length }} proses ·
                        <span class="font-semibold text-slate-700">
                            total {{ totalSample }} pcs
                        </span>
                        per sesi
                    </p>

                    <p
                        v-if="selectedPo?.article"
                        class="text-[11px] leading-relaxed text-slate-500"
                    >
                        <span class="font-semibold text-slate-600">
                            Art: {{ selectedPo.article }}
                        </span>
                    </p>

                    <div>
                        <div class="flex items-center justify-between gap-2">
                            <label
                                for="rqc-note"
                                class="text-[11px] font-bold uppercase tracking-wide text-slate-600"
                            >
                                Catatan
                                <span class="font-medium normal-case text-slate-400">
                                    (opsional)
                                </span>
                            </label>
                            <span
                                class="text-[11px]"
                                :class="
                                    noteLength >= 200
                                        ? 'font-semibold text-amber-600'
                                        : 'text-slate-400'
                                "
                            >
                                {{ noteLength }}/200
                            </span>
                        </div>
                        <textarea
                            id="rqc-note"
                            v-model="form.note"
                            rows="3"
                            maxlength="200"
                            placeholder="Tuliskan kendala material, mesin, atau pergantian personil…"
                            class="mt-2 w-full rounded-xl border-slate-200 text-sm leading-relaxed text-slate-800 placeholder:text-slate-400 focus:border-brand-500 focus:ring-brand-500"
                        />
                    </div>
                </div>

                <p
                    v-if="sessionExists || isDoneCombo"
                    class="flex items-start gap-2 rounded-2xl bg-amber-50 px-4 py-3 text-sm font-medium text-amber-800 ring-1 ring-amber-100"
                >
                    <svg
                        class="mt-0.5 h-4 w-4 shrink-0"
                        fill="none"
                        viewBox="0 0 24 24"
                        stroke-width="1.8"
                        stroke="currentColor"
                    >
                        <path
                            stroke-linecap="round"
                            stroke-linejoin="round"
                            d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126zM12 15.75h.007v.008H12v-.008z"
                        />
                    </svg>
                    {{
                        sessionMessage ||
                        'Sesi ini sudah diinput untuk tanggal, waktu, cell, dan area yang sama.'
                    }}
                </p>

                <p
                    v-if="loadingSetup"
                    class="flex items-center justify-center gap-2 text-center text-sm text-slate-500"
                >
                    <span
                        class="h-4 w-4 animate-spin rounded-full border-2 border-slate-300 border-t-brand-600"
                    />
                    Memuat parameter CTQ…
                </p>

            </section>

            <!-- Langkah 2: proses & defect -->
            <section v-if="step === 2" class="space-y-3">
                <div
                    class="flex items-center justify-between rounded-2xl bg-white px-4 py-2.5 text-xs shadow-sm ring-1 ring-slate-200/60"
                >
                    <span class="font-medium text-slate-500">
                        {{ processes.length }} parameter CTQ
                    </span>
                    <span
                        class="font-bold"
                        :class="
                            totalDefect > 0 ? 'text-red-600' : 'text-emerald-600'
                        "
                    >
                        {{ totalDefect }} defect tercatat
                    </span>
                </div>

                <article
                    v-for="(process, index) in processes"
                    :id="`rqc-process-${index}`"
                    :key="process.id"
                    class="rounded-3xl bg-white p-4 shadow-sm ring-1 ring-slate-200/60"
                >
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <div class="flex flex-wrap items-center gap-1.5">
                                <span
                                    class="text-[10px] font-bold uppercase tracking-wider text-slate-400"
                                >
                                    {{ process.ctq_type ?? 'CTQ' }}
                                </span>
                            </div>
                            <h2
                                class="mt-1.5 text-lg font-bold leading-tight text-slate-900"
                            >
                                {{ process.name }}
                                <span
                                    v-if="process.is_usp"
                                    class="inline-flex -translate-y-px items-center rounded-full bg-red-100 px-2 py-0.5 align-middle text-[10px] font-semibold uppercase tracking-wide text-red-700"
                                >
                                    USP
                                </span>
                            </h2>
                        </div>
                        <span
                            class="inline-flex shrink-0 items-center gap-1 rounded-full px-2.5 py-1 text-xs font-bold"
                            :class="
                                processTotal(index) > 0
                                    ? 'bg-red-50 text-red-600'
                                    : 'bg-emerald-50 text-emerald-700'
                            "
                        >
                            <svg
                                v-if="processTotal(index) === 0"
                                class="h-3.5 w-3.5"
                                fill="none"
                                viewBox="0 0 24 24"
                                stroke-width="2.4"
                                stroke="currentColor"
                            >
                                <path
                                    stroke-linecap="round"
                                    stroke-linejoin="round"
                                    d="M4.5 12.75l6 6 9-13.5"
                                />
                            </svg>
                            {{ processTotal(index) }} Defect
                        </span>
                    </div>

                    <div class="mt-3 space-y-2">
                        <div
                            v-for="(defect, defectIndex) in process.defects"
                            :key="defect.id"
                            class="flex items-center justify-between gap-3 rounded-2xl border border-slate-200 bg-white px-3 py-2.5"
                        >
                            <div class="min-w-0">
                                <p
                                    class="truncate text-[11px] font-bold uppercase tracking-wide text-slate-700"
                                >
                                    {{ defect.name }}
                                </p>
                                <p class="mt-0.5 text-[11px] text-slate-400">
                                    Catat jumlah temuan
                                </p>
                            </div>
                            <div class="flex shrink-0 items-center gap-1.5">
                                <button
                                    type="button"
                                    class="flex h-9 w-9 items-center justify-center rounded-lg border border-slate-200 bg-slate-50 text-base font-semibold text-slate-600 disabled:opacity-40"
                                    :disabled="
                                        Number(
                                            form.items[index].defects[defectIndex]
                                                .qty,
                                        ) === 0
                                    "
                                    :aria-label="`Kurangi ${defect.name}`"
                                    @click="adjust(index, defectIndex, -1)"
                                >
                                    −
                                </button>
                                <input
                                    v-model.number="
                                        form.items[index].defects[defectIndex].qty
                                    "
                                    type="number"
                                    inputmode="numeric"
                                    min="0"
                                    max="1000"
                                    class="h-9 w-12 rounded-lg border-slate-200 bg-white text-center text-sm font-bold text-slate-900 focus:border-brand-500 focus:ring-brand-500"
                                    @input="maybeExpand(index)"
                                />
                                <button
                                    type="button"
                                    class="flex h-9 w-9 items-center justify-center rounded-lg border border-slate-200 bg-white text-base font-semibold text-slate-700 active:bg-slate-50"
                                    :aria-label="`Tambah ${defect.name}`"
                                    @click="adjust(index, defectIndex, 1)"
                                >
                                    +
                                </button>
                            </div>
                        </div>
                        <p
                            v-if="!process.defects.length"
                            class="text-xs text-slate-400"
                        >
                            Belum ada defect pada setup proses ini.
                        </p>
                    </div>

                    <div
                        class="mt-3 flex items-start gap-2 rounded-2xl px-3 py-2.5 ring-1"
                        :class="
                            processTotal(index) > 0 || processOverflow(index)
                                ? 'bg-amber-50 ring-amber-100'
                                : 'bg-slate-50 ring-slate-100'
                        "
                    >
                        <svg
                            class="mt-0.5 h-4 w-4 shrink-0"
                            :class="
                                processTotal(index) > 0
                                    ? 'text-amber-600'
                                    : 'text-slate-400'
                            "
                            fill="none"
                            viewBox="0 0 24 24"
                            stroke-width="1.7"
                            stroke="currentColor"
                        >
                            <path
                                stroke-linecap="round"
                                stroke-linejoin="round"
                                d="M11.25 11.25l.041-.02a.75.75 0 011.063.852l-.708 2.836a.75.75 0 001.063.853l.041-.021M21 12a9 9 0 11-18 0 9 9 0 0118 0zm-9-3.75h.008v.008H12V8.25z"
                            />
                        </svg>
                        <div class="min-w-0">
                            <p
                                class="text-xs font-bold"
                                :class="
                                    processTotal(index) > 0
                                        ? 'text-amber-800'
                                        : 'text-slate-600'
                                "
                            >
                                Defect Rate: {{ processRatePercent(index) }}%
                            </p>
                            <p
                                class="mt-0.5 text-[11px]"
                                :class="
                                    processTotal(index) > 0
                                        ? 'text-amber-700'
                                        : 'text-slate-500'
                                "
                            >
                                Batas defect harian area
                                {{ formatPercentValue(thresholdPercent) }} · Qty
                                check {{ process.qty_check }}
                            </p>
                        </div>
                    </div>

                    <p
                        v-if="processOverflow(index)"
                        class="mt-1.5 text-xs font-semibold text-red-600"
                    >
                        Jumlah defect melebihi qty check.
                    </p>

                    <button
                        v-if="processTotal(index) > 0"
                        type="button"
                        class="mt-3 flex w-full items-center justify-between border-t border-slate-100 pt-3"
                        @click="toggle(index)"
                    >
                        <span
                            class="flex items-center gap-1.5 text-sm font-semibold text-slate-800"
                        >
                            <svg
                                class="h-4 w-4 text-slate-400"
                                fill="none"
                                viewBox="0 0 24 24"
                                stroke-width="1.7"
                                stroke="currentColor"
                            >
                                <path
                                    stroke-linecap="round"
                                    stroke-linejoin="round"
                                    d="M9 12h3.75M9 15h3.75M9 18h3.75m3 .75H18a2.25 2.25 0 002.25-2.25V6.108c0-1.135-.845-2.098-1.976-2.192a48.424 48.424 0 00-1.123-.08m-5.801 0c-.065.21-.1.433-.1.664 0 .414.336.75.75.75h4.5a.75.75 0 00.75-.75 2.25 2.25 0 00-.1-.664m-5.8 0A2.251 2.251 0 0113.5 2.25H15c1.012 0 1.867.668 2.15 1.586m-4.65 2.164h3.75a1.5 1.5 0 011.5 1.5v8.25a1.5 1.5 0 01-1.5 1.5H6.75a1.5 1.5 0 01-1.5-1.5V9.75a1.5 1.5 0 011.5-1.5z"
                                />
                            </svg>
                            Detail Temuan Defect
                        </span>
                        <span class="flex items-center gap-2">
                            <span
                                class="rounded-full bg-brand-50 px-2 py-0.5 text-[10px] font-bold uppercase tracking-wide text-brand-700"
                            >
                                Wajib Diisi
                            </span>
                            <svg
                                class="h-4 w-4 text-slate-400 transition"
                                :class="expanded[index] ? 'rotate-180' : ''"
                                fill="none"
                                viewBox="0 0 24 24"
                                stroke-width="1.8"
                                stroke="currentColor"
                            >
                                <path
                                    stroke-linecap="round"
                                    stroke-linejoin="round"
                                    d="M19.5 8.25l-7.5 7.5-7.5-7.5"
                                />
                            </svg>
                        </span>
                    </button>

                    <div
                        v-if="processTotal(index) > 0 && expanded[index]"
                        class="mt-3 space-y-4"
                    >
                        <p
                            v-if="detailIncomplete(index)"
                            class="rounded-xl bg-amber-50 px-3 py-2 text-[11px] font-medium text-amber-700 ring-1 ring-amber-100"
                        >
                            Action Plan dan Root Cause wajib diisi untuk temuan
                            defect.
                        </p>

                        <div>
                            <div class="flex items-center justify-between">
                                <span
                                    class="text-[11px] font-bold uppercase tracking-wide text-slate-600"
                                >
                                    Foto Bukti Defect
                                </span>
                                <span
                                    v-if="previews[index]?.photo"
                                    class="inline-flex items-center gap-1 text-[10px] font-semibold text-emerald-600"
                                >
                                    <svg
                                        class="h-3 w-3"
                                        fill="none"
                                        viewBox="0 0 24 24"
                                        stroke-width="2.4"
                                        stroke="currentColor"
                                    >
                                        <path
                                            stroke-linecap="round"
                                            stroke-linejoin="round"
                                            d="M4.5 12.75l6 6 9-13.5"
                                        />
                                    </svg>
                                    Terlampir
                                </span>
                            </div>

                            <div
                                v-if="previews[index]?.photo"
                                class="mt-2 overflow-hidden rounded-2xl bg-white ring-1 ring-slate-200"
                            >
                                <div class="relative h-44 w-full bg-slate-900">
                                    <img
                                        :src="previews[index].photo"
                                        alt="Foto bukti defect"
                                        class="h-full w-full object-cover"
                                    />
                                    <span
                                        class="absolute left-3 top-3 rounded-md bg-red-600/95 px-2 py-1 text-[10px] font-bold uppercase tracking-wide text-white shadow-sm"
                                    >
                                        {{ firstDefectLabel(index) }}
                                    </span>
                                    <span
                                        class="absolute bottom-3 right-3 rounded-md bg-black/60 px-2 py-1 text-[10px] font-medium text-white backdrop-blur"
                                    >
                                        {{ photoMetaLabel(index, 'photo') }}
                                    </span>
                                </div>
                                <div
                                    class="flex items-center justify-between gap-3 px-3 py-2.5"
                                >
                                    <div class="min-w-0">
                                        <p
                                            class="truncate text-xs font-semibold text-slate-700"
                                        >
                                            {{ photoName(index, 'photo') }}
                                        </p>
                                        <p class="text-[10px] text-slate-400">
                                            {{ photoMetaLabel(index, 'photo') }}
                                        </p>
                                    </div>
                                    <div class="flex shrink-0 items-center gap-1.5">
                                        <label
                                            class="cursor-pointer rounded-lg bg-slate-100 px-2.5 py-1.5 text-[11px] font-semibold text-slate-700 active:bg-slate-200"
                                        >
                                            <input
                                                type="file"
                                                accept="image/*"
                                                capture="environment"
                                                class="hidden"
                                                @change="
                                                    onPhoto($event, index, 'photo')
                                                "
                                            />
                                            Ganti Foto
                                        </label>
                                        <button
                                            type="button"
                                            class="rounded-lg px-1.5 py-1.5 text-[11px] font-semibold text-red-500 active:bg-red-50"
                                            @click="removePhoto(index, 'photo')"
                                        >
                                            Hapus
                                        </button>
                                    </div>
                                </div>
                            </div>

                            <label
                                v-else
                                class="mt-2 flex h-28 cursor-pointer flex-col items-center justify-center gap-1.5 rounded-2xl border border-dashed border-slate-300 bg-slate-50/60 text-slate-500 active:bg-slate-100"
                            >
                                <input
                                    type="file"
                                    accept="image/*"
                                    capture="environment"
                                    class="hidden"
                                    @change="onPhoto($event, index, 'photo')"
                                />
                                <svg
                                    class="h-6 w-6 text-slate-400"
                                    fill="none"
                                    viewBox="0 0 24 24"
                                    stroke-width="1.6"
                                    stroke="currentColor"
                                >
                                    <path
                                        stroke-linecap="round"
                                        stroke-linejoin="round"
                                        d="M6.827 6.175A2.31 2.31 0 015.186 7.23c-.38.054-.757.112-1.134.175C2.999 7.58 2.25 8.507 2.25 9.574V18a2.25 2.25 0 002.25 2.25h15A2.25 2.25 0 0021.75 18V9.574c0-1.067-.75-1.994-1.802-2.169a47.865 47.865 0 00-1.134-.175 2.31 2.31 0 01-1.64-1.055l-.822-1.316a2.192 2.192 0 00-1.736-1.039 48.774 48.774 0 00-5.232 0 2.192 2.192 0 00-1.736 1.039l-.821 1.316z"
                                    />
                                    <path
                                        stroke-linecap="round"
                                        stroke-linejoin="round"
                                        d="M16.5 12.75a4.5 4.5 0 11-9 0 4.5 4.5 0 019 0z"
                                    />
                                </svg>
                                <span class="text-xs font-semibold">
                                    Ambil / pilih foto defect
                                </span>
                                <span class="text-[10px] text-slate-400">
                                    JPG/PNG · otomatis dikompres
                                </span>
                            </label>
                        </div>

                        <div>
                            <label
                                :for="`rqc-action-plan-${index}`"
                                class="text-[11px] font-bold uppercase tracking-wide text-slate-600"
                            >
                                Action Plan
                                <span class="text-red-500">*</span>
                            </label>
                            <textarea
                                :id="`rqc-action-plan-${index}`"
                                v-model="form.items[index].action_plan"
                                rows="3"
                                placeholder="Tuliskan tindakan perbaikan yang dilakukan…"
                                class="mt-2 w-full rounded-xl border-slate-200 text-sm leading-relaxed text-slate-800 placeholder:text-slate-400 focus:border-brand-500 focus:ring-brand-500"
                            />
                        </div>

                        <div>
                            <div class="flex items-center justify-between">
                                <span
                                    class="text-[11px] font-bold uppercase tracking-wide text-slate-600"
                                >
                                    Dokumentasi Action Plan
                                    <span
                                        class="font-medium normal-case text-slate-400"
                                    >
                                        (opsional)
                                    </span>
                                </span>
                                <span
                                    v-if="previews[index]?.photo_action_plan"
                                    class="inline-flex items-center gap-1 text-[10px] font-semibold text-emerald-600"
                                >
                                    <svg
                                        class="h-3 w-3"
                                        fill="none"
                                        viewBox="0 0 24 24"
                                        stroke-width="2.4"
                                        stroke="currentColor"
                                    >
                                        <path
                                            stroke-linecap="round"
                                            stroke-linejoin="round"
                                            d="M4.5 12.75l6 6 9-13.5"
                                        />
                                    </svg>
                                    Terlampir
                                </span>
                            </div>

                            <div
                                v-if="previews[index]?.photo_action_plan"
                                class="mt-2 overflow-hidden rounded-2xl bg-white ring-1 ring-slate-200"
                            >
                                <div class="relative h-36 w-full bg-slate-900">
                                    <img
                                        :src="previews[index].photo_action_plan"
                                        alt="Dokumentasi action plan"
                                        class="h-full w-full object-cover"
                                    />
                                    <span
                                        class="absolute bottom-3 right-3 rounded-md bg-black/60 px-2 py-1 text-[10px] font-medium text-white backdrop-blur"
                                    >
                                        {{
                                            photoMetaLabel(
                                                index,
                                                'photo_action_plan',
                                            )
                                        }}
                                    </span>
                                </div>
                                <div
                                    class="flex items-center justify-between gap-3 px-3 py-2.5"
                                >
                                    <div class="min-w-0">
                                        <p
                                            class="truncate text-xs font-semibold text-slate-700"
                                        >
                                            {{
                                                photoName(
                                                    index,
                                                    'photo_action_plan',
                                                )
                                            }}
                                        </p>
                                        <p class="text-[10px] text-slate-400">
                                            {{
                                                photoMetaLabel(
                                                    index,
                                                    'photo_action_plan',
                                                )
                                            }}
                                        </p>
                                    </div>
                                    <div class="flex shrink-0 items-center gap-1.5">
                                        <label
                                            class="cursor-pointer rounded-lg bg-slate-100 px-2.5 py-1.5 text-[11px] font-semibold text-slate-700 active:bg-slate-200"
                                        >
                                            <input
                                                type="file"
                                                accept="image/*"
                                                class="hidden"
                                                @change="
                                                    onPhoto(
                                                        $event,
                                                        index,
                                                        'photo_action_plan',
                                                    )
                                                "
                                            />
                                            Ganti Foto
                                        </label>
                                        <button
                                            type="button"
                                            class="rounded-lg px-1.5 py-1.5 text-[11px] font-semibold text-red-500 active:bg-red-50"
                                            @click="
                                                removePhoto(
                                                    index,
                                                    'photo_action_plan',
                                                )
                                            "
                                        >
                                            Hapus
                                        </button>
                                    </div>
                                </div>
                            </div>

                            <label
                                v-else
                                class="mt-2 flex h-20 cursor-pointer items-center justify-center gap-2 rounded-2xl border border-dashed border-slate-300 bg-slate-50/60 text-xs font-medium text-slate-500 active:bg-slate-100"
                            >
                                <input
                                    type="file"
                                    accept="image/*"
                                    class="hidden"
                                    @change="
                                        onPhoto(
                                            $event,
                                            index,
                                            'photo_action_plan',
                                        )
                                    "
                                />
                                <svg
                                    class="h-4 w-4 text-slate-400"
                                    fill="none"
                                    viewBox="0 0 24 24"
                                    stroke-width="1.8"
                                    stroke="currentColor"
                                >
                                    <path
                                        stroke-linecap="round"
                                        stroke-linejoin="round"
                                        d="M12 4.5v15m7.5-7.5h-15"
                                    />
                                </svg>
                                Tambah dokumentasi
                            </label>
                        </div>

                        <div>
                            <label
                                :for="`rqc-stop-line-${index}`"
                                class="text-[11px] font-bold uppercase tracking-wide text-slate-600"
                            >
                                Stop Line
                                <span class="font-medium normal-case text-slate-400">
                                    (durasi)
                                </span>
                            </label>
                            <div class="relative mt-2">
                                <input
                                    :id="`rqc-stop-line-${index}`"
                                    v-model="form.items[index].stop_line_duration"
                                    type="text"
                                    placeholder="mis. 10 menit"
                                    class="h-11 w-full rounded-xl border-slate-200 bg-white pr-10 text-sm text-slate-800 placeholder:text-slate-400 focus:border-brand-500 focus:ring-brand-500"
                                />
                                <svg
                                    class="pointer-events-none absolute right-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400"
                                    fill="none"
                                    viewBox="0 0 24 24"
                                    stroke-width="1.7"
                                    stroke="currentColor"
                                >
                                    <path
                                        stroke-linecap="round"
                                        stroke-linejoin="round"
                                        d="M12 6v6h4.5m4.5 0a9 9 0 11-18 0 9 9 0 0118 0z"
                                    />
                                </svg>
                            </div>
                        </div>

                        <div>
                            <label
                                :for="`rqc-root-cause-${index}`"
                                class="text-[11px] font-bold uppercase tracking-wide text-slate-600"
                            >
                                Root Cause
                                <span class="font-medium normal-case text-slate-400">
                                    (penyebab)
                                </span>
                                <span class="text-red-500">*</span>
                            </label>
                            <div class="relative mt-2">
                                <input
                                    :id="`rqc-root-cause-${index}`"
                                    v-model="form.items[index].root_cause"
                                    type="text"
                                    list="rqc-root-cause-options"
                                    placeholder="Pilih atau tulis penyebab…"
                                    class="h-11 w-full rounded-xl border-slate-200 bg-slate-50 pr-10 text-sm text-slate-800 placeholder:text-slate-400 focus:border-brand-500 focus:ring-brand-500"
                                />
                                <svg
                                    class="pointer-events-none absolute right-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400"
                                    fill="none"
                                    viewBox="0 0 24 24"
                                    stroke-width="1.8"
                                    stroke="currentColor"
                                >
                                    <path
                                        stroke-linecap="round"
                                        stroke-linejoin="round"
                                        d="M19.5 8.25l-7.5 7.5-7.5-7.5"
                                    />
                                </svg>
                            </div>
                        </div>

                        <div>
                            <label
                                :for="`rqc-corrective-${index}`"
                                class="text-[11px] font-bold uppercase tracking-wide text-slate-600"
                            >
                                Corrective
                                <span class="font-medium normal-case text-slate-400">
                                    (opsional)
                                </span>
                            </label>
                            <input
                                :id="`rqc-corrective-${index}`"
                                v-model="form.items[index].corrective"
                                type="text"
                                placeholder="Tindakan pencegahan berulang…"
                                class="mt-2 h-11 w-full rounded-xl border-slate-200 bg-white text-sm text-slate-800 placeholder:text-slate-400 focus:border-brand-500 focus:ring-brand-500"
                            />
                        </div>
                    </div>

                    <div
                        v-else-if="processTotal(index) === 0"
                        class="mt-3 flex items-center gap-2 rounded-2xl bg-emerald-50 px-3 py-2.5 text-xs font-medium text-emerald-700 ring-1 ring-emerald-100"
                    >
                        <svg
                            class="h-4 w-4 shrink-0"
                            fill="none"
                            viewBox="0 0 24 24"
                            stroke-width="2.4"
                            stroke="currentColor"
                        >
                            <path
                                stroke-linecap="round"
                                stroke-linejoin="round"
                                d="M4.5 12.75l6 6 9-13.5"
                            />
                        </svg>
                        Parameter lolos — tidak ada defect yang dicatat.
                    </div>
                </article>

            </section>

            <!-- Langkah 3: review -->
            <section v-if="step === 3" class="space-y-4">
                <div
                    class="rounded-3xl bg-white p-4 shadow-sm ring-1 ring-slate-200/60"
                >
                    <div class="flex items-center justify-between gap-3">
                        <p
                            class="flex items-center gap-2 text-xs font-bold uppercase tracking-wide text-slate-700"
                        >
                            <svg
                                class="h-4 w-4 text-slate-400"
                                fill="none"
                                viewBox="0 0 24 24"
                                stroke-width="1.7"
                                stroke="currentColor"
                            >
                                <path
                                    stroke-linecap="round"
                                    stroke-linejoin="round"
                                    d="M9 12h3.75M9 15h3.75M9 18h3.75m3 .75H18a2.25 2.25 0 002.25-2.25V6.108c0-1.135-.845-2.098-1.976-2.192a48.424 48.424 0 00-1.123-.08m-5.801 0c-.065.21-.1.433-.1.664 0 .414.336.75.75.75h4.5a.75.75 0 00.75-.75 2.25 2.25 0 00-.1-.664m-5.8 0A2.251 2.251 0 0113.5 2.25H15c1.012 0 1.867.668 2.15 1.586m-4.65 2.164h3.75a1.5 1.5 0 011.5 1.5v8.25a1.5 1.5 0 01-1.5 1.5H6.75a1.5 1.5 0 01-1.5-1.5V9.75a1.5 1.5 0 011.5-1.5z"
                                />
                            </svg>
                            Ringkasan Sesi Audit
                        </p>
                        <span
                            class="rounded-md bg-slate-100 px-2 py-0.5 text-[10px] font-bold uppercase tracking-wide text-slate-500"
                        >
                            RQC
                        </span>
                    </div>

                    <dl class="mt-3 grid grid-cols-2 gap-2.5">
                        <div class="rounded-xl bg-slate-50 px-3 py-2.5">
                            <dt
                                class="flex items-center gap-1 text-[10px] font-semibold uppercase tracking-wide text-slate-500"
                            >
                                <svg
                                    class="h-3 w-3"
                                    fill="none"
                                    viewBox="0 0 24 24"
                                    stroke-width="1.8"
                                    stroke="currentColor"
                                >
                                    <path
                                        stroke-linecap="round"
                                        stroke-linejoin="round"
                                        d="M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 012.25-2.25h13.5A2.25 2.25 0 0121 7.5v11.25m-18 0A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75m-18 0v-7.5A2.25 2.25 0 015.25 9h13.5A2.25 2.25 0 0121 11.25v7.5"
                                    />
                                </svg>
                                Tanggal Audit
                            </dt>
                            <dd class="mt-1 text-sm font-bold text-slate-900">
                                {{ formatReviewDate(form.inspected_date) }}
                            </dd>
                        </div>
                        <div class="rounded-xl bg-slate-50 px-3 py-2.5">
                            <dt
                                class="flex items-center gap-1 text-[10px] font-semibold uppercase tracking-wide text-slate-500"
                            >
                                <svg
                                    class="h-3 w-3"
                                    fill="none"
                                    viewBox="0 0 24 24"
                                    stroke-width="1.8"
                                    stroke="currentColor"
                                >
                                    <path
                                        stroke-linecap="round"
                                        stroke-linejoin="round"
                                        d="M12 6v6h4.5m4.5 0a9 9 0 11-18 0 9 9 0 0118 0z"
                                    />
                                </svg>
                                Checking Time
                            </dt>
                            <dd class="mt-1 text-sm font-bold text-slate-900">
                                {{ sessionLabel() }}
                            </dd>
                        </div>
                        <div class="rounded-xl bg-slate-50 px-3 py-2.5">
                            <dt
                                class="flex items-center gap-1 text-[10px] font-semibold uppercase tracking-wide text-slate-500"
                            >
                                <svg
                                    class="h-3 w-3"
                                    fill="none"
                                    viewBox="0 0 24 24"
                                    stroke-width="1.8"
                                    stroke="currentColor"
                                >
                                    <path
                                        stroke-linecap="round"
                                        stroke-linejoin="round"
                                        d="M3.75 21h16.5M4.5 3h15M5.25 3v18m13.5-18v18M9 6.75h1.5m-1.5 3h1.5m-1.5 3h1.5m3-6H15m-1.5 3H15m-1.5 3H15M9 21v-3.375c0-.621.504-1.125 1.125-1.125h3.75c.621 0 1.125.504 1.125 1.125V21"
                                    />
                                </svg>
                                Cell / Factory
                            </dt>
                            <dd class="mt-1 truncate text-sm font-bold text-slate-900">
                                {{ selectedCell?.name ?? '—' }}
                            </dd>
                            <dd class="truncate text-[10px] text-slate-500">
                                {{ selectedCell?.factory ?? '' }}
                            </dd>
                        </div>
                        <div class="rounded-xl bg-slate-50 px-3 py-2.5">
                            <dt
                                class="flex items-center gap-1 text-[10px] font-semibold uppercase tracking-wide text-slate-500"
                            >
                                <svg
                                    class="h-3 w-3"
                                    fill="none"
                                    viewBox="0 0 24 24"
                                    stroke-width="1.8"
                                    stroke="currentColor"
                                >
                                    <path
                                        stroke-linecap="round"
                                        stroke-linejoin="round"
                                        d="M2.25 21h19.5m-18-18v18m10.5-18v18m6-13.5V21M6.75 6.75h.75m-.75 3h.75m-.75 3h.75m3-6h.75m-.75 3h.75m-.75 3h.75M6.75 21v-3.375c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125V21M3 3h12m-4.5 0v3.75"
                                    />
                                </svg>
                                Area Produksi
                            </dt>
                            <dd class="mt-1 truncate text-sm font-bold text-slate-900">
                                {{ selectedArea?.name ?? '—' }}
                            </dd>
                        </div>
                    </dl>

                    <div class="mt-3 border-t border-slate-100 pt-3">
                        <p
                            class="text-[10px] font-semibold uppercase tracking-wide text-slate-400"
                        >
                            Purchase Order &amp; Art
                        </p>
                        <p
                            class="mt-1 flex flex-wrap items-center gap-x-1.5 gap-y-1 text-sm text-slate-700"
                        >
                            <svg
                                class="h-4 w-4 shrink-0 text-slate-400"
                                fill="none"
                                viewBox="0 0 24 24"
                                stroke-width="1.7"
                                stroke="currentColor"
                            >
                                <path
                                    stroke-linecap="round"
                                    stroke-linejoin="round"
                                    d="M9.568 3H5.25A2.25 2.25 0 003 5.25v4.318c0 .597.237 1.17.659 1.591l9.581 9.581c.699.699 1.78.872 2.607.33a18.095 18.095 0 005.223-5.223c.542-.827.369-1.908-.33-2.607L11.16 3.66A2.25 2.25 0 009.568 3z"
                                />
                                <path
                                    stroke-linecap="round"
                                    stroke-linejoin="round"
                                    d="M6 6h.008v.008H6V6z"
                                />
                            </svg>
                            <span class="font-bold">
                                PO: {{ selectedPo?.po_number ?? '—' }}
                            </span>
                            <span class="text-slate-300">•</span>
                            <span>Art: {{ selectedPo?.article ?? '—' }}</span>
                        </p>
                        <p
                            v-if="
                                Number(selectedPo?.qty_order) > 0 ||
                                selectedPo?.destination
                            "
                            class="mt-1 pl-5 text-[11px] text-slate-500"
                        >
                            <template v-if="Number(selectedPo?.qty_order) > 0">
                                Qty order
                                {{ formatNumber(selectedPo.qty_order) }} prs
                            </template>
                            <template
                                v-if="
                                    Number(selectedPo?.qty_order) > 0 &&
                                    selectedPo?.destination
                                "
                            >
                                <span class="text-slate-300"> · </span>
                            </template>
                            <template v-if="selectedPo?.destination">
                                {{ selectedPo.destination }}
                            </template>
                        </p>
                    </div>
                </div>

                <div
                    class="rounded-3xl bg-white p-4 shadow-sm ring-1 ring-slate-200/60"
                >
                    <div class="flex items-center justify-between gap-3">
                        <p
                            class="flex items-center gap-2 text-xs font-bold uppercase tracking-wide text-slate-700"
                        >
                            <svg
                                class="h-4 w-4 text-slate-400"
                                fill="none"
                                viewBox="0 0 24 24"
                                stroke-width="1.7"
                                stroke="currentColor"
                            >
                                <path
                                    stroke-linecap="round"
                                    stroke-linejoin="round"
                                    d="M8.25 6.75h12M8.25 12h12m-12 5.25h12M3.75 6.75h.007v.008H3.75V6.75zm.375 0a.375.375 0 11-.75 0 .375.375 0 01.75 0zM3.75 12h.007v.008H3.75V12zm.375 0a.375.375 0 11-.75 0 .375.375 0 01.75 0zm-.375 5.25h.007v.008H3.75v-.008zm.375 0a.375.375 0 11-.75 0 .375.375 0 01.75 0z"
                                />
                            </svg>
                            Daftar Parameter CTQ
                        </p>
                        <span class="text-[11px] font-semibold text-slate-400">
                            {{ processes.length }} Parameter
                        </span>
                    </div>

                    <ul class="mt-3 divide-y divide-slate-100">
                        <li
                            v-for="(process, index) in processes"
                            :key="process.id"
                            class="py-3 first:pt-0 last:pb-0"
                        >
                            <div class="flex items-start justify-between gap-3">
                                <div class="min-w-0">
                                    <p
                                        class="flex items-center gap-1.5 text-sm font-bold text-slate-900"
                                    >
                                        <span
                                            class="h-2 w-2 shrink-0 rounded-full"
                                            :class="
                                                processTotal(index) > 0
                                                    ? 'bg-amber-500'
                                                    : 'bg-emerald-500'
                                            "
                                        />
                                        <span class="truncate">
                                            {{ process.name }}
                                        </span>
                                    </p>
                                    <p class="mt-0.5 pl-3.5 text-[11px] text-slate-500">
                                        {{ process.ctq_type ?? 'CTQ' }} · Qty
                                        check {{ process.qty_check }}
                                    </p>
                                </div>
                                <span
                                    class="shrink-0 rounded-full px-2 py-1 text-[11px] font-bold"
                                    :class="
                                        processTotal(index) > 0
                                            ? 'bg-red-50 text-red-600'
                                            : 'bg-emerald-50 text-emerald-700'
                                    "
                                >
                                    {{ processTotal(index) }} /
                                    {{ process.qty_check }} Defect
                                </span>
                            </div>

                            <div
                                v-if="processTotal(index) > 0"
                                class="mt-2 rounded-xl bg-slate-50 p-2.5 ring-1 ring-slate-100"
                            >
                                <div class="flex items-start gap-2.5">
                                    <div
                                        v-if="previews[index]?.photo"
                                        class="h-16 w-16 shrink-0 overflow-hidden rounded-lg bg-slate-900"
                                    >
                                        <img
                                            :src="previews[index].photo"
                                            alt="Bukti defect"
                                            class="h-full w-full object-cover"
                                        />
                                    </div>
                                    <div
                                        v-else
                                        class="flex h-16 w-16 shrink-0 items-center justify-center rounded-lg bg-slate-200 text-slate-400"
                                    >
                                        <svg
                                            class="h-6 w-6"
                                            fill="none"
                                            viewBox="0 0 24 24"
                                            stroke-width="1.5"
                                            stroke="currentColor"
                                        >
                                            <path
                                                stroke-linecap="round"
                                                stroke-linejoin="round"
                                                d="M2.25 15.75l5.159-5.159a2.25 2.25 0 013.182 0l5.159 5.159m-1.5-1.5l1.409-1.409a2.25 2.25 0 013.182 0l2.909 2.909m-18 3.75h16.5a1.5 1.5 0 001.5-1.5V6a1.5 1.5 0 00-1.5-1.5H3.75A1.5 1.5 0 002.25 6v12a1.5 1.5 0 001.5 1.5zm10.5-11.25h.008v.008h-.008V8.25zm.375 0a.375.375 0 11-.75 0 .375.375 0 01.75 0z"
                                            />
                                        </svg>
                                    </div>
                                    <div class="min-w-0 flex-1">
                                        <p
                                            class="truncate text-xs font-semibold text-slate-800"
                                        >
                                            {{ defectSummary(index) }}
                                        </p>
                                        <p
                                            v-if="form.items[index].action_plan"
                                            class="mt-1 line-clamp-2 text-[11px] leading-snug text-slate-500"
                                        >
                                            <span class="font-semibold text-slate-600">
                                                Action:
                                            </span>
                                            {{ form.items[index].action_plan }}
                                        </p>
                                        <p
                                            v-else
                                            class="mt-1 text-[11px] font-medium text-amber-600"
                                        >
                                            Action plan belum diisi.
                                        </p>
                                        <div class="mt-1.5 flex flex-wrap gap-1">
                                            <span
                                                v-if="form.items[index].root_cause"
                                                class="max-w-full truncate rounded-md bg-white px-1.5 py-0.5 text-[10px] font-medium text-slate-600 ring-1 ring-slate-200"
                                            >
                                                Root: {{ form.items[index].root_cause }}
                                            </span>
                                            <span
                                                v-if="
                                                    form.items[index]
                                                        .stop_line_duration
                                                "
                                                class="rounded-md bg-white px-1.5 py-0.5 text-[10px] font-medium text-slate-600 ring-1 ring-slate-200"
                                            >
                                                Stop line:
                                                {{
                                                    form.items[index]
                                                        .stop_line_duration
                                                }}
                                            </span>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <p
                                v-else
                                class="mt-2 flex items-center gap-1.5 pl-3.5 text-[11px] font-medium text-emerald-600"
                            >
                                <svg
                                    class="h-3.5 w-3.5"
                                    fill="none"
                                    viewBox="0 0 24 24"
                                    stroke-width="2.4"
                                    stroke="currentColor"
                                >
                                    <path
                                        stroke-linecap="round"
                                        stroke-linejoin="round"
                                        d="M4.5 12.75l6 6 9-13.5"
                                    />
                                </svg>
                                Semua sampel lolos
                            </p>
                        </li>
                    </ul>
                </div>

                <div class="grid grid-cols-2 gap-2.5">
                    <div
                        class="rounded-2xl bg-white p-3 shadow-sm ring-1 ring-slate-200/60"
                    >
                        <p
                            class="text-[10px] font-semibold uppercase tracking-wide text-slate-500"
                        >
                            Total Defect
                        </p>
                        <p
                            class="mt-1 text-2xl font-extrabold leading-none"
                            :class="
                                totalDefect > 0 ? 'text-red-600' : 'text-slate-900'
                            "
                        >
                            {{ totalDefect }}
                        </p>
                        <p class="mt-1 text-[10px] text-slate-400">
                            dari {{ totalSample }} sampel
                        </p>
                    </div>
                    <div
                        class="rounded-2xl bg-white p-3 shadow-sm ring-1 ring-slate-200/60"
                    >
                        <p
                            class="text-[10px] font-semibold uppercase tracking-wide text-slate-500"
                        >
                            Defect Rate
                        </p>
                        <p
                            class="mt-1 text-2xl font-extrabold leading-none"
                            :class="
                                totalDefectRate * 100 > thresholdPercent
                                    ? 'text-red-600'
                                    : 'text-slate-900'
                            "
                        >
                            {{ (totalDefectRate * 100).toFixed(1) }}%
                        </p>
                        <p class="mt-1 text-[10px] text-slate-400">
                            Pass rate {{ (totalPassRate * 100).toFixed(1) }}%
                        </p>
                    </div>
                </div>

                <label
                    class="flex items-start gap-3 rounded-3xl bg-[#eef4fc] p-4 ring-1 ring-[#dbe7f7]"
                >
                    <input
                        v-model="compliance"
                        type="checkbox"
                        class="mt-0.5 h-5 w-5 shrink-0 rounded border-slate-300 text-brand-600 focus:ring-brand-500"
                        @change="complianceError = ''"
                    />
                    <span class="min-w-0">
                        <span class="block text-sm font-bold text-slate-900">
                            Pernyataan Kepatuhan Auditor
                        </span>
                        <span
                            class="mt-1 block text-xs leading-relaxed text-slate-600"
                        >
                            Saya menyatakan dengan sungguh-sungguh bahwa sampling
                            {{ totalSample }} pcs dari {{ processes.length }} proses
                            diambil acak sesuai SOP CTQ RQC dan hasil audit akurat
                            tanpa modifikasi.
                        </span>
                    </span>
                </label>
                <p
                    v-if="complianceError"
                    class="text-xs font-semibold text-red-600"
                >
                    {{ complianceError }}
                </p>
            </section>
        </div>

        <datalist id="rqc-root-cause-options">
            <option v-for="option in rootCauseOptions" :key="option" :value="option" />
        </datalist>

        <!-- Aksi bawah -->
        <div
            class="fixed inset-x-0 bottom-0 z-30 border-t border-slate-200 bg-white/95 pb-[env(safe-area-inset-bottom)] backdrop-blur"
        >
            <div class="mx-auto flex w-full max-w-3xl gap-3 px-4 py-3">
                <button
                    type="button"
                    class="flex h-12 flex-1 items-center justify-center gap-1.5 rounded-xl border border-slate-200 bg-white text-sm font-semibold text-slate-700 ring-1 ring-slate-200 active:bg-slate-50 disabled:opacity-60"
                    :disabled="form.processing"
                    @click="goBack"
                >
                    <svg
                        class="h-4 w-4"
                        fill="none"
                        viewBox="0 0 24 24"
                        stroke-width="2"
                        stroke="currentColor"
                    >
                        <path
                            stroke-linecap="round"
                            stroke-linejoin="round"
                            d="M15.75 19.5L8.25 12l7.5-7.5"
                        />
                    </svg>
                    Kembali
                </button>
                <button
                    v-if="step < 3"
                    type="button"
                    class="flex h-12 flex-[1.5] items-center justify-center gap-1.5 rounded-xl bg-blue-700 text-sm font-semibold text-white hover:bg-blue-800 active:bg-blue-800 disabled:opacity-60"
                    :disabled="loadingSetup"
                    @click="nextStep"
                >
                    {{ step === 1 ? 'Lanjut ke Proses' : 'Lanjut ke Review' }}
                    <svg
                        class="h-4 w-4"
                        fill="none"
                        viewBox="0 0 24 24"
                        stroke-width="2"
                        stroke="currentColor"
                    >
                        <path
                            stroke-linecap="round"
                            stroke-linejoin="round"
                            d="M13.5 4.5L21 12m0 0l-7.5 7.5M21 12H3"
                        />
                    </svg>
                </button>
                <button
                    v-else
                    type="button"
                    class="flex h-12 flex-[1.5] items-center justify-center gap-1.5 rounded-xl bg-blue-700 text-sm font-semibold text-white hover:bg-blue-800 active:bg-blue-800 disabled:opacity-60"
                    :disabled="form.processing"
                    @click="submit"
                >
                    <span
                        v-if="form.processing"
                        class="h-4 w-4 animate-spin rounded-full border-2 border-white/40 border-t-white"
                    />
                    <svg
                        v-else
                        class="h-4 w-4"
                        fill="none"
                        viewBox="0 0 24 24"
                        stroke-width="2"
                        stroke="currentColor"
                    >
                        <path
                            stroke-linecap="round"
                            stroke-linejoin="round"
                            d="M9 12.75L11.25 15 15 9.75M21 12a9 9 0 11-18 0 9 9 0 0118 0z"
                        />
                    </svg>
                    {{ form.processing ? 'Menyimpan…' : 'Simpan & Kirim Sesi' }}
                </button>
            </div>
        </div>
    </RovingLayout>
</template>
