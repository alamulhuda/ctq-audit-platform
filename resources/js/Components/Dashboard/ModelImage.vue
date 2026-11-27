<script setup>
defineProps({
    imageUrl: { type: String, default: null },
    name: { type: String, default: '' },
    imageClass: { type: String, default: 'h-24 w-full object-contain' },
});
</script>

<template>
    <img
        v-if="imageUrl"
        :src="imageUrl"
        :alt="name"
        :class="imageClass"
    />
    <svg
        v-else
        viewBox="0 0 120 60"
        role="img"
        :aria-label="name"
        class="text-slate-700/70"
        :class="imageClass"
    >
        <path
            fill="currentColor"
            d="M13 41c-4 0-7-2-7-6 0-3 2-5 5-6l19-4 14-9c3-2 6-3 10-3h13c4 0 7 1 10 3l15 9 9 2c4 1 6 4 6 7 0 4-3 7-8 7H13Zm6-6h72c2 0 3-1 3-2s-1-2-3-2H69c-2 0-3-1-3-3V18c0-1-1-2-2-2H55c-2 0-4 1-6 2L35 27l-16 3c-2 0-3 1-3 3 0 1 1 2 3 2Z"
        />
        <path
            fill="currentColor"
            d="M66 22h9M25 37l6-1M43 37l6-1M61 37l6-1M79 37l6-1"
            stroke="white"
            stroke-width="2"
            stroke-linecap="round"
        />
    </svg>
</template>
