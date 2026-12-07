<script setup>
import UserProfileBadge from '@/Components/UserProfileBadge.vue';
</script>

<template>
    <header class="bg-[#2f7ed8]">
        <div
            class="mx-auto flex max-w-[1600px] items-center justify-between gap-4 px-4 py-2 sm:px-8"
        >
            <img
                src="/images/ap-logo-white.png"
                alt="AP"
                class="h-10 w-10 shrink-0 object-contain sm:h-12 sm:w-12"
            />
            <h1
                class="flex-1 text-center text-2xl font-black uppercase tracking-wide text-white drop-shadow sm:text-4xl lg:text-5xl"
            >
                CTQ Audit Dashboard
            </h1>
            <div class="flex shrink-0 items-center gap-3">
                <img
                    src="/images/adidas-logo.png"
                    alt="adidas"
                    class="h-7 w-auto shrink-0 sm:h-9"
                />
                <UserProfileBadge variant="dark" />
            </div>
        </div>
    </header>
</template>
