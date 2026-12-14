<script setup>
import Card from '@/Components/Card.vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import { Head, Link } from '@inertiajs/vue3';

const props = defineProps({
    kelompok: Object,
    paginasi: Object,
});

const bagian = [
    { key: 'hari_ini', label: 'Hari ini' },
    { key: 'kemarin', label: 'Kemarin' },
    { key: 'sebelumnya', label: 'Sebelumnya' },
];

const ikonTipe = (tipe) => ({
    gajian_h1: 'M15 17h5l-1.4-1.4A2 2 0 0 1 18 14.2V11a6 6 0 0 0-5-5.9V4a1 1 0 0 0-2 0v1.1A6 6 0 0 0 6 11v3.2a2 2 0 0 1-.6 1.4L4 17h5m2 0a2 2 0 0 0 4 0',
    gajian_hari_ini: 'M12 8v4l3 2m6-2a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z',
    cek_gaji: 'M9 12l2 2 4-4m6 2a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z',
    lupa_absen: 'M8 6V3m8 3V3M4 10h16M5 5h14a1 1 0 0 1 1 1v13H4V6a1 1 0 0 1 1-1Z',
}[tipe] || 'M12 8v4l3 2m6-2a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z');

function waktuRelatif(nilai) {
    if (!nilai) return '';

    const selisihDetik = Math.round((new Date(nilai).getTime() - Date.now()) / 1000);
    const unit = Math.abs(selisihDetik) < 60
        ? ['second', 1]
        : Math.abs(selisihDetik) < 3600
            ? ['minute', 60]
            : Math.abs(selisihDetik) < 86400
                ? ['hour', 3600]
                : ['day', 86400];

    return new Intl.RelativeTimeFormat('id', { numeric: 'auto' })
        .format(Math.round(selisihDetik / unit[1]), unit[0]);
}
</script>

<template>
    <AppLayout>
        <Head title="Notifikasi" />
        <div class="max-w-6xl">
        <header class="mb-5 flex items-center justify-between gap-3 lg:mb-8">
            <div>
                <p class="text-xs font-semibold uppercase tracking-wide text-muted">Pusat notifikasi</p>
                <h1 class="text-2xl font-semibold">Notifikasi</h1>
            </div>
            <Link
                href="/notifikasi/baca-semua"
                method="post"
                as="button"
                preserve-scroll
                class="app-button-secondary px-3 text-xs"
            >
                Tandai semua dibaca
            </Link>
        </header>

        <Card v-if="!Object.values(kelompok).some((item) => item.length)" tone="soft" padding="p-8" class="text-center">
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" class="mx-auto h-10 w-10 text-muted" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9m-8 12a2 2 0 0 0 4 0" />
            </svg>
            <h2 class="mt-3 font-semibold">Belum ada notifikasi</h2>
            <p class="mt-1 text-sm text-muted">Pengingat gajian dan absensi akan muncul di sini.</p>
        </Card>

        <div v-else class="grid gap-5 md:grid-cols-2">
            <section v-for="group in bagian" v-show="kelompok[group.key]?.length" :key="group.key">
                <h2 class="mb-2 text-sm font-semibold text-muted">{{ group.label }}</h2>
                <Card padding="p-0" class="divide-y divide-stone-100">
                    <Link
                        v-for="item in kelompok[group.key]"
                        :key="item.id"
                        :href="`/notifikasi/${item.id}/baca`"
                        method="post"
                        as="button"
                        class="flex min-h-20 w-full items-start gap-3 rounded-3xl px-4 py-4 text-left hover:bg-surface-soft focus-visible:z-10 focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-ink"
                    >
                        <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-full bg-surface-soft text-ink">
                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" class="h-5 w-5" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" :d="ikonTipe(item.tipe)" />
                            </svg>
                        </span>
                        <span class="min-w-0 flex-1">
                            <span class="flex items-center gap-2">
                                <span class="font-semibold">{{ item.judul }}</span>
                                <span v-if="!item.dibaca" class="h-2 w-2 shrink-0 rounded-full bg-ink" aria-label="Belum dibaca"></span>
                            </span>
                            <span class="mt-1 block text-sm text-muted">{{ item.pesan }}</span>
                            <span class="mt-1 block text-xs text-muted">{{ waktuRelatif(item.dibuat_at) }}</span>
                        </span>
                    </Link>
                </Card>
            </section>

            <nav v-if="paginasi.tautan_sebelumnya || paginasi.tautan_berikutnya" class="flex justify-between gap-3" aria-label="Navigasi notifikasi">
                <Link v-if="paginasi.tautan_sebelumnya" :href="paginasi.tautan_sebelumnya" class="app-button-secondary">Lebih baru</Link>
                <span v-else></span>
                <Link v-if="paginasi.tautan_berikutnya" :href="paginasi.tautan_berikutnya" class="app-button-secondary">Muat lebih lama</Link>
            </nav>
        </div>
        </div>
    </AppLayout>
</template>
