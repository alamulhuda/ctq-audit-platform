<script setup>
import Card from '@/Components/ui/Card.vue';
import Skeleton from '@/Components/ui/Skeleton.vue';
</script>

<template>
    <div class="space-y-6" aria-busy="true" aria-label="Memuat halaman">
        <!-- Header Skeleton -->
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div class="space-y-2">
                <Skeleton class="h-7 w-56" />
                <Skeleton class="h-4 w-80 max-w-full" />
            </div>
            <div class="flex items-center gap-2">
                <Skeleton class="h-9 w-28 rounded-md" />
                <Skeleton class="h-9 w-36 rounded-md" />
            </div>
        </div>

        <!-- Summary / KPI Skeleton -->
        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <Card v-for="n in 4" :key="n" class="p-4">
                <div class="flex items-center justify-between">
                    <Skeleton class="h-3.5 w-24" />
                    <Skeleton class="size-4 rounded-full" />
                </div>
                <Skeleton class="mt-3 h-7 w-20" />
                <Skeleton class="mt-2 h-3 w-32" />
            </Card>
        </div>

        <!-- Table / Main Content Card Skeleton -->
        <Card class="overflow-hidden">
            <div class="flex flex-wrap items-center gap-2 border-b border-border px-4 py-3">
                <Skeleton class="h-9 w-56" />
                <Skeleton class="h-9 w-36" />
                <Skeleton class="h-9 w-36" />
                <Skeleton class="h-9 w-9" />
            </div>
            <div class="divide-y divide-border/70">
                <div
                    v-for="row in 6"
                    :key="row"
                    class="grid grid-cols-12 items-center gap-4 px-4 py-3.5"
                >
                    <Skeleton class="col-span-2 h-4 w-24" />
                    <Skeleton class="col-span-3 h-4 w-full" />
                    <Skeleton class="col-span-2 h-5 w-16 rounded-full" />
                    <Skeleton class="col-span-3 h-4 w-4/5" />
                    <div class="col-span-2 flex justify-end gap-2">
                        <Skeleton class="h-6 w-14 rounded-full" />
                        <Skeleton class="size-6 rounded-md" />
                    </div>
                </div>
            </div>
        </Card>
    </div>
</template>
