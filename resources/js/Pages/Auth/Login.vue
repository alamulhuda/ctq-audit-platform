<script setup>
import InputError from '@/Components/InputError.vue';
import { useMobileAppLock } from '@/Support/useMobileAppLock';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';

useMobileAppLock({ themeColor: '#0661b4' });

defineProps({
    canResetPassword: {
        type: Boolean,
    },
    status: {
        type: String,
    },
});

const form = useForm({
    email: '',
    password: '',
    remember: false,
});

const showPassword = ref(false);

const baseInputClass =
    'h-[52px] w-full rounded-[14px] border bg-[#f8fafc] pl-11 pr-4 text-[15px] font-semibold text-slate-900 placeholder:font-medium placeholder:text-slate-400 transition-colors duration-150 focus:bg-white focus:outline-none focus:ring-4';

const inputStateClass = (hasError) =>
    hasError
        ? 'border-red-300 focus:border-red-400 focus:ring-red-500/10'
        : 'border-slate-200 focus:border-slate-900 focus:ring-slate-900/[0.07]';

const submit = () => {
    form.post(route('login'), {
        onFinish: () => {
            form.reset('password');
            showPassword.value = false;
        },
    });
};
</script>

<template>
    <div
        class="auth-page min-h-[100dvh] w-full max-w-full overflow-x-clip pb-[max(2rem,env(safe-area-inset-bottom))]"
    >
        <Head title="Masuk" />

        <!-- Header biru penuh mengikuti warna logo, tanpa bayangan. -->
        <section
            class="auth-rise auth-header relative z-0 flex min-h-[40vh] w-full items-center justify-center rounded-b-[24px] bg-[#0661b4] px-5 pb-16 pt-[calc(2.5rem+env(safe-area-inset-top))] sm:rounded-b-[36px] sm:px-8 sm:pb-24 sm:pt-14"
        >
            <img
                src="/images/adidas-logo.png"
                alt="adidas"
                class="h-auto w-[210px] select-none sm:w-[300px]"
                draggable="false"
            />
        </section>

        <!-- Kartu login: lebih sempit dari header sehingga tepi header terlihat. -->
        <div
            class="auth-rise auth-rise-delayed relative z-10 mx-auto -mt-[64px] w-[calc(100%-40px)] max-w-[484px] rounded-[24px] bg-white px-6 pb-14 pt-8 shadow-[0_34px_70px_-34px_rgba(15,23,42,0.3)] sm:-mt-[72px] sm:rounded-[32px] sm:px-9 sm:pb-20 sm:pt-10"
        >
            <h1
                class="text-[26px] font-extrabold leading-tight tracking-[-0.02em] text-slate-900 sm:text-[28px]"
            >
                Selamat Datang!
            </h1>
            <p
                class="mt-2 max-w-[384px] text-[15px] leading-relaxed text-slate-500"
            >
                Masuk dengan NIK untuk memulai inspeksi CTQ hari ini.
            </p>

            <div
                v-if="status"
                class="mt-5 rounded-xl bg-emerald-50 px-4 py-3 text-[13px] font-medium text-emerald-700 ring-1 ring-emerald-600/10"
            >
                {{ status }}
            </div>

            <form class="mt-7" @submit.prevent="submit">
                <div>
                    <label
                        for="email"
                        class="block text-[12px] font-bold uppercase tracking-[0.08em] text-slate-700"
                    >
                        NIK atau Email
                    </label>

                    <div class="relative mt-2">
                        <span
                            class="pointer-events-none absolute left-4 top-1/2 -translate-y-1/2 text-slate-400"
                        >
                            <svg
                                class="h-[18px] w-[18px]"
                                viewBox="0 0 24 24"
                                fill="none"
                                stroke="currentColor"
                                stroke-width="1.7"
                                stroke-linecap="round"
                                stroke-linejoin="round"
                                aria-hidden="true"
                            >
                                <path
                                    d="M20 21v-1.6a4.4 4.4 0 0 0-4.4-4.4H8.4A4.4 4.4 0 0 0 4 19.4V21"
                                />
                                <circle cx="12" cy="7.6" r="3.6" />
                            </svg>
                        </span>

                        <input
                            id="email"
                            v-model="form.email"
                            type="text"
                            name="email"
                            required
                            autocomplete="username"
                            placeholder="2408019"
                            :aria-invalid="Boolean(form.errors.email)"
                            :class="[
                                baseInputClass,
                                inputStateClass(form.errors.email),
                            ]"
                        />
                    </div>

                    <InputError
                        class="mt-1.5"
                        :message="form.errors.email"
                    />

                
                </div>

                <div class="mt-5">
                    <label
                        for="password"
                        class="block text-[12px] font-bold uppercase tracking-[0.08em] text-slate-700"
                    >
                        Kata Sandi
                    </label>

                    <div class="relative mt-2">
                        <span
                            class="pointer-events-none absolute left-4 top-1/2 -translate-y-1/2 text-slate-400"
                        >
                            <svg
                                class="h-[18px] w-[18px]"
                                viewBox="0 0 24 24"
                                fill="none"
                                stroke="currentColor"
                                stroke-width="1.7"
                                stroke-linecap="round"
                                stroke-linejoin="round"
                                aria-hidden="true"
                            >
                                <rect
                                    x="4"
                                    y="10.5"
                                    width="16"
                                    height="10"
                                    rx="2.2"
                                />
                                <path d="M8 10.5V7.8a4 4 0 0 1 8 0v2.7" />
                            </svg>
                        </span>

                        <input
                            id="password"
                            v-model="form.password"
                            :type="showPassword ? 'text' : 'password'"
                            name="password"
                            required
                            autocomplete="current-password"
                            placeholder="••••••••••••"
                            :aria-invalid="Boolean(form.errors.password)"
                            :class="[
                                baseInputClass,
                                inputStateClass(form.errors.password),
                                'pr-12',
                            ]"
                        />

                        <button
                            type="button"
                            class="absolute right-2.5 top-1/2 grid h-9 w-9 -translate-y-1/2 place-items-center rounded-lg text-slate-400 transition hover:bg-slate-100 hover:text-slate-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-slate-900/20"
                            :aria-label="
                                showPassword
                                    ? 'Sembunyikan kata sandi'
                                    : 'Tampilkan kata sandi'
                            "
                            @click="showPassword = !showPassword"
                        >
                            <svg
                                v-if="!showPassword"
                                class="h-[18px] w-[18px]"
                                viewBox="0 0 24 24"
                                fill="none"
                                stroke="currentColor"
                                stroke-width="1.7"
                                stroke-linecap="round"
                                stroke-linejoin="round"
                                aria-hidden="true"
                            >
                                <path
                                    d="M2.5 12S6 5.5 12 5.5 21.5 12 21.5 12 18 18.5 12 18.5 2.5 12 2.5 12Z"
                                />
                                <circle cx="12" cy="12" r="3" />
                            </svg>
                            <svg
                                v-else
                                class="h-[18px] w-[18px]"
                                viewBox="0 0 24 24"
                                fill="none"
                                stroke="currentColor"
                                stroke-width="1.7"
                                stroke-linecap="round"
                                stroke-linejoin="round"
                                aria-hidden="true"
                            >
                                <path d="M4.5 4.5l15 15" />
                                <path
                                    d="M9.9 5.9A9.6 9.6 0 0 1 12 5.5c6 0 9.5 6.5 9.5 6.5a17 17 0 0 1-3.2 3.9M6.1 8.1A17 17 0 0 0 2.5 12S6 18.5 12 18.5a9.9 9.9 0 0 0 3.6-.67"
                                />
                                <path d="M9.9 9.9a3 3 0 0 0 4.2 4.2" />
                            </svg>
                        </button>
                    </div>

                    <InputError
                        class="mt-1.5"
                        :message="form.errors.password"
                    />
                </div>

                <div
                    class="mt-5 flex flex-wrap items-center justify-between gap-x-4 gap-y-2"
                >
                    <label
                        class="inline-flex cursor-pointer select-none items-center gap-2.5 text-[13px] font-medium text-slate-600"
                    >
                        <input
                            v-model="form.remember"
                            type="checkbox"
                            name="remember"
                            class="h-[19px] w-[19px] rounded-[5px] border-slate-300 text-slate-900 transition focus:ring-4 focus:ring-slate-900/10"
                        />
                        <span>Ingat perangkat</span>
                    </label>

                    <Link
                        v-if="canResetPassword"
                        :href="route('password.request')"
                        class="text-[13px] font-semibold text-brand-600 transition hover:text-brand-700 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-600/30"
                    >
                        Lupa kata sandi?
                    </Link>
                </div>

                <button
                    type="submit"
                    :disabled="form.processing"
                    class="group mt-6 flex h-[58px] w-full items-center justify-center gap-2.5 rounded-[15px] bg-[#0661b4] px-6 text-[13px] font-bold uppercase tracking-[0.12em] text-white shadow-[0_18px_32px_-16px_rgba(2,6,23,0.7)] transition hover:bg-neutral-900 hover:shadow-[0_20px_36px_-14px_rgba(2,6,23,0.75)] focus:outline-none focus-visible:ring-4 focus-visible:ring-slate-900/25 active:translate-y-px disabled:cursor-wait disabled:opacity-70"
                >
                    <span>{{
                        form.processing ? 'Memproses…' : 'Masuk ke Sistem'
                    }}</span>
                    <svg
                        class="h-[17px] w-[17px] transition-transform duration-200 group-hover:translate-x-1"
                        viewBox="0 0 24 24"
                        fill="none"
                        stroke="currentColor"
                        stroke-width="2"
                        stroke-linecap="round"
                        stroke-linejoin="round"
                        aria-hidden="true"
                    >
                        <path d="M4 12h15" />
                        <path d="m13 6 6 6-6 6" />
                    </svg>
                </button>
            </form>
        </div>
    </div>
