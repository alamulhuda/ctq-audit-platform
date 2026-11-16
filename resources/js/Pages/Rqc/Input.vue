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
    sampleSize: { type: Number, default: 20 },
    doneToday: { type: Array, default: () => [] },
});

const step = ref(1);
const processes = ref([]);
const loadingSetup = ref(false);
const sessionExists = ref(false);
const sessionMessage = ref('');
const clientError = ref('');
const expanded = ref({});
const photoPreviews = ref({});
const draftSavedAt = ref('');
const draftNotice = ref('');
const photoNotice = ref('');
const completed = ref(false);
const pendingDraft = ref(null);

let sessionTimer = null;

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
    props.purchaseOrders.map((po) => ({
        value: po.id,
        label: po.article ? `${po.po_number} · ${po.article}` : po.po_number,
    })),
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

const totalDefectRate = computed(
    () => totalDefect.value / Math.max(1, props.sampleSize),
);

const sessionReady = computed(
    () =>
        Boolean(form.inspected_date) &&
        Boolean(form.checking_time) &&
        Boolean(form.cell_id) &&
        Boolean(form.area_id) &&
        Boolean(form.purchase_order_id),
);

function processTotal(index) {
    const item = form.items[index];

    if (!item?.defects) {
        return 0;
    }

    return item.defects.reduce((sum, defect) => sum + (Number(defect.qty) || 0), 0);
}

function processRate(index) {
    const process = processes.value[index];

    if (!process) {
        return 0;
    }

    return processTotal(index) / Math.max(1, process.qty_check);
}

function processOverflow(index) {
    const process = processes.value[index];

    return Boolean(process) && processTotal(index) > process.qty_check;
}

function adjust(index, defectIndex, delta) {
    const item = form.items[index];

    if (!item) {
        return;
    }

    const current = Number(item.defects[defectIndex].qty) || 0;
    item.defects[defectIndex].qty = Math.max(0, Math.min(1000, current + delta));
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
            action_plan: '',
            stop_line_duration: '',
            root_cause: '',
            corrective: '',
        }));
        expanded.value = {};
        photoPreviews.value = {};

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

        if (!form.inspected_date || !form.checking_time || !form.cell_id || !form.area_id) {
            return;
        }

        sessionTimer = window.setTimeout(checkSession, 350);
    },
);

onBeforeUnmount(() => {
    window.clearTimeout(sessionTimer);
    window.clearTimeout(draftTimer);
    window.removeEventListener('beforeunload', handleBeforeUnload);
    stopBeforeGuard?.();
});

const page = usePage();
const draftKey = `rqc:draft:${page.props.auth.user.id}:${props.model.id}`;
let draftTimer = null;
let stopBeforeGuard = null;

function formatSessionDate(value) {
    const [year, month, day] = String(value ?? '').split('-');

    if (!year || !month || !day) {
        return value;
    }

    return `${day}/${month}/${year}`;
}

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
            Boolean(item.photo),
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
                        process_defect_id: defect.process_defect_id,
                        qty: Number(defect.qty) || 0,
                    })),
                    action_plan: item.action_plan,
                    stop_line_duration: item.stop_line_duration,
                    root_cause: item.root_cause,
                    corrective: item.corrective,
                    has_photo: Boolean(item.photo),
                })),
            }),
        );

        draftSavedAt.value = new Date().toLocaleTimeString('id-ID', {
            hour: '2-digit',
            minute: '2-digit',
        });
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

        (saved.defects ?? []).forEach((savedDefect) => {
            const defect = item.defects.find(
                (row) => row.process_defect_id === savedDefect.process_defect_id,
            );

            if (defect) {
                defect.qty = Math.max(0, Number(savedDefect.qty) || 0);
            }
        });

        item.action_plan = saved.action_plan ?? '';
        item.stop_line_duration = saved.stop_line_duration ?? '';
        item.root_cause = saved.root_cause ?? '';
        item.corrective = saved.corrective ?? '';

        if (processTotal(index) > 0) {
            expanded.value[index] = true;
        }
    });

    if (savedItems.some((item) => item.has_photo)) {
        photoNotice.value =
            'Foto defect tidak ikut dipulihkan dari draft. Ambil ulang bila perlu.';
    }

    if (savedItems.some((item) => (item.defects ?? []).some((d) => Number(d.qty) > 0))) {
        step.value = 2;
    }
}

