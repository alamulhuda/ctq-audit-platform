<script setup>
import { ref } from 'vue';
import { Head, useForm } from '@inertiajs/vue3';
import { Pencil, Plus } from 'lucide-vue-next';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import PageHeader from '@/Components/Admin/PageHeader.vue';
import Button from '@/Components/ui/Button.vue';
import Card from '@/Components/ui/Card.vue';
import Dialog from '@/Components/ui/Dialog.vue';
import Input from '@/Components/ui/Input.vue';
import Label from '@/Components/ui/Label.vue';
import Textarea from '@/Components/ui/Textarea.vue';

defineProps({
    settings: { type: Array, required: true },
});

const dialogOpen = ref(false);
const editingKey = ref(null);

const form = useForm({
    key: '',
    value: '',
});

function openCreate() {
    editingKey.value = null;
    form.reset();
    form.clearErrors();
    dialogOpen.value = true;
}

function openEdit(setting) {
    editingKey.value = setting.key;
    form.clearErrors();
    form.key = setting.key;
    form.value = setting.display_value;
    dialogOpen.value = true;
}

function submit() {
    if (editingKey.value) {
        form.put(`/admin-v2/settings/${encodeURIComponent(editingKey.value)}`, {
            preserveScroll: true,
            onSuccess: () => {
                dialogOpen.value = false;
            },
        });
    } else {
        form.post('/admin-v2/settings', {
            preserveScroll: true,
            onSuccess: () => {
                dialogOpen.value = false;
            },
        });
    }
}
</script>

<template>
    <Head title="Pengaturan Domain — Admin Panel" />

    <AdminLayout title="Pengaturan Domain">
        <PageHeader
            title="Pengaturan Domain"
            description="Parameter global domain aplikasi (terpisah dari pengaturan tampilan dashboard)."
        >
            <template #actions>
                <Button size="sm" @click="openCreate">
                    <Plus class="size-4" />
                    Tambah Parameter
                </Button>
            </template>
        </PageHeader>

        <Card class="overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead>
                        <tr class="border-b border-border bg-muted/40 text-xs font-medium uppercase tracking-wider text-muted-foreground">
                            <th class="px-5 py-2.5">Key</th>
                            <th class="px-4 py-2.5">Nilai</th>
                            <th class="px-4 py-2.5">Diperbarui</th>
                            <th class="px-5 py-2.5 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border/70">
                        <tr v-for="item in settings" :key="item.key" class="hover:bg-muted/30">
                            <td class="px-5 py-3 font-mono text-xs font-medium text-foreground">
                                {{ item.key }}
                            </td>
                            <td class="px-4 py-3 font-mono text-xs text-foreground">
                                {{ item.display_value }}
                            </td>
                            <td class="px-4 py-3 text-xs text-muted-foreground">
                                {{ item.updated_at || '—' }}
                            </td>
                            <td class="px-5 py-3 text-right">
                                <Button variant="ghost" size="sm" @click="openEdit(item)">
                                    <Pencil class="size-3.5" />
                                    Ubah
                                </Button>
                            </td>
                        </tr>
                        <tr v-if="!settings.length">
                            <td colspan="4" class="px-5 py-10 text-center text-xs text-muted-foreground">
                                Belum ada parameter domain.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </Card>

        <Dialog
            v-model:open="dialogOpen"
            :title="editingKey ? `Ubah Parameter — ${editingKey}` : 'Tambah Parameter Domain'"
            description="Nilai angka, boolean (true/false), atau JSON array/object akan otomatis diparsing."
        >
            <form id="setting-form" class="space-y-4" @submit.prevent="submit">
                <div class="space-y-1.5">
                    <Label for-id="setting-key" required>Key</Label>
                    <Input id="setting-key" v-model="form.key" :disabled="Boolean(editingKey)" placeholder="mis. rqc_sample_size" />
                    <p v-if="form.errors.key" class="text-xs text-destructive">{{ form.errors.key }}</p>
                </div>

                <div class="space-y-1.5">
                    <Label for-id="setting-value" required>Nilai</Label>
                    <Textarea id="setting-value" v-model="form.value" :rows="3" placeholder="20" />
                    <p v-if="form.errors.value" class="text-xs text-destructive">{{ form.errors.value }}</p>
                </div>
            </form>

            <template #footer>
                <Button variant="outline" :disabled="form.processing" @click="dialogOpen = false">Batal</Button>
                <Button type="submit" form="setting-form" :disabled="form.processing">
                    {{ form.processing ? 'Menyimpan...' : 'Simpan' }}
                </Button>
            </template>
        </Dialog>
    </AdminLayout>
</template>
