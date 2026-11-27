<script setup>
import { checkingTimeLabel, formatNumber } from '@/Support/dashboard';
import { onBeforeUnmount, onMounted } from 'vue';

defineProps({
    open: { type: Boolean, default: false },
    findings: { type: Array, default: () => [] },
    areaName: { type: String, default: 'Area' },
});

const emit = defineEmits(['close']);

function onKeydown(event) {
    if (event.key === 'Escape') {
        emit('close');
    }
}

onMounted(() => document.addEventListener('keydown', onKeydown));
onBeforeUnmount(() => document.removeEventListener('keydown', onKeydown));
</script>

<template>
    <Teleport to="body">
        <div
            v-if="open"
            class="fixed inset-0 z-50 flex items-start justify-center overflow-y-auto bg-slate-900/60 p-4 sm:p-8"
            @click.self="emit('close')"
        >
            <div class="w-full max-w-3xl rounded-xl bg-white shadow-2xl">
                <div class="flex items-start justify-between gap-4 border-b border-slate-200 px-5 py-4">
                    <div>
                        <h3 class="text-lg font-black uppercase tracking-wide text-slate-800">
                            Immediate Action · {{ areaName }}
                        </h3>
                        <p class="mt-0.5 text-xs text-slate-500">
                            Temuan defect terbaru beserta root cause dan action plan.
                        </p>
                    </div>
                    <button
                        type="button"
                        class="rounded-md p-2 text-slate-400 transition hover:bg-slate-100 hover:text-slate-700"
                        aria-label="Tutup"
                        @click="emit('close')"
                    >
                        <svg class="h-5 w-5" viewBox="0 0 20 20" fill="currentColor">
                            <path
                                fill-rule="evenodd"
                                d="M4.293 4.293a1 1 0 011.414 0L10 8.586l4.293-4.293a1 1 0 111.414 1.414L11.414 10l4.293 4.293a1 1 0 01-1.414 1.414L10 11.414l-4.293 4.293a1 1 0 01-1.414-1.414L8.586 10 4.293 5.707a1 1 0 010-1.414z"
                                clip-rule="evenodd"
                            />
                        </svg>
                    </button>
                </div>

                <div v-if="findings.length === 0" class="px-5 py-12 text-center text-sm text-slate-500">
                    Belum ada temuan defect pada area dan rentang ini.
                </div>

                <ul v-else class="max-h-[70vh] divide-y divide-slate-100 overflow-y-auto">
                    <li v-for="finding in findings" :key="finding.id" class="px-5 py-4">
                        <div class="flex flex-wrap items-start justify-between gap-2">
                            <div>
                                <p class="text-sm font-bold text-slate-900">
                                    {{ finding.process }}
                                </p>
                                <p class="mt-0.5 text-xs text-slate-500">
                                    {{ finding.inspected_date }} ·
                                    {{ checkingTimeLabel(finding.checking_time) }}
                                    · {{ finding.cell }}
                                    <span v-if="finding.po_number">· PO {{ finding.po_number }}</span>
                                </p>
                            </div>
                            <span class="rounded-full bg-red-50 px-2.5 py-1 text-xs font-bold text-red-700">
                                {{ formatNumber(finding.qty_defect) }} / {{ formatNumber(finding.qty_check) }} defect
                            </span>
                        </div>

                        <div class="mt-2 flex flex-wrap gap-1.5">
                            <span
                                v-for="defect in finding.defects"
                                :key="defect.id"
                                class="rounded-full bg-amber-50 px-2 py-0.5 text-[11px] font-semibold text-amber-800"
                            >
                                {{ defect.name }} ({{ defect.qty }})
                            </span>
                        </div>

                        <dl class="mt-3 grid gap-2 text-xs text-slate-600 sm:grid-cols-2">
                            <div v-if="finding.root_cause">
                                <dt class="font-semibold text-slate-700">Root cause</dt>
                                <dd>{{ finding.root_cause }}</dd>
                            </div>
                            <div v-if="finding.action_plan">
                                <dt class="font-semibold text-slate-700">Action plan</dt>
                                <dd>{{ finding.action_plan }}</dd>
                            </div>
                            <div v-if="finding.corrective">
                                <dt class="font-semibold text-slate-700">Corrective</dt>
                                <dd>{{ finding.corrective }}</dd>
                            </div>
                            <div v-if="finding.stop_line_duration">
                                <dt class="font-semibold text-slate-700">Stop line</dt>
                                <dd>{{ finding.stop_line_duration }}</dd>
                            </div>
                        </dl>

                        <div
                            v-if="finding.photo_url || finding.photo_action_plan_url"
                            class="mt-2 flex flex-wrap gap-3 text-xs font-semibold text-brand-700"
                        >
                            <a
                                v-if="finding.photo_url"
                                :href="finding.photo_url"
                                target="_blank"
                                rel="noopener"
                                class="hover:text-brand-900"
                            >
                                Foto defect
                            </a>
                            <a
                                v-if="finding.photo_action_plan_url"
                                :href="finding.photo_action_plan_url"
                                target="_blank"
                                rel="noopener"
                                class="hover:text-brand-900"
                            >
                                Foto action plan
                            </a>
                        </div>
                    </li>
                </ul>
            </div>
        </div>
    </Teleport>
</template>