function restoreDraft(draft) {
    const session = draft.session ?? {};
    const draftDate = session.inspected_date;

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
    if (completed.value || form.processing || !hasDraftContent()) {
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

async function onPhoto(event, index) {
    const file = event.target.files?.[0];

    if (!file) {
        return;
    }

    const compressed = await compressImage(file);
    form.items[index].photo = compressed;

    if (photoPreviews.value[index]) {
        URL.revokeObjectURL(photoPreviews.value[index]);
    }

    photoPreviews.value[index] = URL.createObjectURL(compressed);
}

function removePhoto(index) {
    form.items[index].photo = null;

    if (photoPreviews.value[index]) {
        URL.revokeObjectURL(photoPreviews.value[index]);
        delete photoPreviews.value[index];
    }
}

function toggle(index) {
    expanded.value[index] = !expanded.value[index];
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
        const overflow = processes.value.findIndex((_, index) => processOverflow(index));

        if (overflow >= 0) {
            clientError.value = `Jumlah defect proses ${processes.value[overflow].name} melebihi qty check.`;

            return;
        }
    }

    step.value += 1;
    window.scrollTo({ top: 0, behavior: 'smooth' });
}

function previousStep() {
    clientError.value = '';
    step.value -= 1;
    window.scrollTo({ top: 0, behavior: 'smooth' });
}

function goBack() {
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

    saveDraft();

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
    });
}

const errorList = computed(() => Object.values(form.errors));
</script>

