<script setup>
import { queryFromFilters } from '@/Support/dashboard';
import { router } from '@inertiajs/vue3';

const props = defineProps({
    filters: { type: Object, required: true },
    types: { type: Array, required: true },
    routeName: { type: String, default: 'dashboard' },
});

function select(typeId) {
    const next = Number(props.filters.ctq_type_id) === typeId ? null : typeId;

    router.get(
        route(props.routeName),
        queryFromFilters(props.filters, { ctq_type_id: next }),
        { preserveScroll: true, preserveState: true, replace: true },
    );
}
</script>

<template>
    <section class="flex h-full min-h-0 flex-col gap-1 overflow-y-auto">
        <button
            v-for="type in types"
            :key="type.id"
            type="button"
            class="w-full break-words rounded-md px-1.5 py-2 text-center text-[14px] font-black uppercase leading-tight tracking-wide shadow-sm transition"
            :class="
                Number(filters.ctq_type_id) === type.id
                    ? 'bg-[#22c55e] text-white'
                    : 'bg-[#dcfce7] text-[#15803d] hover:bg-[#bbf7d0]'
            "
            @click="select(type.id)"
        >
            {{ type.name }}
        </button>
    </section>
</template>
