<script setup>
import AuthShell from '@/Components/AuthShell.vue';
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

defineProps({
    canResetPassword: Boolean,
    status: String,
});

const page = usePage();
const form = useForm({ email: '', password: '', remember: false });

const pesanEmail = computed(() => form.errors.email || page.props.errors?.email);
const pesanGoogle = computed(() => page.props.errors?.google || page.props.flash?.error);
const tampilEmail = ref(Boolean(pesanEmail.value)); // HP: form email tersembunyi sampai dibuka; desktop selalu tampil

const kirim = () => form.post('/login', { onFinish: () => form.reset('password') });

const label = 'mb-1.5 block text-sm font-medium text-white/80 lg:text-stone-700';
const input = 'min-h-12 w-full rounded-2xl border border-white/15 bg-white/10 px-4 text-base text-white placeholder:text-white/40 focus:border-white/60 focus:ring-2 focus:ring-white/40 lg:border-stone-300 lg:bg-white lg:text-[#161513] lg:placeholder:text-stone-400 lg:focus:border-[#161513] lg:focus:ring-[#161513]/30';
</script>

<template>
    <Head title="Masuk" />
    <AuthShell
        eyebrow="Lebih tenang soal penghasilan"
        :judul="'Catat gaji,\ntahu kapan cair.'"
        deskripsi="Catat pekerjaan dan absensi, lalu pantau gajimu dalam satu tempat."
        heading="Selamat datang kembali"
        subheading="Masuk untuk melihat gaji dan slipmu."
    >
        <p v-if="status" role="status" class="mb-4 rounded-2xl bg-emerald-100 px-4 py-3 text-sm text-emerald-900">{{ status }}</p>
        <p v-if="pesanGoogle" role="alert" class="mb-4 rounded-2xl bg-red-100 px-4 py-3 text-sm text-red-900">{{ pesanGoogle }}</p>

        <a
            href="/auth/google"
            class="flex min-h-12 w-full items-center justify-center gap-3 rounded-full bg-white px-5 text-base font-semibold text-[#161513] transition-colors duration-200 hover:bg-stone-100 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white lg:ring-1 lg:ring-stone-300 lg:focus-visible:outline-[#161513]"
        >
            <svg viewBox="0 0 48 48" class="h-5 w-5" aria-hidden="true">
                <path fill="#EA4335" d="M24 9.5c3.5 0 6.6 1.2 9.1 3.6l6.8-6.8C35.8 2.4 30.3 0 24 0 14.6 0 6.5 5.4 2.6 13.2l7.9 6.1C12.4 13.6 17.7 9.5 24 9.5z" />
                <path fill="#4285F4" d="M46.5 24.5c0-1.6-.1-3.1-.4-4.5H24v9h12.7c-.6 3-2.3 5.5-4.8 7.2l7.6 5.9c4.4-4.1 7-10.1 7-17.6z" />
                <path fill="#FBBC05" d="M10.5 28.7c-.5-1.5-.8-3-.8-4.7s.3-3.2.8-4.7l-7.9-6.1C.9 16.4 0 20.1 0 24s.9 7.6 2.6 10.8l7.9-6.1z" />
                <path fill="#34A853" d="M24 48c6.5 0 11.9-2.1 15.9-5.8l-7.6-5.9c-2.1 1.4-4.9 2.3-8.3 2.3-6.3 0-11.6-4.1-13.5-9.8l-7.9 6.1C6.500 42.600 14.600 48 24 48z" />
            </svg>
            Masuk dengan Google
        </a>

        <button
            v-if="!tampilEmail"
            type="button"
            class="mt-4 flex min-h-11 w-full items-center justify-center text-sm font-medium text-white/80 underline underline-offset-4 hover:text-white lg:hidden"
            @click="tampilEmail = true"
        >
            Masuk dengan email
        </button>

        <div :class="tampilEmail ? 'block' : 'hidden lg:block'">
            <div class="my-6 flex items-center gap-3 text-xs uppercase tracking-widest text-white/50 lg:text-stone-500" aria-hidden="true">
                <span class="h-px flex-1 bg-white/15 lg:bg-stone-300"></span>atau<span class="h-px flex-1 bg-white/15 lg:bg-stone-300"></span>
            </div>

            <form class="space-y-4" @submit.prevent="kirim">
                <div>
                    <label for="email" :class="label">Email</label>
                    <input id="email" v-model="form.email" type="email" required autocomplete="username" inputmode="email" placeholder="nama@email.com" :class="input" />
                    <p v-if="pesanEmail" class="mt-1.5 text-sm text-red-300 lg:text-red-700">{{ pesanEmail }}</p>
                </div>
                <div>
                    <label for="password" :class="label">Kata sandi</label>
                    <input id="password" v-model="form.password" type="password" required autocomplete="current-password" placeholder="Kata sandi" :class="input" />
                    <p v-if="form.errors.password" class="mt-1.5 text-sm text-red-300 lg:text-red-700">{{ form.errors.password }}</p>
                </div>

                <div class="flex items-center justify-between gap-3 text-sm">
                    <label class="flex min-h-11 cursor-pointer items-center gap-2 text-white/80 lg:text-stone-700">
                        <input v-model="form.remember" type="checkbox" class="h-5 w-5 rounded border-white/30 bg-white/10 text-[#161513] focus:ring-white/40 lg:border-stone-400 lg:bg-white lg:focus:ring-[#161513]/30" />
                        Ingat saya
                    </label>
                    <Link v-if="canResetPassword" href="/forgot-password" class="font-medium text-white/80 underline underline-offset-4 hover:text-white lg:text-stone-700 lg:hover:text-[#161513]">
                        Lupa sandi?
                    </Link>
                </div>

                <button
                    type="submit"
                    :disabled="form.processing"
                    class="min-h-12 w-full rounded-full bg-white px-5 text-base font-semibold text-[#161513] transition-colors duration-200 hover:bg-stone-100 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white disabled:opacity-60 lg:bg-[#161513] lg:text-white lg:hover:bg-black lg:focus-visible:outline-[#161513]"
                >
                    {{ form.processing ? 'Memproses…' : 'Masuk' }}
                </button>
            </form>
        </div>

        <p class="mt-6 text-center text-sm text-white/70 lg:text-stone-600">
            Belum punya akun?
            <Link href="/register" class="font-semibold text-white underline underline-offset-4 lg:text-[#161513]">Daftar</Link>
        </p>
    </AuthShell>
</template>