</template>

<style scoped>
.auth-page {
    font-family: Inter, Figtree, ui-sans-serif, system-ui, sans-serif;
    background-color: #edf0f5;
    background-image:
        radial-gradient(
            120% 90% at 50% 0%,
            rgba(255, 255, 255, 0.9) 0%,
            rgba(255, 255, 255, 0) 60%
        ),
        radial-gradient(
            circle at 1px 1px,
            rgba(100, 116, 139, 0.24) 1px,
            transparent 0
        );
    background-size:
        100% 100%,
        26px 26px;
}

.auth-rise {
    animation: auth-rise 0.45s cubic-bezier(0.16, 1, 0.3, 1) both;
}

/* Layar tinggi diberi ruang logo lebih lega seperti referensi. */
@media (min-height: 900px) {
    .auth-header {
        min-height: 42vh;
    }
}

.auth-rise-delayed {
    animation-delay: 0.08s;
}

@keyframes auth-rise {
    from {
        opacity: 0;
        transform: translateY(14px);
    }

    to {
        opacity: 1;
        transform: translateY(0);
    }
}

/* Latar input tetap sama saat browser mengisi kredensial tersimpan. */
.auth-page input:-webkit-autofill,
.auth-page input:-webkit-autofill:hover,
.auth-page input:-webkit-autofill:focus {
    -webkit-text-fill-color: #0f172a;
    box-shadow: 0 0 0 1000px #f8fafc inset;
    transition: background-color 9999s ease-out;
}

@media (prefers-reduced-motion: reduce) {
    .auth-rise {
        animation: none;
    }
}
</style>
