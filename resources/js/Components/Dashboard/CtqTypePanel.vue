<script setup>
import { queryFromFilters } from '@/Support/dashboard';
import { Link } from '@inertiajs/vue3';

const props = defineProps({
    types: { type: Array, required: true },
    filters: { type: Object, required: true },
});

function href(type) {
    return route('dashboard.ctq', {
        ctqType: type.id,
        ...queryFromFilters(props.filters),
    });
}
</script>

<template>
    <section class="flex h-full min-h-0 flex-col gap-1 overflow-y-auto">
        <Link
            v-for="type in types"
            :key="type.id"
            :href="href(type)"
            class="w-full break-words rounded-md bg-[#dcfce7] px-1.5 py-2 text-center text-[14px] font-black uppercase leading-tight tracking-wide text-[#15803d] shadow-sm transition hover:bg-[#bbf7d0]"
            :title="`Lihat proses ${type.name} per area`"
        >
            {{ type.name }}
        </Link>
    </section>
</template>
