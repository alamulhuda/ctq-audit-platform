<script setup>
const props = defineProps({
    defect: { type: Object, required: true },
    name: { type: String, default: 'Defect' },
    preview: { type: Object, default: () => ({}) },
    photoName: { type: Object, default: () => ({}) },
    photoMeta: { type: Object, default: () => ({}) },
});

const emit = defineEmits(['photo-selected', 'photo-removed']);

function pick(event, field) {
    emit('photo-selected', event, field);
}

function remove(field) {
    emit('photo-removed', field);
}
</script>

<template>
    <div class="space-y-4 rounded-2xl border border-slate-200 bg-slate-50/60 p-3">
        <div class="flex items-center justify-between gap-2">
            <p
                class="min-w-0 truncate text-xs font-bold uppercase tracking-wide text-slate-700"
            >
                {{ name }}
            </p>
            <span
                class="shrink-0 rounded-full bg-red-50 px-2 py-0.5 text-[10px] font-bold text-red-600"
            >
                {{ defect.qty }} defect
            </span>
        </div>

        <div>
            <div class="flex items-center justify-between">
                <span
                    class="text-[11px] font-bold uppercase tracking-wide text-slate-600"
                >
                    Foto Bukti Defect
                </span>
                <span
                    v-if="preview.photo"
                    class="text-[10px] font-semibold text-emerald-600"
                >
                    Terlampir
                </span>
            </div>

            <div
                v-if="preview.photo"
                class="mt-2 overflow-hidden rounded-2xl bg-white ring-1 ring-slate-200"
            >
                <div class="relative h-40 w-full bg-slate-900">
                    <img
                        :src="preview.photo"
                        alt="Foto bukti defect"
                        class="h-full w-full object-cover"
                    />
                    <span
                        v-if="photoMeta.photo"
                        class="absolute bottom-3 right-3 rounded-md bg-black/60 px-2 py-1 text-[10px] font-medium text-white backdrop-blur"
                    >
                        {{ photoMeta.photo }}
                    </span>
                </div>
                <div
                    class="flex items-center justify-between gap-3 px-3 py-2.5"
                >
                    <p
                        class="min-w-0 truncate text-xs font-semibold text-slate-700"
                    >
                        {{ photoName.photo || 'Foto defect' }}
                    </p>
                    <div class="flex shrink-0 items-center gap-1.5">
                        <label
                            class="cursor-pointer rounded-lg bg-slate-100 px-2.5 py-1.5 text-[11px] font-semibold text-slate-700 active:bg-slate-200"
                        >
                            <input
                                type="file"
                                accept="image/*"
                                capture="environment"
                                class="hidden"
                                @change="pick($event, 'photo')"
                            />
                            Ganti Foto
                        </label>
                        <button
                            type="button"
                            class="rounded-lg px-1.5 py-1.5 text-[11px] font-semibold text-red-500 active:bg-red-50"
                            @click="remove('photo')"
                        >
                            Hapus
                        </button>
                    </div>
                </div>
            </div>

            <label
                v-else
                class="mt-2 flex h-24 cursor-pointer flex-col items-center justify-center gap-1.5 rounded-2xl border border-dashed border-slate-300 bg-white text-slate-500 active:bg-slate-50"
            >
                <input
                    type="file"
                    accept="image/*"
                    capture="environment"
                    class="hidden"
                    @change="pick($event, 'photo')"
                />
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
                class="text-[11px] font-bold uppercase tracking-wide text-slate-600"
            >
                Action Plan
                <span class="text-red-500">*</span>
            </label>
            <textarea
                v-model="defect.action_plan"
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
                    <span class="font-medium normal-case text-slate-400">
                        (opsional)
                    </span>
                </span>
                <span
                    v-if="preview.photo_action_plan"
                    class="text-[10px] font-semibold text-emerald-600"
                >
                    Terlampir
                </span>
            </div>

            <div
                v-if="preview.photo_action_plan"
                class="mt-2 overflow-hidden rounded-2xl bg-white ring-1 ring-slate-200"
            >
                <div class="relative h-36 w-full bg-slate-900">
                    <img
                        :src="preview.photo_action_plan"
                        alt="Dokumentasi action plan"
                        class="h-full w-full object-cover"
                    />
                    <span
                        v-if="photoMeta.photo_action_plan"
                        class="absolute bottom-3 right-3 rounded-md bg-black/60 px-2 py-1 text-[10px] font-medium text-white backdrop-blur"
                    >
                        {{ photoMeta.photo_action_plan }}
                    </span>
                </div>
                <div
                    class="flex items-center justify-between gap-3 px-3 py-2.5"
                >
                    <p
                        class="min-w-0 truncate text-xs font-semibold text-slate-700"
                    >
                        {{
                            photoName.photo_action_plan ||
                            'Dokumentasi action plan'
                        }}
                    </p>
                    <div class="flex shrink-0 items-center gap-1.5">
                        <label
                            class="cursor-pointer rounded-lg bg-slate-100 px-2.5 py-1.5 text-[11px] font-semibold text-slate-700 active:bg-slate-200"
                        >
                            <input
                                type="file"
                                accept="image/*"
                                class="hidden"
                                @change="pick($event, 'photo_action_plan')"
                            />
                            Ganti Foto
                        </label>
                        <button
                            type="button"
                            class="rounded-lg px-1.5 py-1.5 text-[11px] font-semibold text-red-500 active:bg-red-50"
                            @click="remove('photo_action_plan')"
                        >
                            Hapus
                        </button>
                    </div>
                </div>
            </div>

            <label
                v-else
                class="mt-2 flex h-20 cursor-pointer items-center justify-center gap-2 rounded-2xl border border-dashed border-slate-300 bg-white text-xs font-medium text-slate-500 active:bg-slate-50"
            >
                <input
                    type="file"
                    accept="image/*"
                    class="hidden"
                    @change="pick($event, 'photo_action_plan')"
                />
                <span>Tambah dokumentasi</span>
            </label>
        </div>

        <div class="grid gap-3">
            <div>
                <label
                    class="text-[11px] font-bold uppercase tracking-wide text-slate-600"
                >
                    Stop Line
                    <span class="font-medium normal-case text-slate-400">
                        (durasi)
                    </span>
                </label>
                <input
                    v-model="defect.stop_line_duration"
                    type="text"
                    placeholder="mis. 10 menit"
                    class="mt-2 h-11 w-full rounded-xl border-slate-200 bg-white text-sm text-slate-800 placeholder:text-slate-400 focus:border-brand-500 focus:ring-brand-500"
                />
            </div>

            <div>
                <label
                    class="text-[11px] font-bold uppercase tracking-wide text-slate-600"
                >
                    Root Cause
                    <span class="font-medium normal-case text-slate-400">
                        (penyebab)
                    </span>
                    <span class="text-red-500">*</span>
                </label>
                <input
                    v-model="defect.root_cause"
                    type="text"
                    list="rqc-root-cause-options"
                    placeholder="Pilih atau tulis penyebab…"
                    class="mt-2 h-11 w-full rounded-xl border-slate-200 bg-slate-50 text-sm text-slate-800 placeholder:text-slate-400 focus:border-brand-500 focus:ring-brand-500"
                />
            </div>

            <div>
                <label
                    class="text-[11px] font-bold uppercase tracking-wide text-slate-600"
                >
                    Corrective
                    <span class="font-medium normal-case text-slate-400">
                        (opsional)
                    </span>
                </label>
                <input
                    v-model="defect.corrective"
                    type="text"
                    placeholder="Tindakan pencegahan berulang…"
                    class="mt-2 h-11 w-full rounded-xl border-slate-200 bg-white text-sm text-slate-800 placeholder:text-slate-400 focus:border-brand-500 focus:ring-brand-500"
                />
            </div>
        </div>
    </div>
</template>
