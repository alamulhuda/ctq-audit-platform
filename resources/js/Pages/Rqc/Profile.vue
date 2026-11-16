<script setup>
import RovingLayout from '@/Layouts/RovingLayout.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps({
    profile: { type: Object, required: true },
    models: { type: Array, default: () => [] },
});

const initials = computed(() => {
    const words = String(props.profile.name ?? '')
        .trim()
        .split(/\s+/)
        .filter(Boolean);

    if (words.length === 0) {
        return '?';
    }

    return words
        .slice(0, 2)
        .map((word) => word[0].toUpperCase())
        .join('');
});

const joinedLabel = computed(() => {
    if (!props.profile.joined_at) {
        return '—';
    }

    return new Date(`${props.profile.joined_at}T00:00:00`).toLocaleDateString(
        'id-ID',
        {
            day: 'numeric',
            month: 'long',
            year: 'numeric',
        },
    );
});

const passwordForm = useForm({
    current_password: '',
    password: '',
    password_confirmation: '',
});

function updatePassword() {
    passwordForm.put(route('password.update'), {
        preserveScroll: true,
        onSuccess: () => passwordForm.reset(),
        onError: () => {
            passwordForm.reset('password', 'password_confirmation');
        },
    });
}
</script>

<template>
    <Head title="Profil Roving" />

    <RovingLayout subtitle="Profil Roving">
        <div class="space-y-4">
            <div>
                <h1 class="text-2xl font-extrabold tracking-tight text-slate-900">
                    Profil saya
                </h1>
                <p class="mt-1 text-xs text-slate-500">
                    Informasi akun roving dan keamanan.
                </p>
            </div>

            <section
                class="overflow-hidden rounded-3xl bg-gradient-to-br from-white via-white to-blue-50/70 p-4 shadow-sm ring-1 ring-slate-200/60"
            >
                <div class="flex items-start gap-3">
                    <div class="relative shrink-0">
                        <span
                            class="flex h-16 w-16 items-center justify-center rounded-2xl bg-blue-700 text-lg font-bold tracking-wide text-white shadow-sm"
                            aria-hidden="true"
                        >
                            {{ initials }}
                        </span>
                        <span
                            v-if="profile.is_active"
                            class="absolute -bottom-1 -right-1 h-5 w-5 rounded-full border-[3px] border-white bg-emerald-500"
                        />
                    </div>

                    <div class="min-w-0 flex-1">
                        <p
                            class="text-[10px] font-bold uppercase tracking-wide text-slate-400"
                        >
                            {{ profile.role }} RQC
                        </p>
                        <h2
                            class="truncate text-xl font-extrabold leading-tight text-slate-900"
                        >
                            {{ profile.name }}
                        </h2>
                    </div>

                    <span
                        class="inline-flex shrink-0 items-center gap-1.5 rounded-full px-2.5 py-1 text-[11px] font-semibold"
                        :class="
                            profile.is_active
                                ? 'bg-emerald-100 text-emerald-700'
                                : 'bg-slate-100 text-slate-500'
                        "
                    >
                        <span
                            class="h-1.5 w-1.5 rounded-full"
                            :class="
                                profile.is_active
                                    ? 'bg-emerald-600'
                                    : 'bg-slate-400'
                            "
                        />
                        {{ profile.is_active ? 'Aktif' : 'Nonaktif' }}
                    </span>
                </div>

                <dl class="mt-4 space-y-2">
                    <div
                        class="flex items-center justify-between gap-3 rounded-xl bg-white/80 px-3 py-2.5 ring-1 ring-slate-200/70"
                    >
                        <dt
                            class="flex items-center gap-2 text-[10px] font-bold uppercase tracking-wide text-slate-500"
                        >
                            <svg
                                class="h-3.5 w-3.5 text-slate-400"
                                fill="none"
                                viewBox="0 0 24 24"
                                stroke-width="1.7"
                                stroke="currentColor"
                            >
                                <path
                                    stroke-linecap="round"
                                    stroke-linejoin="round"
                                    d="M15 9h3.75M15 12h3.75M15 15h3.75M4.5 19.5h15a2.25 2.25 0 002.25-2.25V6.75A2.25 2.25 0 0019.5 4.5h-15a2.25 2.25 0 00-2.25 2.25v10.5A2.25 2.25 0 004.5 19.5zm6-10.125a1.875 1.875 0 11-3.75 0 1.875 1.875 0 013.75 0zm1.294 6.336a6.721 6.721 0 01-3.17.789 6.721 6.721 0 01-3.168-.789 3.376 3.376 0 016.338 0z"
                                />
                            </svg>
                            NIK
                        </dt>
                        <dd class="text-sm font-bold text-slate-900">
                            {{ profile.nik }}
                        </dd>
                    </div>

                    <div
                        class="flex items-center justify-between gap-3 rounded-xl bg-white/80 px-3 py-2.5 ring-1 ring-slate-200/70"
                    >
                        <dt
                            class="flex items-center gap-2 text-[10px] font-bold uppercase tracking-wide text-slate-500"
                        >
                            <svg
                                class="h-3.5 w-3.5 text-slate-400"
                                fill="none"
                                viewBox="0 0 24 24"
                                stroke-width="1.7"
                                stroke="currentColor"
                            >
                                <path
                                    stroke-linecap="round"
                                    stroke-linejoin="round"
                                    d="M21.75 6.75v10.5a2.25 2.25 0 01-2.25 2.25h-15a2.25 2.25 0 01-2.25-2.25V6.75m19.5 0A2.25 2.25 0 0019.5 4.5h-15a2.25 2.25 0 00-2.25 2.25m19.5 0v.243a2.25 2.25 0 01-1.07 1.916l-7.5 4.615a2.25 2.25 0 01-2.36 0L3.32 8.91a2.25 2.25 0 01-1.07-1.916V6.75"
                                />
                            </svg>
                            Email
                        </dt>
                        <dd class="max-w-[60%] truncate text-sm font-semibold text-slate-900">
                            {{ profile.email }}
                        </dd>
                    </div>

                    <div
                        class="flex items-center justify-between gap-3 rounded-xl bg-white/80 px-3 py-2.5 ring-1 ring-slate-200/70"
                    >
                        <dt
                            class="flex items-center gap-2 text-[10px] font-bold uppercase tracking-wide text-slate-500"
                        >
                            <svg
                                class="h-3.5 w-3.5 text-slate-400"
                                fill="none"
                                viewBox="0 0 24 24"
                                stroke-width="1.7"
                                stroke="currentColor"
                            >
                                <path
                                    stroke-linecap="round"
                                    stroke-linejoin="round"
                                    d="M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 012.25-2.25h13.5A2.25 2.25 0 0121 7.5v11.25m-18 0A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75m-18 0v-7.5A2.25 2.25 0 015.25 9h13.5A2.25 2.25 0 0121 11.25v7.5"
                                />
                            </svg>
                            Bergabung
                        </dt>
                        <dd class="text-sm font-semibold text-slate-900">
                            {{ joinedLabel }}
                        </dd>
                    </div>
                </dl>
            </section>

            <section
                class="rounded-3xl bg-white p-4 shadow-sm ring-1 ring-slate-200/60"
            >
                <div class="flex items-center justify-between gap-2">
                    <p class="flex items-center gap-2 text-sm font-bold text-slate-800">
                        <svg
                            class="h-4 w-4 text-slate-400"
                            fill="none"
                            viewBox="0 0 24 24"
                            stroke-width="1.7"
                            stroke="currentColor"
                        >
                            <path
                                stroke-linecap="round"
                                stroke-linejoin="round"
                                d="M20.25 7.5l-.625 10.632a2.25 2.25 0 01-2.247 2.118H6.622a2.25 2.25 0 01-2.247-2.118L3.75 7.5m8.25 3v6.75m0 0l-3-3m3 3l3-3M3.375 7.5h17.25c.621 0 1.125-.504 1.125-1.125v-1.5c0-.621-.504-1.125-1.125-1.125H3.375c-.621 0-1.125.504-1.125 1.125v1.5c0 .621.504 1.125 1.125 1.125z"
                            />
                        </svg>
                        Model Ditugaskan
                    </p>
                    <span
                        class="rounded-full bg-slate-100 px-2.5 py-1 text-[10px] font-semibold text-slate-500"
                    >
                        {{ models.length }} model
                    </span>
                </div>

                <ul v-if="models.length" class="mt-3 space-y-2">
                    <li
                        v-for="model in models"
                        :key="model.id"
                        class="flex items-center justify-between gap-2 rounded-xl bg-slate-50 px-3 py-2.5"
                    >
                        <div class="flex min-w-0 items-center gap-2.5">
                            <span
                                class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-blue-100 text-blue-700"
                            >
                                <svg
                                    class="h-4 w-4"
                                    fill="none"
                                    viewBox="0 0 24 24"
                                    stroke-width="1.7"
                                    stroke="currentColor"
                                >
                                    <path
                                        stroke-linecap="round"
                                        stroke-linejoin="round"
                                        d="M21 7.5l-9-5.25L3 7.5m18 0l-9 5.25m9-5.25v9l-9 5.25M3 7.5l9 5.25M3 7.5v9l9 5.25m0-9v9"
                                    />
                                </svg>
                            </span>
                            <div class="min-w-0">
                                <p class="truncate text-sm font-semibold text-slate-900">
                                    {{ model.name }}
                                </p>
                                <p class="text-[10px] text-slate-500">
                                    {{ model.processes_count }} proses CTQ
                                </p>
                            </div>
                        </div>

                        <Link
                            v-if="model.is_active && model.processes_count > 0"
                            :href="route('rqc.input.create', model.id)"
                            class="shrink-0 rounded-lg bg-white px-2.5 py-1.5 text-[11px] font-semibold text-blue-700 ring-1 ring-slate-200 active:bg-blue-50"
                        >
                            Input
                        </Link>
                        <span
                            v-else
                            class="shrink-0 rounded-full px-2 py-1 text-[10px] font-semibold"
                            :class="
                                model.is_active
                                    ? 'bg-amber-100 text-amber-700'
                                    : 'bg-slate-200 text-slate-500'
                            "
                        >
                            {{ model.is_active ? 'Belum setup' : 'Nonaktif' }}
                        </span>
                    </li>
                </ul>

                <p
                    v-else
                    class="mt-3 rounded-xl border border-dashed border-slate-300 px-3 py-4 text-center text-xs text-slate-500"
                >
                    Belum ada model yang ditugaskan. Hubungi admin untuk
                    penugasan model.
                </p>
            </section>

            <section
                class="rounded-3xl bg-white p-4 shadow-sm ring-1 ring-slate-200/60"
            >
                <div class="flex items-center gap-2.5">
                    <span
                        class="flex h-8 w-8 shrink-0 items-center justify-center rounded-xl bg-slate-100 text-slate-500"
                    >
                        <svg
                            class="h-4 w-4"
                            fill="none"
                            viewBox="0 0 24 24"
                            stroke-width="1.7"
                            stroke="currentColor"
                        >
                            <path
                                stroke-linecap="round"
                                stroke-linejoin="round"
                                d="M16.5 10.5V6.75a4.5 4.5 0 10-9 0v3.75m-.75 11.25h10.5a2.25 2.25 0 002.25-2.25v-6.75a2.25 2.25 0 00-2.25-2.25H6.75a2.25 2.25 0 00-2.25 2.25v6.75a2.25 2.25 0 002.25 2.25z"
                            />
                        </svg>
                    </span>
                    <div>
                        <p class="text-sm font-bold text-slate-800">
                            Keamanan Akun
                        </p>
                        <p class="text-[11px] text-slate-500">
                            Ubah kata sandi akun roving.
                        </p>
                    </div>
                </div>

                <form class="mt-4 space-y-3" @submit.prevent="updatePassword">
                    <div>
                        <label
                            for="current_password"
                            class="text-[10px] font-bold uppercase tracking-wide text-slate-600"
                        >
                            Kata sandi saat ini
                        </label>
                        <input
                            id="current_password"
                            v-model="passwordForm.current_password"
                            type="password"
                            autocomplete="current-password"
                            class="mt-1.5 h-11 w-full rounded-xl border-slate-200 text-sm text-slate-800 focus:border-blue-500 focus:ring-blue-500"
                        />
                        <p
                            v-if="passwordForm.errors.current_password"
                            class="mt-1 text-[11px] font-medium text-red-600"
                        >
                            {{ passwordForm.errors.current_password }}
                        </p>
                    </div>

                    <div>
                        <label
                            for="password"
                            class="text-[10px] font-bold uppercase tracking-wide text-slate-600"
                        >
                            Kata sandi baru
                        </label>
                        <input
                            id="password"
                            v-model="passwordForm.password"
                            type="password"
                            autocomplete="new-password"
                            class="mt-1.5 h-11 w-full rounded-xl border-slate-200 text-sm text-slate-800 focus:border-blue-500 focus:ring-blue-500"
                        />
                        <p
                            v-if="passwordForm.errors.password"
                            class="mt-1 text-[11px] font-medium text-red-600"
                        >
                            {{ passwordForm.errors.password }}
                        </p>
                    </div>

                    <div>
                        <label
                            for="password_confirmation"
                            class="text-[10px] font-bold uppercase tracking-wide text-slate-600"
                        >
                            Ulangi kata sandi baru
                        </label>
                        <input
                            id="password_confirmation"
                            v-model="passwordForm.password_confirmation"
                            type="password"
                            autocomplete="new-password"
                            class="mt-1.5 h-11 w-full rounded-xl border-slate-200 text-sm text-slate-800 focus:border-blue-500 focus:ring-blue-500"
                        />
                        <p
                            v-if="passwordForm.errors.password_confirmation"
                            class="mt-1 text-[11px] font-medium text-red-600"
                        >
                            {{ passwordForm.errors.password_confirmation }}
                        </p>
                    </div>

                    <button
                        type="submit"
                        class="flex h-11 w-full items-center justify-center gap-1.5 rounded-xl bg-blue-700 text-sm font-semibold text-white hover:bg-blue-800 active:bg-blue-800 disabled:opacity-60"
                        :disabled="passwordForm.processing"
                    >
                        <span
                            v-if="passwordForm.processing"
                            class="h-4 w-4 animate-spin rounded-full border-2 border-white/40 border-t-white"
                        />
                        {{
                            passwordForm.processing
                                ? 'Menyimpan…'
                                : 'Simpan Kata Sandi'
                        }}
                    </button>

                    <p
                        v-if="passwordForm.recentlySuccessful"
                        class="text-center text-[11px] font-semibold text-emerald-600"
                    >
                        Kata sandi berhasil diperbarui.
                    </p>
                </form>
            </section>

            <Link
                :href="route('logout')"
                method="post"
                as="button"
                class="flex h-12 w-full items-center justify-center gap-2 rounded-2xl border border-red-200 bg-red-50 text-sm font-semibold text-red-600 active:bg-red-100"
            >
                <svg
                    class="h-4 w-4"
                    fill="none"
                    viewBox="0 0 24 24"
                    stroke-width="1.8"
                    stroke="currentColor"
                >
                    <path
                        stroke-linecap="round"
                        stroke-linejoin="round"
                        d="M15.75 9V5.25A2.25 2.25 0 0013.5 3h-6a2.25 2.25 0 00-2.25 2.25v13.5A2.25 2.25 0 007.5 21h6a2.25 2.25 0 002.25-2.25V15m3 0l3-3m0 0l-3-3m3 3H9"
                    />
                </svg>
                Keluar dari akun
            </Link>

            <p class="pb-2 text-center text-[10px] text-slate-400">
                CTQ Audit · RQC
            </p>
        </div>
    </RovingLayout>
</template>
