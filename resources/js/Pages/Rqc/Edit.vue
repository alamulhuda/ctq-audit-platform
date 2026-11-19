<script setup>
import RovingLayout from '@/Layouts/RovingLayout.vue';
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, ref } from 'vue';

const props = defineProps({
    session: { type: Object, required: true },
    cells: { type: Array, default: () => [] },
    purchaseOrders: { type: Array, default: () => [] },
    checkingTimes: { type: Object, default: () => ({}) },
});

const page = usePage();
const user = computed(() => page.props.auth.user);

const form = useForm({
    checking_time: props.session.checking_time,
    cell_id: props.session.cell_id,
    purchase_order_id: props.session.purchase_order_id,
    items: props.session.items.map((item) => ({
        model_process_id: item.model_process_id,
        photo: null,
        photo_action_plan: null,
        action_plan: item.action_plan ?? '',
        stop_line_duration: item.stop_line_duration ?? '',
        root_cause: item.root_cause ?? '',
        corrective: item.corrective ?? '',
        defects: item.defects.map((defect) => ({
            process_defect_id: defect.process_defect_id,
            qty: Number(defect.qty) || 0,
        })),
    })),
});

const previews = ref(
    props.session.items.map((item) => ({
        photo: item.photo,
        photo_action_plan: item.photo_action_plan,
    })),
);

const objectUrls = new Set();

const initials = computed(() => {
    const words = String(user.value?.name ?? '')
        .trim()
        .split(/\s+/)
        .filter(Boolean);

    return words.length
        ? words
              .slice(0, 2)
              .map((word) => word[0].toUpperCase())
              .join('')
        : '?';
});

const selectedCell = computed(() =>
    props.cells.find((cell) => Number(cell.id) === Number(form.cell_id)),
);

const selectedPurchaseOrder = computed(() =>
    props.purchaseOrders.find((po) => Number(po.id) === Number(form.purchase_order_id)),
);

const totalDefect = computed(() =>
    form.items.reduce((sum, item) => sum + itemTotal(item), 0),
);

const totalDefectRate = computed(
    () => totalDefect.value / Math.max(1, props.session.sample_size),
);

const passRate = computed(() => Math.max(0, 1 - totalDefectRate.value));

const errorList = computed(() => Object.values(form.errors));

function itemTotal(item) {
    return item.defects.reduce(
        (sum, defect) => sum + (Number(defect.qty) || 0),
        0,
    );
}

function isDefect(index) {
    return itemTotal(form.items[index]) > 0;
}

function setPass(index) {
    form.items[index].defects.forEach((defect) => {
        defect.qty = 0;
    });
}

function setDefect(index) {
    const item = form.items[index];

    if (itemTotal(item) === 0 && item.defects.length) {
        item.defects[0].qty = 1;
    }
}

function adjust(index, defectIndex, delta) {
    const defect = form.items[index].defects[defectIndex];
    defect.qty = Math.max(0, (Number(defect.qty) || 0) + delta);
}

function onPhoto(event, index, field) {
    const file = event.target.files?.[0];

    if (!file) {
        return;
    }

    form.items[index][field] = file;

    const url = URL.createObjectURL(file);
    objectUrls.add(url);

    previews.value[index][field] = url;
}

function photoName(index, field) {
    const file = form.items[index][field];

    if (file instanceof File) {
        return file.name;
    }

    const url = previews.value[index][field];

    return url ? decodeURIComponent(url.split('/').pop() ?? '') : '';
}

function formatPercent(value) {
    return `${(Number(value) * 100).toFixed(1)}%`;
}

function formatQty(value) {
    return new Intl.NumberFormat('id-ID').format(Number(value) || 0);
}

function poLabel(po) {
    const parts = [po.po_number];

    if (Number(po.qty_order) > 0) {
        parts.push(`Qty: ${formatQty(po.qty_order)} prs`);
    }

    if (po.destination) {
        parts.push(po.destination);
    }

    return parts.join(' · ');
}

function formatDate(value) {
    return new Date(`${value}T00:00:00`).toLocaleDateString('id-ID', {
        day: '2-digit',
        month: 'short',
        year: 'numeric',
    });
}

function submit() {
    // Upload file butuh multipart; PHP hanya mem-parse multipart pada POST,
    // jadi kirim POST dengan method spoofing PUT.
    form.transform((data) => ({ ...data, _method: 'put' })).post(
        route('rqc.history.update', props.session.id),
        {
            forceFormData: true,
            preserveScroll: true,
        },
    );
}

