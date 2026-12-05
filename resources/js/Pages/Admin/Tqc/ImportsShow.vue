<script setup>
import { ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { AlertTriangle, ArrowLeft, CheckCircle2, FileSpreadsheet, PlusCircle, SkipForward, Trash2, XCircle } from 'lucide-vue-next';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import ConfirmDialog from '@/Components/Admin/ConfirmDialog.vue';
import Badge from '@/Components/ui/Badge.vue';
import Button from '@/Components/ui/Button.vue';
import Card from '@/Components/ui/Card.vue';

const props = defineProps({
    import: { type: Object, required: true },
});

const deleteOpen = ref(false);
const deleting = ref(false);

function confirmDelete() {
    deleting.value = true;
    router.delete(`/admin-v2/tqc-imports/${props.import.id}`, {
        onFinish: () => {
            deleting.value = false;
        },
    });
}
</script>

<template>
    <Head :title="`Detail Unggahan TQC #${props.import.id}`" />

    <AdminLayout :title="`Unggahan #${props.import.id}`">
        <div class="mb-5 flex flex-wrap items-center justify-between gap-3">
            <div class="flex items-center gap-3">
                <Link
                    href="/admin-v2/tqc-imports"
                    class="inline-flex size-9 items-center justify-center rounded-md border border-border bg-card text-muted-foreground hover:bg-accent hover:text-foreground"
                >
                    <ArrowLeft class="size-4" />
                </Link>
                <div>
                    <div class="flex items-center gap-2">
                        <FileSpreadsheet class="size-5 shrink-0 text-primary" />
                        <h1 class="text-2xl font-semibold tracking-tight text-foreground">{{ props.import.file_name }}</h1>
                        <Badge :variant="props.import.status === 'completed' ? 'success' : 'destructive'">
                            {{ props.import.status === 'completed' ? 'Selesai' : 'Gagal' }}
                        </Badge>
                    </div>
                    <p class="mt-0.5 text-sm text-muted-foreground">
                        Diunggah oleh {{ props.import.uploader }} &middot; {{ props.import.created_at }}
                    </p>
                </div>
            </div>

            <Button variant="outline" size="sm" class="text-destructive hover:bg-destructive/10" @click="deleteOpen = true">
                <Trash2 class="size-4" />
                Hapus Unggahan
            </Button>
        </div>

        <div class="mb-6 grid gap-3 sm:grid-cols-3 lg:grid-cols-6">
            <Card gradient class="p-4">
                <div class="flex items-center justify-between gap-2">
                    <span class="text-xs text-muted-foreground">Baris Dibaca</span>
                    <FileSpreadsheet class="size-4 shrink-0 text-muted-foreground" />
                </div>
                <div class="mt-1 text-xl font-bold tabular-nums">{{ props.import.rows_read }}</div>
            </Card>
            <Card gradient class="p-4">
                <div class="flex items-center justify-between gap-2">
                    <span class="text-xs text-muted-foreground">Diproses</span>
                    <CheckCircle2 class="size-4 shrink-0 text-emerald-500" />
                </div>
                <div class="mt-1 text-xl font-bold tabular-nums text-emerald-500">{{ props.import.rows_imported }}</div>
            </Card>
            <Card gradient class="p-4">
                <div class="flex items-center justify-between gap-2">
                    <span class="text-xs text-muted-foreground">Baru</span>
                    <PlusCircle class="size-4 shrink-0 text-primary" />
                </div>
                <div class="mt-1 text-xl font-bold tabular-nums text-primary">{{ props.import.rows_created }}</div>
            </Card>
            <Card gradient class="p-4">
                <div class="flex items-center justify-between gap-2">
                    <span class="text-xs text-muted-foreground">Qty Defect</span>
                    <AlertTriangle class="size-4 shrink-0 text-amber-500" />
                </div>
                <div class="mt-1 text-xl font-bold tabular-nums text-amber-500">{{ props.import.defect_qty }}</div>
            </Card>
            <Card gradient class="p-4">
                <div class="flex items-center justify-between gap-2">
                    <span class="text-xs text-muted-foreground">Dilewati</span>
                    <SkipForward class="size-4 shrink-0 text-muted-foreground" />
                </div>
                <div class="mt-1 text-xl font-bold tabular-nums text-muted-foreground">{{ props.import.rows_skipped }}</div>
            </Card>
            <Card gradient class="p-4">
                <div class="flex items-center justify-between gap-2">
                    <span class="text-xs text-muted-foreground">Gagal</span>
                    <XCircle class="size-4 shrink-0 text-destructive" />
                </div>
                <div class="mt-1 text-xl font-bold tabular-nums text-destructive">{{ props.import.rows_failed }}</div>
            </Card>
        </div>

        <Card v-if="props.import.failed_rows?.length" class="overflow-hidden border-destructive/40">
            <div class="border-b border-border bg-destructive/10 px-5 py-3">
                <h2 class="text-base font-semibold text-destructive">Log Baris Gagal ({{ props.import.failed_rows.length }})</h2>
            </div>
            <div class="divide-y divide-border/70">
                <div v-for="(f, idx) in props.import.failed_rows" :key="idx" class="flex gap-4 px-5 py-2.5 text-sm">
                    <span class="w-20 shrink-0 font-mono text-xs text-destructive">Baris {{ f.row ?? '-' }}</span>
                    <span class="text-foreground">{{ f.reason ?? JSON.stringify(f) }}</span>
                </div>
            </div>
        </Card>
        <Card v-else class="p-8 text-center text-sm text-muted-foreground">
            Tidak ada baris gagal pada unggahan ini.
        </Card>

        <ConfirmDialog
            v-model:open="deleteOpen"
            title="Hapus riwayat unggahan TQC?"
            description="Pemeriksaan, defect, dan baris kalender impor milik unggahan ini akan ikut terhapus."
            confirm-label="Ya, hapus"
            :processing="deleting"
            @confirm="confirmDelete"
        />
    </AdminLayout>
</template>
