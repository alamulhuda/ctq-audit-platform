<script setup>
import ModelImage from '@/Components/Dashboard/ModelImage.vue';
import UserProfileBadge from '@/Components/UserProfileBadge.vue';
import { Head, Link } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';

const props = defineProps({
    models: { type: Array, required: true },
});

const INTERVAL = 20000;
const perPage = 12;
const page = ref(0);
const auto = ref(true);
const progress = ref(0);
const now = ref(new Date());
let pageTimer = null;
let clockTimer = null;
let elapsed = 0;

const pages = computed(() => {
    const chunks = [];
    for (let index = 0; index < props.models.length; index += perPage) {
        chunks.push(props.models.slice(index, index + perPage));
    }
    return chunks.length > 0 ? chunks : [[]];
});

const currentModels = computed(() => pages.value[page.value] ?? []);

const clockLabel = computed(() =>
    now.value.toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' }),
);
const dateLabel = computed(() =>
    now.value.toLocaleDateString('id-ID', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' }),
);

function passRateLabel(model) {
    return model.total_pass_rate === null || model.total_pass_rate === undefined
        ? '—'
        : `${(model.total_pass_rate * 100).toFixed(2)}%`;
}

function passRateClass(model) {
    if (model.total_pass_rate === null || model.total_pass_rate === undefined) return 'text-slate-300';
    if (model.total_pass_rate >= 0.95) return 'text-emerald-600';
    if (model.total_pass_rate >= 0.8) return 'text-amber-600';
    return 'text-rose-600';
}

function goTo(next) {
    const last = pages.value.length - 1;
    page.value = next < 0 ? last : next > last ? 0 : next;
    elapsed = 0;
    progress.value = 0;
}

watch(auto, () => {
    elapsed = 0;
    progress.value = 0;
});

onMounted(() => {
    pageTimer = setInterval(() => {
        if (!auto.value || pages.value.length <= 1) return;
        elapsed += 100;
        progress.value = Math.min(100, (elapsed / INTERVAL) * 100);
        if (elapsed >= INTERVAL) goTo(page.value + 1);
    }, 100);
    clockTimer = setInterval(() => {
        now.value = new Date();
    }, 30000);
});

onBeforeUnmount(() => {
    clearInterval(pageTimer);
    clearInterval(clockTimer);
});
</script>

<template>
    <Head title="CTQ Audit Dashboard" />

    <div class="flex h-screen w-screen flex-col overflow-hidden bg-gradient-to-br from-slate-50 via-white to-blue-50/40 text-slate-900">
        <!-- Header -->
        <header class="flex-none border-b border-slate-200/70 bg-white/80 backdrop-blur">
            <div class="flex items-center justify-between gap-4 px-6 py-3">
                <div class="flex items-center gap-3">
                    <div class="flex size-11 items-center justify-center rounded-xl bg-[#2f7ed8] shadow-sm shadow-blue-500/30">
                        <img src="/images/ap-logo-white.png" alt="AP" class="size-7 object-contain" />
                    </div>
                    <div class="leading-tight">
                        <h1 class="text-xl font-bold tracking-tight text-slate-900 sm:text-2xl">CTQ Audit Dashboard</h1>
                        <p class="text-xs text-slate-500 sm:text-sm">Pilih model untuk melihat detail pass rate RQC &amp; TQC</p>
                    </div>
                </div>

                <div class="flex items-center gap-5">
                    <div class="hidden text-right leading-tight md:block">
                        <div class="text-2xl font-semibold tabular-nums tracking-tight text-slate-900">{{ clockLabel }}</div>
                        <div class="text-xs capitalize text-slate-500">{{ dateLabel }}</div>
                    </div>
                    <div class="hidden h-10 w-px bg-slate-200 md:block" />
                    <img src="/images/adidas-logo.png" alt="adidas" class="h-8 w-auto opacity-90 invert" />
                    <UserProfileBadge />
                </div>
            </div>
        </header>

        <!-- Grid model -->
        <main class="min-h-0 flex-1 overflow-y-auto px-6 py-5">
            <div v-if="models.length === 0" class="flex h-full items-center justify-center">
                <div class="rounded-2xl bg-white p-10 text-center shadow-sm ring-1 ring-slate-200">
                    <p class="text-lg font-semibold text-slate-800">Belum ada model aktif.</p>
                    <p class="mt-1 text-sm text-slate-500">Tambahkan model dan setup CTQ di panel admin.</p>
                </div>
            </div>

            <transition-group
                v-else
                tag="div"
                class="grid grid-cols-[repeat(auto-fill,minmax(240px,1fr))] gap-5"
                enter-active-class="transition duration-500 ease-out"
                enter-from-class="translate-y-3 opacity-0"
                enter-to-class="translate-y-0 opacity-100"
            >
                <Link
                    v-for="(model, idx) in currentModels"
                    :key="`${page}-${model.id}`"
                    :href="route('dashboard', { model_id: model.id })"
                    class="group flex flex-col overflow-hidden rounded-2xl bg-white shadow-[0_1px_2px_rgba(15,23,42,0.04),0_8px_24px_-12px_rgba(15,23,42,0.12)] ring-1 ring-slate-200/80 transition duration-300 hover:-translate-y-1 hover:shadow-[0_2px_4px_rgba(15,23,42,0.05),0_20px_40px_-16px_rgba(37,99,235,0.28)] hover:ring-blue-200"
                    :style="{ transitionDelay: `${idx * 40}ms` }"
                >
                    <!-- Foto -->
                    <div
                        class="relative flex aspect-[16/10] items-center justify-center overflow-hidden bg-gradient-to-br from-sky-100 via-blue-50 to-indigo-100 p-5"
                    >
                        <ModelImage
                            :image-url="model.image_url"
                            :name="model.name"
                            image-class="h-full w-full object-contain drop-shadow-[0_12px_16px_rgba(15,23,42,0.18)] transition duration-500 group-hover:scale-105 group-hover:-rotate-2"
                        />
                    </div>

                    <!-- Info bersih: Nama Model + Total Pass Rate -->
                    <div class="flex items-center justify-between gap-3 px-4 py-3.5">
                        <h2 class="truncate text-base font-bold tracking-tight text-slate-900">
                            {{ model.name }}
                        </h2>
                        <div class="shrink-0 text-right leading-none">
                            <div class="text-xl font-bold tabular-nums tracking-tight" :class="passRateClass(model)">
                                {{ passRateLabel(model) }}
                            </div>
                            <div class="mt-1 text-[10px] font-medium uppercase tracking-wider text-slate-400">
                                Total Pass Rate
                            </div>
                        </div>
                    </div>
                </Link>
            </transition-group>
        </main>

        <!-- Footer -->
        <footer class="relative flex-none border-t border-slate-200/70 bg-white/80 backdrop-blur">
            <div
                v-if="auto && pages.length > 1"
                class="absolute inset-x-0 top-0 h-0.5 bg-slate-100"
            >
                <div class="h-full bg-[#2f7ed8] transition-[width] duration-100 ease-linear" :style="{ width: `${progress}%` }" />
            </div>

            <div class="flex items-center justify-between gap-3 px-6 py-2.5">
                <div class="flex items-center gap-1.5">
                    <button
                        type="button"
                        class="flex size-8 items-center justify-center rounded-lg text-slate-600 ring-1 ring-slate-200 transition hover:bg-slate-50 disabled:opacity-40"
                        :disabled="pages.length <= 1"
                        aria-label="Halaman sebelumnya"
                        @click="goTo(page - 1)"
                    >
                        ‹
                    </button>
                    <button
                        type="button"
                        class="flex size-8 items-center justify-center rounded-lg text-[10px] text-slate-600 ring-1 ring-slate-200 transition hover:bg-slate-50"
                        :aria-label="auto ? 'Hentikan halaman otomatis' : 'Mulai halaman otomatis'"
                        @click="auto = !auto"
                    >
                        {{ auto ? '❚❚' : '▶' }}
                    </button>
                    <button
                        type="button"
                        class="flex size-8 items-center justify-center rounded-lg text-slate-600 ring-1 ring-slate-200 transition hover:bg-slate-50 disabled:opacity-40"
                        :disabled="pages.length <= 1"
                        aria-label="Halaman berikutnya"
                        @click="goTo(page + 1)"
                    >
                        ›
                    </button>
                </div>

                <div class="flex items-center gap-1.5">
                    <button
                        v-for="(_, i) in pages"
                        :key="i"
                        type="button"
                        class="h-1.5 rounded-full transition-all"
                        :class="i === page ? 'w-6 bg-[#2f7ed8]' : 'w-1.5 bg-slate-300 hover:bg-slate-400'"
                        :aria-label="`Halaman ${i + 1}`"
                        @click="goTo(i)"
                    />
                    <span class="ml-2 text-xs text-slate-500">
                        {{ auto && pages.length > 1 ? 'Maju setiap 20 detik' : `Halaman ${page + 1} dari ${pages.length}` }}
                    </span>
                </div>

                <Link
                    :href="route('logout')"
                    method="post"
                    as="button"
                    class="rounded-lg px-3 py-1.5 text-xs font-medium text-slate-600 ring-1 ring-slate-200 transition hover:bg-rose-50 hover:text-rose-600 hover:ring-rose-200"
                >
                    Keluar
                </Link>
            </div>
        </footer>
    </div>
</template>
