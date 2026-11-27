<script setup>
import AuditTopBar from '@/Components/Dashboard/AuditTopBar.vue';
import ModelImage from '@/Components/Dashboard/ModelImage.vue';
import { formatDateShort } from '@/Support/dashboard';
import { Head, Link } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';

const props = defineProps({
    models: { type: Array, required: true },
});

const perPage = 18;
const page = ref(0);
const auto = ref(true);
let timer = null;

const pages = computed(() => {
    const chunks = [];

    for (let index = 0; index < props.models.length; index += perPage) {
        chunks.push(props.models.slice(index, index + perPage));
    }

    return chunks.length > 0 ? chunks : [[]];
});

const currentModels = computed(() => pages.value[page.value] ?? []);

function goTo(next) {
    const last = pages.value.length - 1;
    page.value = next < 0 ? last : next > last ? 0 : next;
}

function restartTimer() {
    if (timer) {
        clearInterval(timer);
    }

    timer = setInterval(() => {
        if (auto.value && pages.value.length > 1) {
            goTo(page.value + 1);
        }
    }, 20000);
}

onMounted(restartTimer);
onBeforeUnmount(() => {
    if (timer) {
        clearInterval(timer);
    }
});
</script>

<template>
    <Head title="CTQ Audit Dashboard" />

    <div class="flex h-screen w-screen flex-col overflow-hidden bg-[#eef2f7]">
        <AuditTopBar />

        <main class="min-h-0 flex-1 px-2 py-2 sm:px-4">
            <div
                v-if="models.length === 0"
                class="flex h-full items-center justify-center"
            >
                <div class="rounded-xl bg-white p-8 text-center shadow-sm">
                    <p class="text-lg font-bold text-slate-800">Belum ada model aktif.</p>
                    <p class="mt-1 text-sm text-slate-500">
                        Tambahkan model dan setup CTQ di panel admin.
                    </p>
                </div>
            </div>

            <div
                v-else
                class="grid h-full grid-cols-6 grid-rows-3 gap-2"
            >
                <Link
                    v-for="model in currentModels"
                    :key="model.id"
                    :href="route('dashboard', { model_id: model.id })"
                    class="group flex h-full min-h-0 flex-col overflow-hidden rounded-lg shadow-md ring-1 ring-black/5 transition hover:-translate-y-0.5 hover:shadow-xl"
                >
                    <div
                        class="flex min-h-0 flex-1 items-center justify-center bg-[#5b9bd5] p-1.5"
                    >
                        <ModelImage
                            :image-url="model.image_url"
                            :name="model.name"
                            image-class="h-full w-full object-contain drop-shadow"
                        />
                    </div>
                    <div class="flex-none bg-[#cfe3fb] px-1.5 py-1 text-center">
                        <p class="truncate text-xs font-black uppercase leading-tight tracking-wide text-slate-900">
                            {{ model.name }}
                        </p>
                        <p class="truncate text-[9px] font-medium leading-tight text-slate-600">
                            {{ model.process_count }} proses
                            <span v-if="model.areas.length">· {{ model.areas.join(', ') }}</span>
                        </p>
                        <p class="truncate text-[8px] leading-tight text-slate-500">
                            {{ model.last_inspected_date ? `RQC ${formatDateShort(model.last_inspected_date)}` : 'Belum ada RQC' }}
                        </p>
                    </div>
                </Link>
            </div>
        </main>

        <footer class="flex-none bg-black px-3 py-2 text-white">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div class="flex items-center gap-1.5">
                    <button
                        type="button"
                        class="flex h-8 w-8 items-center justify-center rounded-md bg-slate-700 text-base font-bold transition hover:bg-slate-600 disabled:opacity-40"
                        :disabled="pages.length <= 1"
                        aria-label="Halaman sebelumnya"
                        @click="goTo(page - 1)"
                    >
                        ‹
                    </button>
                    <button
                        type="button"
                        class="flex h-8 w-8 items-center justify-center rounded-md bg-slate-700 text-xs transition hover:bg-slate-600"
                        :aria-label="auto ? 'Hentikan halaman otomatis' : 'Mulai halaman otomatis'"
                        @click="auto = !auto"
                    >
                        {{ auto ? '❚❚' : '▶' }}
                    </button>
                    <button
                        type="button"
                        class="flex h-8 w-8 items-center justify-center rounded-md bg-slate-700 text-base font-bold transition hover:bg-slate-600 disabled:opacity-40"
                        :disabled="pages.length <= 1"
                        aria-label="Halaman berikutnya"
                        @click="goTo(page + 1)"
                    >
                        ›
                    </button>
                </div>

                <p class="text-[11px] font-medium text-slate-300 sm:text-xs">
                    Halaman {{ page + 1 }} dari {{ pages.length }}
                    <span class="mx-2 text-slate-500">·</span>
                    {{ auto ? 'Maju setiap 20 detik' : 'Halaman otomatis berhenti' }}
                </p>

                <Link
                    :href="route('logout')"
                    method="post"
                    as="button"
                    class="rounded-md bg-slate-800 px-3 py-1.5 text-[11px] font-bold uppercase tracking-wide text-white transition hover:bg-slate-700"
                >
                    Keluar
                </Link>
            </div>
        </footer>
    </div>
</template>