<template>
    <Head :title="`Input RQC — ${model.name}`" />

    <RovingLayout>
        <div class="space-y-4 pb-28">
            <section
                class="rounded-3xl bg-white p-4 shadow-sm ring-1 ring-slate-200/60"
            >
                <div class="flex items-center gap-2">
                    <button
                        type="button"
                        class="-ml-1 flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-slate-100 text-slate-700 active:bg-slate-200"
                        aria-label="Kembali"
                        @click="goBack"
                    >
                        <svg
                            class="h-5 w-5"
                            fill="none"
                            viewBox="0 0 24 24"
                            stroke-width="1.8"
                            stroke="currentColor"
                        >
                            <path
                                stroke-linecap="round"
                                stroke-linejoin="round"
                                d="M15.75 19.5L8.25 12l7.5-7.5"
                            />
                        </svg>
                    </button>
                    <div class="min-w-0 flex-1">
                        <p
                            class="text-[11px] font-semibold uppercase tracking-wide text-slate-400"
                        >
                            Input RQC
                        </p>
                        <h1 class="truncate text-lg font-bold text-slate-900">
                            {{ model.name }}
                        </h1>
                    </div>
                    <span
                        class="shrink-0 rounded-full bg-[#e6eefb] px-2.5 py-1 text-[10px] font-bold uppercase tracking-wide text-[#1d4f8f]"
                    >
                        Langkah {{ step }}/3
                    </span>
                </div>

                <ol class="mt-4 flex items-center gap-1.5">
                    <li
                        v-for="(label, index) in ['Sesi', 'Proses', 'Review']"
                        :key="label"
                        class="flex flex-1 items-center gap-1.5"
                    >
                        <span
                            class="flex h-5 w-5 shrink-0 items-center justify-center rounded-full text-[10px] font-bold"
                            :class="
                                step > index + 1
                                    ? 'bg-emerald-500 text-white'
                                    : step === index + 1
                                      ? 'bg-[#16324f] text-white'
                                      : 'bg-slate-200 text-slate-500'
                            "
                        >
                            <svg
                                v-if="step > index + 1"
                                class="h-3 w-3"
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
                            class="truncate text-[11px] font-medium"
                            :class="
                                step === index + 1 ? 'text-slate-900' : 'text-slate-500'
                            "
                        >
                            {{ label }}
                        </span>
                        <span
                            v-if="index < 2"
                            class="mx-0.5 h-px flex-1 bg-slate-200"
                        />
                    </li>
                </ol>
            </section>

            <p
                v-if="draftSavedAt"
                class="flex items-center gap-1.5 text-xs text-gray-500"
            >
                <span class="h-1.5 w-1.5 rounded-full bg-green-500" />
                Draft tersimpan otomatis · {{ draftSavedAt }}
            </p>

            <div
                v-if="draftNotice"
                class="rounded-2xl bg-amber-50 px-4 py-3 text-sm text-amber-800 ring-1 ring-amber-100"
            >
                {{ draftNotice }}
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
                <p class="font-medium">Periksa isian:</p>
                <ul class="mt-1 list-inside list-disc">
                    <li v-for="message in errorList" :key="message">{{ message }}</li>
                </ul>
            </div>

            <!-- Langkah 1: sesi -->
            <section v-if="step === 1" class="space-y-4">
                <div class="space-y-4 rounded-2xl bg-white p-4 shadow-sm ring-1 ring-slate-200/60">
                    <div>
                        <label class="text-sm font-medium text-gray-700">Tanggal</label>
                        <input
                            v-model="form.inspected_date"
                            type="date"
                            class="mt-1 h-12 w-full rounded-xl border-gray-300 text-base"
                        />
                        <p
                            v-if="form.inspected_date && form.inspected_date !== today"
                            class="mt-1 text-xs text-amber-600"
                        >
                            Sesi akan dicatat untuk
                            {{ formatSessionDate(form.inspected_date) }}, bukan hari ini.
                        </p>
                    </div>

                    <div>
                        <label class="text-sm font-medium text-gray-700">Waktu</label>
                        <div class="mt-1 grid grid-cols-2 gap-2">
                            <button
                                v-for="(label, key) in checkingTimes"
                                :key="key"
                                type="button"
                                class="h-12 rounded-xl border text-sm font-medium"
                                :class="
                                    form.checking_time === key
                                        ? 'border-brand-600 bg-brand-50 text-brand-700'
                                        : 'border-gray-300 bg-white text-gray-700'
                                "
                                @click="form.checking_time = key"
                            >
                                {{ label }}
                            </button>
                        </div>
                    </div>

                    <div>
                        <label class="text-sm font-medium text-gray-700">Cell</label>
                        <select
                            v-model="form.cell_id"
                            class="mt-1 h-12 w-full rounded-xl border-gray-300 text-base"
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
                    </div>

                    <div>
                        <label class="text-sm font-medium text-gray-700">Area</label>
                        <select
                            v-model="form.area_id"
                            class="mt-1 h-12 w-full rounded-xl border-gray-300 text-base"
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
                        <p class="mt-1 text-xs text-gray-500">
                            Hanya area yang punya setup untuk model ini.
                        </p>
                    </div>

                    <div>
                        <label class="text-sm font-medium text-gray-700">PO</label>
                        <select
                            v-model="form.purchase_order_id"
                            class="mt-1 h-12 w-full rounded-xl border-gray-300 text-base"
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
                    </div>

                    <div>
                        <label class="text-sm font-medium text-gray-700">
                            Catatan (opsional)
                        </label>
                        <textarea
                            v-model="form.note"
                            rows="2"
                            class="mt-1 w-full rounded-xl border-gray-300 text-base"
                        />
                    </div>
                </div>

                <p
                    v-if="sessionExists || isDoneCombo"
                    class="rounded-2xl bg-[#eef4fc] px-4 py-3 text-sm font-medium text-[#1d4f8f] ring-1 ring-[#dbe7f7]"
                >
                    {{
                        sessionMessage ||
                        'Sesi ini sudah diinput untuk tanggal, waktu, cell, dan area yang sama.'
                    }}
                </p>

                <p
                    v-if="loadingSetup"
                    class="text-center text-sm text-gray-500"
                >
                    Memuat proses…
                </p>

                <p
                    v-else-if="processes.length"
                    class="text-center text-sm text-gray-500"
                >
                    {{ processes.length }} proses siap diisi.
                </p>
            </section>

            <!-- Langkah 2: proses & defect -->
            <section v-if="step === 2" class="space-y-3">
                <div
                    v-if="photoNotice"
                    class="rounded-2xl bg-[#eef4fc] px-4 py-3 text-sm text-[#1d4f8f] ring-1 ring-[#dbe7f7]"
                >
                    {{ photoNotice }}
                </div>
                <div
                    v-for="(process, index) in processes"
                    :key="process.id"
                    class="rounded-2xl bg-white p-4 shadow-sm ring-1 ring-slate-200/60"
                >
                    <div class="flex items-start justify-between gap-3">
                        <div>
                            <p class="flex items-center gap-2 text-base font-semibold text-gray-900">
                                <span>{{ process.name }}</span>
                                <span
                                    v-if="process.is_usp"
                                    class="rounded-full bg-red-100 px-2 py-0.5 text-[10px] font-semibold uppercase tracking-wide text-red-700"
                                >
                                    USP
                                </span>
                            </p>
                            <p class="mt-0.5 text-xs text-gray-500">
                                {{ process.ctq_type }} · qty check {{ process.qty_check }}
                            </p>
                        </div>
                        <span
                            class="rounded-full px-2 py-1 text-xs font-medium"
                            :class="
                                processTotal(index) > 0
                                    ? 'bg-red-50 text-red-700'
                                    : 'bg-green-50 text-green-700'
                            "
                        >
                            {{ processTotal(index) }} defect
                        </span>
                    </div>

                    <ul class="mt-3 space-y-2">
                        <li
                            v-for="(defect, defectIndex) in process.defects"
                            :key="defect.id"
                            class="flex items-center justify-between gap-3"
                        >
                            <span class="min-w-0 flex-1 text-sm text-gray-700">
                                {{ defect.name }}
                            </span>
                            <div class="flex items-center gap-2">
                                <button
                                    type="button"
                                    class="h-11 w-11 rounded-xl border border-gray-300 text-lg font-semibold text-gray-700 disabled:opacity-40"
                                    :disabled="Number(form.items[index].defects[defectIndex].qty) === 0"
                                    @click="adjust(index, defectIndex, -1)"
                                >
                                    −
                                </button>
                                <input
                                    v-model.number="form.items[index].defects[defectIndex].qty"
                                    type="number"
                                    inputmode="numeric"
                                    min="0"
                                    class="h-11 w-14 rounded-xl border-gray-300 text-center text-base"
                                />
                                <button
                                    type="button"
                                    class="h-11 w-11 rounded-xl border border-gray-300 text-lg font-semibold text-gray-700"
                                    @click="adjust(index, defectIndex, 1)"
                                >
                                    +
                                </button>
                            </div>
                        </li>
                    </ul>

                    <div class="mt-3 flex items-center justify-between text-xs text-gray-500">
                        <span>
                            Defect rate
                            {{ (processRate(index) * 100).toFixed(1) }}%
                        </span>
                        <span v-if="processOverflow(index)" class="font-medium text-red-600">
                            Melebihi qty check
                        </span>
                    </div>

                    <button
                        v-if="processTotal(index) > 0"
                        type="button"
                        class="mt-3 text-sm font-medium text-brand-700"
                        @click="toggle(index)"
                    >
                        {{ expanded[index] ? 'Sembunyikan detail' : 'Isi tindakan & foto' }}
                    </button>

                    <div v-if="expanded[index]" class="mt-3 space-y-3 border-t border-gray-100 pt-3">
                        <div>
                            <label class="text-sm font-medium text-gray-700">Foto defect</label>
                            <input
                                type="file"
                                accept="image/*"
                                capture="environment"
                                class="mt-1 block w-full text-sm text-gray-600"
                                @change="onPhoto($event, index)"
                            />
                            <div v-if="photoPreviews[index]" class="mt-2 flex items-center gap-3">
                                <img
                                    :src="photoPreviews[index]"
                                    alt="Preview defect"
                                    class="h-20 w-20 rounded-lg object-cover"
                                />
                                <button
                                    type="button"
                                    class="text-sm font-medium text-red-600"
                                    @click="removePhoto(index)"
                                >
                                    Hapus foto
                                </button>
                            </div>
                        </div>

                        <div>
                            <label class="text-sm font-medium text-gray-700">Action plan</label>
                            <textarea
                                v-model="form.items[index].action_plan"
                                rows="2"
                                class="mt-1 w-full rounded-xl border-gray-300 text-sm"
                            />
                        </div>

                        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                            <div>
                                <label class="text-sm font-medium text-gray-700">
                                    Stop line (durasi)
                                </label>
                                <input
                                    v-model="form.items[index].stop_line_duration"
                                    type="text"
                                    class="mt-1 h-11 w-full rounded-xl border-gray-300 text-sm"
                                    placeholder="mis. 10 menit"
                                />
                            </div>
                            <div>
                                <label class="text-sm font-medium text-gray-700">Root cause</label>
                                <input
                                    v-model="form.items[index].root_cause"
                                    type="text"
                                    class="mt-1 h-11 w-full rounded-xl border-gray-300 text-sm"
                                />
                            </div>
                        </div>

                        <div>
                            <label class="text-sm font-medium text-gray-700">Corrective</label>
                            <input
                                v-model="form.items[index].corrective"
                                type="text"
                                class="mt-1 h-11 w-full rounded-xl border-gray-300 text-sm"
                            />
                        </div>
                    </div>
                </div>
            </section>

            <!-- Langkah 3: review -->
            <section v-if="step === 3" class="space-y-4">
                <div class="rounded-2xl bg-white p-4 shadow-sm ring-1 ring-slate-200/60">
                    <h2 class="text-base font-semibold text-gray-900">Ringkasan sesi</h2>
                    <dl class="mt-3 grid grid-cols-2 gap-3 text-sm">
                        <div>
                            <dt class="text-gray-500">Tanggal</dt>
                            <dd class="font-medium text-gray-900">{{ form.inspected_date }}</dd>
                        </div>
                        <div>
                            <dt class="text-gray-500">Waktu</dt>
                            <dd class="font-medium text-gray-900">
                                {{ checkingTimes[form.checking_time] }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-gray-500">Cell</dt>
                            <dd class="font-medium text-gray-900">
                                {{ cellOptions.find((c) => c.value === form.cell_id)?.label }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-gray-500">Area</dt>
                            <dd class="font-medium text-gray-900">
                                {{ areas.find((a) => a.id === form.area_id)?.name }}
                            </dd>
                        </div>
                        <div class="col-span-2">
                            <dt class="text-gray-500">PO</dt>
                            <dd class="font-medium text-gray-900">
                                {{ poOptions.find((p) => p.value === form.purchase_order_id)?.label }}
                            </dd>
                        </div>
                    </dl>
                </div>

                <div class="rounded-2xl bg-white p-4 shadow-sm ring-1 ring-slate-200/60">
                    <div class="flex items-center justify-between">
                        <span class="text-sm text-gray-500">Total defect</span>
                        <span class="text-lg font-semibold text-gray-900">
                            {{ totalDefect }} / {{ sampleSize }}
                        </span>
                    </div>
                    <div class="mt-1 flex items-center justify-between">
                        <span class="text-sm text-gray-500">Defect rate</span>
                        <span class="text-sm font-medium text-gray-900">
                            {{ (totalDefectRate * 100).toFixed(1) }}%
                        </span>
                    </div>
                </div>

                <ul class="space-y-2">
                    <li
                        v-for="(process, index) in processes"
                        :key="process.id"
                        class="flex items-center justify-between rounded-xl bg-white px-4 py-3 text-sm shadow-sm"
                    >
                        <span class="text-gray-700">{{ process.name }}</span>
                        <span class="font-medium text-gray-900">
                            {{ processTotal(index) }} / {{ process.qty_check }}
                        </span>
                    </li>
                </ul>
            </section>
        </div>

        <!-- Aksi bawah -->
        <div
            class="fixed inset-x-0 bottom-0 z-30 border-t border-gray-200 bg-white pb-[env(safe-area-inset-bottom)]"
        >
            <div class="mx-auto flex w-full max-w-3xl gap-3 px-4 py-3">
                <button
                    type="button"
                    class="h-12 flex-1 rounded-xl border border-slate-200 bg-white text-sm font-semibold text-slate-700 ring-1 ring-slate-200 active:bg-slate-50"
                    @click="goBack"
                >
                    Kembali
                </button>
                <button
                    v-if="step < 3"
                    type="button"
                    class="h-12 flex-1 rounded-xl bg-[#16324f] text-sm font-semibold text-white disabled:opacity-60"
                    :disabled="loadingSetup"
                    @click="nextStep"
                >
                    Lanjut
                </button>
                <button
                    v-else
                    type="button"
                    class="h-12 flex-1 rounded-xl bg-[#16324f] text-sm font-semibold text-white disabled:opacity-60"
                    :disabled="form.processing"
                    @click="submit"
                >
                    {{ form.processing ? 'Menyimpan…' : 'Simpan sesi' }}
                </button>
            </div>
        </div>
    </RovingLayout>
</template>
