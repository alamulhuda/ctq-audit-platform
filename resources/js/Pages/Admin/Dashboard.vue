<script setup>
import { Head } from '@inertiajs/vue3';
import { Boxes, CheckCircle2, ClipboardCheck, FileSpreadsheet, Layers, Users } from 'lucide-vue-next';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import PageHeader from '@/Components/Admin/PageHeader.vue';
import Badge from '@/Components/ui/Badge.vue';
import Button from '@/Components/ui/Button.vue';
import Card from '@/Components/ui/Card.vue';

defineProps({
    summary: { type: Object, required: true },
});

const phases = [
    { name: 'Fase 0 — Fondasi shadcn-vue & AdminLayout', status: 'done' },
    { name: 'Fase 1 — Dashboard Admin (8 Widget), Pengguna, Peran & Pengaturan', status: 'next' },
    { name: 'Fase 2 — Master Data & Setup CTQ Model', status: 'pending' },
    { name: 'Fase 3 — Modul RQC (Input/Koreksi, Ekspor XLSX, Unggah RQC)', status: 'pending' },
    { name: 'Fase 4 — Modul TQC (Unggah, Riwayat, Data TQC, Kalender)', status: 'pending' },
    { name: 'Fase 5 — Cutover /admin & Hapus Filament', status: 'pending' },
];
</script>

<template>
    <Head title="Admin Panel v2 — Dashboard" />

    <AdminLayout title="Dashboard Admin">
        <PageHeader
            title="Admin Panel CTQ Audit (Vue 3 + shadcn-vue)"
            description="Fondasi Fase 0 siap. Panel Filament lama tetap aktif di /admin selama migrasi bertahap berlangsung."
        >
            <template #actions>
                <Button as="a" href="/admin" variant="outline" size="sm">
                    <Layers class="size-3.5" />
                    Buka Filament (/admin)
                </Button>
            </template>
        </PageHeader>

        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-5">
            <Card class="p-4">
                <div class="flex items-center justify-between text-xs font-medium text-muted-foreground">
                    <span>Model Aktif</span>
                    <Boxes class="size-4 text-primary" />
                </div>
                <div class="mt-2 text-2xl font-bold tabular-nums text-foreground">
                    {{ summary.models_active }}
                </div>
            </Card>

            <Card class="p-4">
                <div class="flex items-center justify-between text-xs font-medium text-muted-foreground">
                    <span>Total Cell</span>
                    <Layers class="size-4 text-primary" />
                </div>
                <div class="mt-2 text-2xl font-bold tabular-nums text-foreground">
                    {{ summary.cells_total }}
                </div>
            </Card>

            <Card class="p-4">
                <div class="flex items-center justify-between text-xs font-medium text-muted-foreground">
                    <span>Sesi RQC</span>
                    <ClipboardCheck class="size-4 text-primary" />
                </div>
                <div class="mt-2 text-2xl font-bold tabular-nums text-foreground">
                    {{ summary.rqc_sessions }}
                </div>
            </Card>

            <Card class="p-4">
                <div class="flex items-center justify-between text-xs font-medium text-muted-foreground">
                    <span>Pemeriksaan TQC</span>
                    <FileSpreadsheet class="size-4 text-primary" />
                </div>
                <div class="mt-2 text-2xl font-bold tabular-nums text-foreground">
                    {{ summary.tqc_inspections }}
                </div>
            </Card>

            <Card class="p-4">
                <div class="flex items-center justify-between text-xs font-medium text-muted-foreground">
                    <span>Pengguna Aktif</span>
                    <Users class="size-4 text-primary" />
                </div>
                <div class="mt-2 text-2xl font-bold tabular-nums text-foreground">
                    {{ summary.users_active }}
                </div>
            </Card>
        </div>

        <Card class="mt-6 p-5">
            <div class="flex items-center justify-between gap-2">
                <div>
                    <h2 class="text-sm font-semibold text-foreground">Progres Migrasi Panel Admin</h2>
                    <p class="mt-0.5 text-xs text-muted-foreground">
                        Acuan lengkap tersimpan di <code>docs/plans/2026-12-05-vue-admin-migration.md</code>.
                    </p>
                </div>
                <Badge variant="success">Fase 0 Selesai</Badge>
            </div>

            <ul class="mt-4 divide-y divide-border/70">
                <li
                    v-for="phase in phases"
                    :key="phase.name"
                    class="flex items-center justify-between gap-3 py-2.5 text-sm"
                >
                    <span class="flex items-center gap-2">
                        <CheckCircle2
                            v-if="phase.status === 'done'"
                            class="size-4 shrink-0 text-emerald-600"
                        />
                        <span
                            v-else
                            class="size-2 shrink-0 rounded-full"
                            :class="phase.status === 'next' ? 'bg-primary' : 'bg-muted-foreground/30'"
                        />
                        <span :class="phase.status === 'done' ? 'font-medium text-foreground' : 'text-muted-foreground'">
                            {{ phase.name }}
                        </span>
                    </span>

                    <Badge v-if="phase.status === 'done'" variant="success">Selesai</Badge>
                    <Badge v-else-if="phase.status === 'next'" variant="default">Berikutnya</Badge>
                    <Badge v-else variant="outline">Menunggu</Badge>
                </li>
            </ul>
        </Card>
    </AdminLayout>
</template>
