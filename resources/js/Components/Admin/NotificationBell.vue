<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { router } from '@inertiajs/vue3';
import { PopoverContent, PopoverPortal, PopoverRoot, PopoverTrigger } from 'reka-ui';
import { Bell, CheckCheck, ClipboardCheck } from 'lucide-vue-next';
import axios from 'axios';
import Badge from '@/Components/ui/Badge.vue';
import Button from '@/Components/ui/Button.vue';
import Skeleton from '@/Components/ui/Skeleton.vue';

const emit = defineEmits(['new-notification']);

const open = ref(false);
const unreadCount = ref(0);
const items = ref([]);
const loading = ref(false);
const hasUnreadDanger = computed(() => items.value.some((i) => !i.read && i.severity === 'danger'));
let latestSeenId = null;
let pollTimer = null;

async function fetchNotifications(silent = false) {
    if (!silent) loading.value = true;
    try {
        const { data } = await axios.get('/admin-v2/notifications');
        const nextItems = data.items ?? [];
        const newest = nextItems[0];

        if (latestSeenId !== null && newest && newest.id !== latestSeenId && !newest.read) {
            emit('new-notification', newest);
        }

        if (newest) {
            latestSeenId = newest.id;
        }

        unreadCount.value = Number(data.unread_count ?? 0);
        items.value = nextItems;
    } catch {
        // Abaikan error jaringan sementara saat polling
    } finally {
        if (!silent) loading.value = false;
    }
}

async function openNotification(item) {
    if (!item.read) {
        item.read = true;
        unreadCount.value = Math.max(0, unreadCount.value - 1);
        try {
            await axios.post(`/admin-v2/notifications/${item.id}/read`);
        } catch {
            // abaikan
        }
    }

    open.value = false;

    if (item.inspection_id) {
        router.visit(`/admin-v2/rqc-inspections/${item.inspection_id}`);
    }
}

async function markAllRead() {
    unreadCount.value = 0;
    items.value = items.value.map((i) => ({ ...i, read: true }));
    try {
        await axios.post('/admin-v2/notifications/read-all');
    } catch {
        // abaikan
    }
}

onMounted(() => {
    fetchNotifications(false);
    pollTimer = setInterval(() => fetchNotifications(true), 30000);
});

onBeforeUnmount(() => {
    clearInterval(pollTimer);
});
</script>

<template>
    <PopoverRoot v-model:open="open">
        <PopoverTrigger as-child>
            <Button
                variant="ghost"
                size="icon"
                class="relative size-8"
                :class="unreadCount > 0 && !open && (hasUnreadDanger ? 'text-destructive' : 'text-primary')"
                title="Notifikasi RQC"
            >
                <Bell class="size-4" :class="unreadCount > 0 && !open && 'animate-bell-ring'" />
                <span v-if="unreadCount > 0" class="absolute -right-0.5 -top-0.5 flex h-4 min-w-[16px] items-center justify-center">
                    <span
                        class="absolute inline-flex h-full w-full animate-ping rounded-full opacity-75"
                        :class="hasUnreadDanger ? 'bg-destructive' : 'bg-primary'"
                    />
                    <span
                        class="relative inline-flex h-4 min-w-[16px] items-center justify-center rounded-full px-1 text-[10px] font-bold leading-none text-white shadow-sm"
                        :class="hasUnreadDanger ? 'bg-destructive' : 'bg-primary'"
                    >
                        {{ unreadCount > 9 ? '9+' : unreadCount }}
                    </span>
                </span>
            </Button>
        </PopoverTrigger>

        <PopoverPortal>
            <PopoverContent
                align="end"
                :side-offset="8"
                class="admin-content z-50 w-96 max-w-[calc(100vw-2rem)] overflow-hidden rounded-xl border border-border bg-popover text-popover-foreground shadow-xl data-[state=open]:animate-in data-[state=closed]:animate-out data-[state=closed]:fade-out-0 data-[state=open]:fade-in-0 data-[state=closed]:zoom-out-95 data-[state=open]:zoom-in-95"
            >
                <div class="flex items-center justify-between border-b border-border px-4 py-3">
                    <div class="flex items-center gap-2">
                        <span class="text-sm font-semibold text-foreground">Notifikasi</span>
                        <Badge v-if="unreadCount > 0" variant="destructive">{{ unreadCount }} baru</Badge>
                    </div>
                    <button
                        v-if="unreadCount > 0"
                        type="button"
                        class="inline-flex items-center gap-1 text-xs font-medium text-primary hover:underline"
                        @click="markAllRead"
                    >
                        <CheckCheck class="size-3.5" />
                        Tandai semua dibaca
                    </button>
                </div>

                <div class="max-h-96 divide-y divide-border/70 overflow-y-auto">
                    <template v-if="loading && !items.length">
                        <div v-for="n in 3" :key="n" class="flex items-start gap-3 px-4 py-3">
                            <Skeleton class="mt-1.5 size-2 shrink-0 rounded-full" />
                            <div class="flex-1 space-y-2">
                                <div class="flex items-center justify-between gap-2">
                                    <Skeleton class="h-3.5 w-36" />
                                    <Skeleton class="h-3 w-14" />
                                </div>
                                <Skeleton class="h-3 w-4/5" />
                            </div>
                        </div>
                    </template>

                    <button
                        v-for="item in items"
                        :key="item.id"
                        type="button"
                        class="flex w-full items-start gap-3 px-4 py-3 text-left transition-colors hover:bg-accent/60"
                        :class="!item.read && 'bg-primary/5'"
                        @click="openNotification(item)"
                    >
                        <span
                            class="mt-1.5 size-2 shrink-0 rounded-full"
                            :class="
                                item.severity === 'danger'
                                    ? 'bg-destructive'
                                    : item.severity === 'warning'
                                        ? 'bg-amber-500'
                                        : item.read
                                            ? 'bg-muted-foreground/30'
                                            : 'bg-primary'
                            "
                        />
                        <div class="min-w-0 flex-1">
                            <div class="flex items-center justify-between gap-2">
                                <span class="truncate text-xs font-semibold text-foreground">{{ item.title }}</span>
                                <span class="shrink-0 text-[11px] text-muted-foreground">{{ item.relative }}</span>
                            </div>
                            <p class="mt-0.5 text-xs text-muted-foreground">{{ item.message }}</p>
                            <div v-if="item.has_stop_line || item.is_overflow" class="mt-1.5 flex flex-wrap gap-1">
                                <Badge v-if="item.has_stop_line" variant="destructive">Stop Line</Badge>
                                <Badge v-if="item.is_overflow" variant="warning">Target &gt; 2 sesi</Badge>
                            </div>
                        </div>
                    </button>

                    <div v-if="!loading && !items.length" class="flex flex-col items-center gap-1.5 px-4 py-10 text-center">
                        <ClipboardCheck class="size-6 text-muted-foreground/40" />
                        <p class="text-xs text-muted-foreground">Belum ada notifikasi input RQC dari roving.</p>
                    </div>
                </div>
            </PopoverContent>
        </PopoverPortal>
    </PopoverRoot>
</template>