onBeforeUnmount(() => {
    objectUrls.forEach((url) => URL.revokeObjectURL(url));
});
</script>

<template>
    <Head :title="`Edit Sesi — ${session.model}`" />

    <RovingLayout subtitle="Riwayat Audit">
        <div class="space-y-4 pb-44">
            <div class="flex items-center justify-between gap-3">
                <Link
                    :href="route('rqc.history.show', session.id)"
                    class="inline-flex items-center gap-1.5 rounded-full bg-white px-3 py-2 text-sm font-semibold text-slate-700 shadow-sm ring-1 ring-slate-200 active:bg-slate-50"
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
                    Riwayat
                </Link>

                <span
                    class="inline-flex items-center gap-1.5 rounded-full bg-[#e6eefb] px-3 py-2 text-sm font-semibold text-[#1d4f8f]"
                >
                    <svg
                        class="h-4 w-4"
                        fill="none"
                        viewBox="0 0 24 24"
                        stroke-width="1.8"
                        stroke="currentColor"
                    >
                        <path
                            stroke-linecap="round"
                            stroke-linejoin="round"
                            d="M16.862 4.487l1.687-1.688a1.875 1.875 0 112.652 2.652L10.582 16.07a4.5 4.5 0 01-1.897 1.13L6 18l.8-2.685a4.5 4.5 0 011.13-1.897l8.932-8.931zm0 0L19.5 7.125"
                        />
                    </svg>
                    Edit
                </span>
            </div>

            <div
                v-if="errorList.length"
                class="rounded-2xl bg-red-50 px-4 py-3 text-sm text-red-700 ring-1 ring-red-100"
            >
                <p class="font-semibold">Periksa isian:</p>
                <ul class="mt-1 list-inside list-disc">
                    <li v-for="message in errorList" :key="message">{{ message }}</li>
                </ul>
            </div>

            <section
                class="rounded-3xl bg-white p-4 shadow-sm ring-1 ring-slate-200/60"
            >
                <div class="flex items-start justify-between gap-3">
                    <div class="min-w-0">
                        <h1 class="flex flex-wrap items-baseline gap-1.5">
                            <span class="text-xl font-extrabold tracking-tight text-slate-900">
                                {{ session.model }}
                            </span>
                            <span
                                v-if="selectedPurchaseOrder?.article || session.article"
                                class="text-xs font-semibold text-slate-500"
                            >
                                {{ selectedPurchaseOrder?.article || session.article }}
                            </span>
                        </h1>
                        <p class="mt-1.5 flex flex-wrap items-center gap-1.5 text-sm text-slate-600">
                            <span class="inline-flex items-center gap-1 font-medium">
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
                                        d="M9.568 3H5.25A2.25 2.25 0 003 5.25v4.318c0 .597.237 1.17.659 1.591l9.581 9.581c.699.699 1.78.872 2.607.33a18.095 18.095 0 005.223-5.223c.542-.827.369-1.908-.33-2.607L11.16 3.66A2.25 2.25 0 009.568 3z"
                                    />
                                    <path
                                        stroke-linecap="round"
                                        stroke-linejoin="round"
                                        d="M6 6h.008v.008H6V6z"
                                    />
                                </svg>
                                PO {{ selectedPurchaseOrder?.po_number ?? session.po_number }}
                            </span>
                            <span class="text-slate-300">•</span>
                            <span>
                                Line {{ selectedCell?.name ?? session.cell }} ({{
                                    session.area
                                }})
                            </span>
                        </p>
                    </div>

                    <span
                        class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-[#e6eefb] text-[#1d4f8f]"
                    >
                        <svg
                            class="h-5 w-5"
                            fill="none"
                            viewBox="0 0 24 24"
                            stroke-width="1.6"
                            stroke="currentColor"
                        >
                            <path
                                stroke-linecap="round"
                                stroke-linejoin="round"
                                d="M19.5 14.25v-2.625a3.375 3.375 0 00-3.375-3.375h-1.5A1.125 1.125 0 0113.5 7.125v-1.5a3.375 3.375 0 00-3.375-3.375H8.25m2.25 0H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 00-9-9z"
                            />
                        </svg>
                    </span>
                </div>

                <div
                    class="mt-4 flex items-center justify-between gap-3 rounded-2xl bg-slate-50 px-3 py-2.5"
                >
                    <div class="flex min-w-0 items-center gap-2.5">
                        <span
                            class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-[#e6eefb] text-sm font-bold text-[#1d4f8f]"
                        >
                            {{ initials }}
                        </span>
                        <div class="min-w-0">
                            <p class="truncate text-sm font-semibold text-slate-800">
                                {{ user.name }}
                                <span class="text-xs font-medium text-slate-400">
                                    ({{ initials }})
                                </span>
                            </p>
                            <p class="text-[11px] text-slate-500">Roving RQC</p>
                        </div>
                    </div>
                    <div class="shrink-0 text-right">
                        <p class="text-xs font-semibold text-slate-700">
                            {{ form.checking_time === 'MORNING' ? 'Pagi' : 'Sore' }}
                        </p>
                        <p class="text-[11px] text-slate-500">
                            {{ formatDate(session.inspected_date) }}
                        </p>
                    </div>
                </div>

                <p
                    v-if="session.note"
                    class="mt-3 rounded-xl bg-slate-50 px-3 py-2 text-sm text-slate-600"
                >
                    <span class="font-semibold text-slate-700">Catatan sesi: </span>
                    {{ session.note }}
                </p>
            </section>

            <section
                class="rounded-2xl bg-white p-4 shadow-sm ring-1 ring-slate-200/60"
            >
                <div class="flex items-center justify-between gap-3">
                    <p class="text-sm font-semibold text-slate-800">Detail sesi</p>
                    <span class="text-[10px] font-medium text-slate-400">
                        Tanggal & model terkunci
                    </span>
                </div>

                <div class="mt-4 space-y-4">
                    <div>
                        <label
                            class="flex items-center gap-1 text-xs font-bold uppercase tracking-wide text-slate-600"
                        >
                            Checking Time
                            <span class="text-red-500">*</span>
                        </label>
                        <div class="mt-2 grid grid-cols-2 gap-2 rounded-2xl bg-slate-100/80 p-1.5">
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
                    </div>

                    <div>
                        <label
                            class="flex items-center gap-1 text-xs font-bold uppercase tracking-wide text-slate-600"
                        >
                            Cell
                            <span class="text-red-500">*</span>
                        </label>
                        <div class="relative mt-2">
                            <select
                                v-model="form.cell_id"
                                class="h-12 w-full appearance-none rounded-xl border-slate-300 bg-white pl-3 pr-10 text-[15px] font-semibold text-slate-800 focus:border-brand-500 focus:ring-brand-500"
                            >
                                <option
                                    v-for="cell in cells"
                                    :key="cell.id"
                                    :value="cell.id"
                                >
                                    {{ cell.name }} — {{ cell.factory }}
                                </option>
                            </select>
                            <svg
                                class="pointer-events-none absolute right-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400"
                                fill="none"
                                viewBox="0 0 24 24"
                                stroke-width="2"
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
                            class="flex items-center gap-1 text-xs font-bold uppercase tracking-wide text-slate-600"
                        >
                           PO (Production Order)
                            <span class="text-red-500">*</span>
                        </label>
                        <div class="relative mt-2">
                            <select
                                v-model="form.purchase_order_id"
                                class="h-12 w-full appearance-none rounded-xl border-slate-300 bg-white pl-3 pr-10 text-[15px] font-semibold text-slate-800 focus:border-brand-500 focus:ring-brand-500"
                            >
                                <option
                                    v-for="po in purchaseOrders"
                                    :key="po.id"
                                    :value="po.id"
                                >
                                    {{ poLabel(po) }}
                                </option>
                            </select>
                            <svg
                                class="pointer-events-none absolute right-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400"
                                fill="none"
                                viewBox="0 0 24 24"
                                stroke-width="2"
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
                            class="flex items-center gap-1 text-xs font-bold uppercase tracking-wide text-slate-600"
                        >
                            Area
                            <span class="text-red-500">*</span>
                        </label>
                        <div class="relative mt-2">
                            <select
                                disabled
                                class="h-12 w-full appearance-none rounded-xl border-slate-200 bg-slate-50 pl-3 pr-10 text-[15px] font-semibold text-slate-500"
                            >
                                <option :value="session.area">{{ session.area }}</option>
                            </select>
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
                                    d="M16.5 10.5V6.75a4.5 4.5 0 10-9 0v3.75m-.75 11.25h10.5a2.25 2.25 0 002.25-2.25v-6.75a2.25 2.25 0 00-2.25-2.25H6.75a2.25 2.25 0 00-2.25 2.25v6.75a2.25 2.25 0 002.25 2.25z"
                                    />
                                </svg>
                        </div>
                        <p class="mt-1.5 flex items-start gap-1.5 text-xs leading-relaxed text-slate-500">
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
                            Hanya area yang punya setup untuk model ini. Area terkunci karena
                            menentukan snapshot proses.
                        </p>
                    </div>

                </div>

                <!-- <p class="mt-3 text-[11px] leading-relaxed text-slate-500">
                    Tanggal sesi ({{ session.inspected_date }}) dan model tidak dapat
                    diubah. Hubungi admin bila tanggal perlu dikoreksi.
                </p> -->
            </section>

            <section
                class="rounded-2xl bg-white p-4 shadow-sm ring-1 ring-slate-200/60"
            >
                <div class="flex items-center justify-between gap-3">
                    <p class="flex items-center gap-2 text-sm font-semibold text-slate-800">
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
                        Ringkasan Sampel Audit
                    </p>
                    <span
                        class="inline-flex items-center gap-1 rounded-full px-2.5 py-1 text-xs font-semibold"
                        :class="
                            passRate >= 1
                                ? 'bg-emerald-50 text-emerald-700'
                                : 'bg-red-50 text-red-600'
                        "
                    >
                        <svg
                            class="h-3.5 w-3.5"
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
                        {{ formatPercent(passRate) }} Pass
                    </span>
                </div>

                <div class="mt-3 grid grid-cols-2 gap-3">
                    <div class="rounded-xl bg-slate-50 px-3 py-2.5">
                        <p class="text-[10px] font-semibold uppercase tracking-wide text-slate-500">
                            Total Sampel (pcs)
                        </p>
                        <p class="mt-1 text-xl font-extrabold leading-none text-slate-900">
                            {{ session.sample_size }}
                        </p>
                        <p class="mt-1 text-[10px] text-slate-400">
                            {{ session.items.length }} proses · total sesi
                        </p>
                    </div>
                    <div class="rounded-xl bg-slate-50 px-3 py-2.5">
                        <p class="text-[10px] font-semibold uppercase tracking-wide text-slate-500">
                            Total Defect
                        </p>
                        <div class="mt-1 flex items-center justify-between gap-2">
                            <p
                                class="text-xl font-extrabold leading-none"
                                :class="totalDefect > 0 ? 'text-red-600' : 'text-slate-900'"
                            >
                                {{ totalDefect }}
                            </p>
                            <svg
                                v-if="totalDefect > 0"
                                class="h-5 w-5 text-red-500"
                                fill="none"
                                viewBox="0 0 24 24"
                                stroke-width="1.8"
                                stroke="currentColor"
                            >
                                <path
                                    stroke-linecap="round"
                                    stroke-linejoin="round"
                                    d="M12 9v3.75m0 3.75h.008v.008H12v-.008zM21 12a9 9 0 11-18 0 9 9 0 0118 0z"
                                />
                            </svg>
                        </div>
                        <p class="mt-1 text-[10px] text-slate-400">Dari {{ session.sample_size }} sampel</p>
                    </div>
                </div>
            </section>

            <div class="flex items-center justify-between gap-3 px-0.5">
                <div class="flex min-w-0 items-center gap-2">
                    <h2 class="text-lg font-bold text-slate-900">
                        Daftar Parameter CTQ
                    </h2>
                    <span
                        class="shrink-0 rounded-full bg-emerald-100 px-2 py-0.5 text-[10px] font-semibold text-emerald-700"
                    >
                        {{ session.items.length }} Titik Kritis
                    </span>
                </div>
                <span
                    class="shrink-0 text-[11px] font-medium"
                    :class="form.isDirty ? 'text-amber-600' : 'text-emerald-600'"
                >
                    {{ form.isDirty ? 'Belum disimpan' : 'Tersimpan' }}
                </span>
            </div>

            <ul class="space-y-3">
                <li
                    v-for="(item, index) in session.items"
                    :key="item.id"
                    class="overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-slate-200/60"
                >
                    <div
                        class="border-l-4 pl-4 pr-4 py-4"
                        :class="
                            isDefect(index)
                                ? 'border-red-500 bg-red-50/30'
                                : 'border-emerald-500 bg-emerald-50/30'
                        "
                    >
                        <div class="flex items-start justify-between gap-3">
                            <div class="flex min-w-0 items-center gap-2.5">
                                <span
                                    class="flex h-7 w-7 shrink-0 items-center justify-center rounded-lg text-xs font-bold"
                                    :class="
                                        isDefect(index)
                                            ? 'bg-red-500 text-white'
                                            : 'bg-emerald-500 text-white'
                                    "
                                >
                                    {{ index + 1 }}
                                </span>
                                <div class="flex min-w-0 flex-wrap items-center gap-1.5">
                                    <p class="min-w-0 text-base font-bold text-slate-900">
                                        {{ item.process }}
                                    </p>
                                    <span
                                        v-if="item.is_usp"
                                        class="shrink-0 rounded-full bg-red-100 px-2 py-0.5 text-[10px] font-semibold uppercase tracking-wide text-red-700"
                                    >
                                        USP
                                    </span>
                                </div>
                            </div>
                            <span
                                class="shrink-0 rounded-full px-2.5 py-1 text-[10px] font-semibold"
                                :class="
                                    isDefect(index)
                                        ? 'bg-red-100 text-red-700'
                                        : 'bg-emerald-100 text-emerald-700'
                                "
                            >
                                {{ isDefect(index) ? 'Defect' : 'OK / Pass' }}
                            </span>
                        </div>

                        <p class="mt-1.5 text-[11px] text-slate-500">
                            CTQ Code: {{ item.ctq_type ?? '-' }}
                            <span class="text-slate-300">•</span>
                            qty check {{ item.qty_check }}
                        </p>

                        <div class="mt-3 grid grid-cols-2 gap-2 rounded-xl bg-white/80 p-1 ring-1 ring-slate-200/70">
                            <button
                                type="button"
                                class="flex h-10 items-center justify-center gap-1.5 rounded-lg text-sm font-semibold transition"
                                :class="
                                    !isDefect(index)
                                        ? 'bg-white text-emerald-700 shadow-sm ring-1 ring-emerald-200'
                                        : 'text-slate-500'
                                "
                                @click="setPass(index)"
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
                                        d="M9 12.75L11.25 15 15 9.75M21 12a9 9 0 11-18 0 9 9 0 0118 0z"
                                    />
                                </svg>
                                Lolos (OK)
                            </button>
                            <button
                                type="button"
                                class="flex h-10 items-center justify-center gap-1.5 rounded-lg text-sm font-semibold transition"
                                :class="
                                    isDefect(index)
                                        ? 'bg-red-600 text-white shadow-sm'
                                        : 'text-slate-500'
                                "
                                @click="setDefect(index)"
                            >
                                <svg
                                    class="h-4 w-4"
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
                                Defect ({{ itemTotal(form.items[index]) }})
                            </button>
                        </div>

                        <div v-if="!isDefect(index)" class="mt-3">
                            <label
                                class="text-[10px] font-semibold uppercase tracking-wide text-slate-500"
                            >
                                Catatan Pemeriksaan
                            </label>
                            <textarea
                                v-model="form.items[index].action_plan"
                                rows="2"
                                placeholder="Tambahkan catatan bila perlu…"
                                class="mt-1 w-full rounded-xl border-slate-200 bg-white text-sm focus:border-brand-500 focus:ring-brand-500"
                            />
                        </div>

                        <div v-else class="mt-3 space-y-3">
                            <div>
                                <p
                                    class="text-[10px] font-semibold uppercase tracking-wide text-slate-500"
                                >
                                    Defect Name & Qty
                                </p>
                                <div
                                    class="mt-1 divide-y divide-slate-100 rounded-xl bg-white ring-1 ring-slate-200"
                                >
                                    <div
                                        v-for="(defect, defectIndex) in form.items[index].defects"
                                        :key="defect.process_defect_id"
                                        class="flex items-center justify-between gap-2 px-3 py-2"
                                    >
                                        <span class="min-w-0 text-sm text-slate-700">
                                            {{ item.defects[defectIndex].name }}
                                        </span>
                                        <div class="flex shrink-0 items-center gap-1.5">
                                            <button
                                                type="button"
                                                class="flex h-8 w-8 items-center justify-center rounded-lg bg-slate-100 text-base font-semibold text-slate-700 disabled:opacity-40"
                                                :disabled="Number(defect.qty) === 0"
                                                @click="adjust(index, defectIndex, -1)"
                                            >
                                                −
                                            </button>
                                            <span
                                                class="w-7 text-center text-sm font-bold text-slate-900"
                                            >
                                                {{ defect.qty }}
                                            </span>
                                            <button
                                                type="button"
                                                class="flex h-8 w-8 items-center justify-center rounded-lg bg-slate-100 text-base font-semibold text-slate-700"
                                                @click="adjust(index, defectIndex, 1)"
                                            >
                                                +
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div>
                                <div class="flex items-center justify-between">
                                    <p
                                        class="text-[10px] font-semibold uppercase tracking-wide text-slate-500"
                                    >
                                        Foto Defect
                                    </p>
                                    <span
                                        v-if="previews[index].photo"
                                        class="inline-flex items-center gap-1 text-[10px] font-semibold text-emerald-600"
                                    >
                                        <svg
                                            class="h-3 w-3"
                                            fill="none"
                                            viewBox="0 0 24 24"
                                            stroke-width="2"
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
                                    v-if="previews[index].photo"
                                    class="mt-1 flex items-center gap-3 rounded-xl bg-white p-2 ring-1 ring-slate-200"
                                >
                                    <img
                                        :src="previews[index].photo"
                                        alt="Foto defect"
                                        class="h-16 w-20 shrink-0 rounded-lg object-cover"
                                    />
                                    <div class="min-w-0 flex-1">
                                        <p
                                            class="truncate text-xs font-semibold text-slate-700"
                                        >
                                            {{ photoName(index, 'photo') }}
                                        </p>
                                        <label
                                            class="mt-1 inline-flex cursor-pointer items-center gap-1 text-xs font-semibold text-brand-700"
                                        >
                                            <input
                                                type="file"
                                                accept="image/*"
                                                class="hidden"
                                                @change="onPhoto($event, index, 'photo')"
                                            />
                                            <svg
                                                class="h-3.5 w-3.5"
                                                fill="none"
                                                viewBox="0 0 24 24"
                                                stroke-width="1.7"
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
                                            Ubah foto
                                        </label>
                                    </div>
                                </div>

                                <label
                                    v-else
                                    class="mt-1 flex h-20 cursor-pointer flex-col items-center justify-center gap-1 rounded-xl border border-dashed border-slate-300 bg-white text-xs font-medium text-slate-500 active:bg-slate-50"
                                >
                                    <input
                                        type="file"
                                        accept="image/*"
                                        capture="environment"
                                        class="hidden"
                                        @change="onPhoto($event, index, 'photo')"
                                    />
                                    <svg
                                        class="h-5 w-5 text-slate-400"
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
                                    Tambah foto defect
                                </label>
                            </div>

                            <div>
                                <label
                                    class="text-[10px] font-semibold uppercase tracking-wide text-slate-500"
                                >
                                    Action Plan
                                </label>
                                <textarea
                                    v-model="form.items[index].action_plan"
                                    rows="2"
                                    placeholder="Tindakan perbaikan…"
                                    class="mt-1 w-full rounded-xl border-slate-200 bg-white text-sm focus:border-brand-500 focus:ring-brand-500"
                                />
                            </div>

                            <div>
                                <div class="flex items-center justify-between">
                                    <p
                                        class="text-[10px] font-semibold uppercase tracking-wide text-slate-500"
                                    >
                                        Dokumentasi Action Plan
                                    </p>
                                    <span
                                        v-if="previews[index].photo_action_plan"
                                        class="inline-flex items-center gap-1 text-[10px] font-semibold text-emerald-600"
                                    >
                                        <svg
                                            class="h-3 w-3"
                                            fill="none"
                                            viewBox="0 0 24 24"
                                            stroke-width="2"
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
                                    v-if="previews[index].photo_action_plan"
                                    class="mt-1 flex items-center gap-3 rounded-xl bg-white p-2 ring-1 ring-slate-200"
                                >
                                    <img
                                        :src="previews[index].photo_action_plan"
                                        alt="Dokumentasi action plan"
                                        class="h-16 w-20 shrink-0 rounded-lg object-cover"
                                    />
                                    <div class="min-w-0 flex-1">
                                        <p
                                            class="truncate text-xs font-semibold text-slate-700"
                                        >
                                            {{ photoName(index, 'photo_action_plan') }}
                                        </p>
                                        <label
                                            class="mt-1 inline-flex cursor-pointer items-center gap-1 text-xs font-semibold text-brand-700"
                                        >
                                            <input
                                                type="file"
                                                accept="image/*"
                                                class="hidden"
                                                @change="onPhoto($event, index, 'photo_action_plan')"
                                            />
                                            Ubah foto
                                        </label>
                                    </div>
                                </div>

                                <label
                                    v-else
                                    class="mt-1 flex h-16 cursor-pointer items-center justify-center gap-1.5 rounded-xl border border-dashed border-slate-300 bg-white text-xs font-medium text-slate-500 active:bg-slate-50"
                                >
                                    <input
                                        type="file"
                                        accept="image/*"
                                        class="hidden"
                                        @change="onPhoto($event, index, 'photo_action_plan')"
                                    />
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
                                            d="M12 4.5v15m7.5-7.5h-15"
                                        />
                                    </svg>
                                    Tambah dokumentasi
                                </label>
                            </div>

                            <details class="rounded-xl bg-white ring-1 ring-slate-200">
                                <summary
                                    class="cursor-pointer px-3 py-2 text-xs font-semibold text-slate-600"
                                >
                                    Detail tindakan (opsional)
                                </summary>
                                <div class="space-y-2 border-t border-slate-100 p-3">
                                    <div>
                                        <label class="text-[10px] font-semibold uppercase tracking-wide text-slate-500">
                                            Stop line
                                        </label>
                                        <input
                                            v-model="form.items[index].stop_line_duration"
                                            type="text"
                                            placeholder="mis. 10 menit"
                                            class="mt-1 h-9 w-full rounded-lg border-slate-200 text-sm"
                                        />
                                    </div>
                                    <div>
                                        <label class="text-[10px] font-semibold uppercase tracking-wide text-slate-500">
                                            Root cause
                                        </label>
                                        <input
                                            v-model="form.items[index].root_cause"
                                            type="text"
                                            class="mt-1 h-9 w-full rounded-lg border-slate-200 text-sm"
                                        />
                                    </div>
                                    <div>
                                        <label class="text-[10px] font-semibold uppercase tracking-wide text-slate-500">
                                            Corrective
                                        </label>
                                        <input
                                            v-model="form.items[index].corrective"
                                            type="text"
                                            class="mt-1 h-9 w-full rounded-lg border-slate-200 text-sm"
                                        />
                                    </div>
                                </div>
                            </details>
                        </div>
                    </div>
                </li>
            </ul>
        </div>

        <div
            class="fixed inset-x-0 bottom-[calc(73px+env(safe-area-inset-bottom))] z-30 border-t border-slate-200 bg-white/95 backdrop-blur"
        >
            <div class="mx-auto flex w-full max-w-3xl gap-3 px-4 py-3">
                <Link
                    :href="route('rqc.history.show', session.id)"
                    class="flex h-12 flex-1 items-center justify-center gap-1.5 rounded-xl border border-slate-200 bg-white text-sm font-semibold text-slate-700 ring-1 ring-slate-200 active:bg-slate-50"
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
                            d="M6 18L18 6M6 6l12 12"
                        />
                    </svg>
                    Batal
                </Link>
                <button
                    type="button"
                    class="flex h-12 flex-1 items-center justify-center gap-1.5 rounded-xl bg-blue-700 text-sm font-semibold text-white hover:bg-blue-800 active:bg-blue-800 disabled:opacity-60"
                    :disabled="form.processing"
                    @click="submit"
                >
                    <svg
                        class="h-4 w-4"
                        fill="none"
                        viewBox="0 0 24 24"
                        stroke-width="1.8"
                        stroke="currentColor"
                    >
                        <path
                            stroke-linecap="round"
                            stroke-linejoin="round"
                            d="M17.593 3.322c.1.128.157.29.157.458v16.72a.75.75 0 01-1.166.625l-4.775-3.18a.75.75 0 00-.818 0l-4.775 3.18A.75.75 0 015.75 20.5V3.78c0-.168.058-.33.157-.458A2.25 2.25 0 018 2.25h7.5a2.25 2.25 0 012.093 1.072z"
                        />
                    </svg>
                    {{ form.processing ? 'Menyimpan…' : 'Simpan Perubahan' }}
                </button>
            </div>
        </div>
    </RovingLayout>
</template>
