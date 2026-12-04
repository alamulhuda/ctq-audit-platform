<script setup>
import { Head, Link } from '@inertiajs/vue3';
import { ArrowRight, Check, Shield } from 'lucide-vue-next';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import PageHeader from '@/Components/Admin/PageHeader.vue';
import Badge from '@/Components/ui/Badge.vue';
import Card from '@/Components/ui/Card.vue';

defineProps({
    roles: { type: Array, required: true },
});
</script>

<template>
    <Head title="Peran & Hak Akses — Admin Panel" />

    <AdminLayout title="Peran">
        <PageHeader
            title="Peran & Hak Akses"
            description="Peran bersifat tetap (enum sistem). Ubah peran pengguna melalui menu Pengguna."
        />

        <div class="grid gap-4 md:grid-cols-3">
            <Card v-for="role in roles" :key="role.value" class="flex flex-col justify-between p-5">
                <div>
                    <div class="flex items-start justify-between gap-2">
                        <div class="flex items-center gap-2.5">
                            <div class="flex size-9 items-center justify-center rounded-lg bg-primary/10 text-primary">
                                <Shield class="size-4" />
                            </div>
                            <div>
                                <h2 class="text-base font-semibold tracking-tight text-foreground">{{ role.label }}</h2>
                                <span class="font-mono text-[11px] text-muted-foreground">{{ role.value }}</span>
                            </div>
                        </div>
                        <Badge variant="outline" class="tabular-nums">
                            {{ role.users_active }} / {{ role.users_total }} aktif
                        </Badge>
                    </div>

                    <p class="mt-3 text-xs leading-relaxed text-muted-foreground">
                        {{ role.description }}
                    </p>

                    <div class="mt-4 space-y-1.5 border-t border-border pt-3.5">
                        <div class="text-[11px] font-semibold uppercase tracking-wider text-muted-foreground">
                            Cakupan Akses
                        </div>
                        <ul class="space-y-1.5">
                            <li
                                v-for="item in role.access"
                                :key="item"
                                class="flex items-center gap-2 text-xs text-foreground"
                            >
                                <Check class="size-3.5 shrink-0 text-emerald-600" />
                                <span>{{ item }}</span>
                            </li>
                        </ul>
                    </div>
                </div>

                <div class="mt-5 border-t border-border pt-3">
                    <Link
                        :href="`/admin-v2/users?role=${role.value}`"
                        class="inline-flex items-center gap-1 text-xs font-medium text-primary hover:underline"
                    >
                        Lihat daftar {{ role.label }}
                        <ArrowRight class="size-3.5" />
                    </Link>
                </div>
            </Card>
        </div>
    </AdminLayout>
</template>
