<script setup>
import Card from '@/Components/Card.vue';
import AngkaHitung from '@/Components/AngkaHitung.vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import { Head, Link, usePage } from '@inertiajs/vue3';
import { computed, onMounted, ref } from 'vue';
import GrafikPendapatan from '@/Components/GrafikPendapatan.vue';

const props = defineProps({
    profil: Object,
    total: Number,
    status: Object,
    cards: Array,
    gajianTerdekat: Object,
    grafik: Array,
    pushAktif: Boolean,
});
const page = usePage();
const jumlahPengingatBelumDibaca = computed(() => Number(page.props.pengingatBelumDibaca || 0));
const bannerDitutup = ref(false);

const rupiah = (nilai) => new Intl.NumberFormat('id-ID', {
    style: 'currency',
    currency: 'IDR',
    maximumFractionDigits: 0,
}).format(nilai || 0);

const tanggal = (nilai) => nilai
    ? new Intl.DateTimeFormat('id-ID', { day: 'numeric', month: 'long', year: 'numeric' }).format(new Date(`${nilai}T00:00:00`))
    : '-';

const hariIni = new Intl.DateTimeFormat('id-ID', {
    weekday: 'long',
    day: 'numeric',
    month: 'long',
    year: 'numeric',
    timeZone: 'Asia/Jakarta',
}).format(new Date());

const tanggalSingkat = (nilai, sertakanTahun = true) => {
    if (!nilai) return '-';

    return new Intl.DateTimeFormat('id-ID', {
        day: 'numeric',
        month: 'short',
        ...(sertakanTahun ? { year: 'numeric' } : {}),
    }).format(new Date(`${nilai}T00:00:00`));
};

const tanggalAbsensi = (nilai) => nilai
    ? new Intl.DateTimeFormat('id-ID', {
        weekday: 'long',
        day: 'numeric',
        month: 'long',
        year: 'numeric',
    }).format(new Date(`${nilai}T00:00:00`))
    : null;

const rentangPeriode = (mulai, selesai) => {
    const tahunBerbeda = mulai.slice(0, 4) !== selesai.slice(0, 4);
    return `${tanggalSingkat(mulai, tahunBerbeda)} – ${tanggalSingkat(selesai)}`;
};

const sisaHari = computed(() => {
    if (!props.gajianTerdekat) return null;
    const hariIni = new Date();
    hariIni.setHours(0, 0, 0, 0);
    const target = new Date(`${props.gajianTerdekat.tanggal}T00:00:00`);
    return Math.max(0, Math.ceil((target - hariIni) / 86400000));
});

const grafikMax = computed(() => Math.max(...props.grafik.map((item) => item.total), 1));
const inisial = computed(() => props.profil?.nama
    ?.split(/\s+/)
    .filter(Boolean)
    .slice(0, 2)
    .map((bagian) => bagian[0])
    .join('')
    .toUpperCase() || '?');

const pushDidukung = computed(() => typeof window !== 'undefined'
    && 'serviceWorker' in navigator
    && 'PushManager' in window
    && 'Notification' in window);

onMounted(() => {
    try {
        bannerDitutup.value = window.localStorage.getItem('slip-gaji-banner-notifikasi') === 'tutup';
    } catch (error) {
        console.error('Status banner notifikasi tidak dapat dibaca.', error);
    }
});

function tutupBannerNotifikasi() {
    try {
        window.localStorage.setItem('slip-gaji-banner-notifikasi', 'tutup');
    } catch (error) {
        console.error('Status banner notifikasi tidak dapat disimpan.', error);
    }
    bannerDitutup.value = true;
}
</script>

<template>
    <AppLayout>
        <Head title="Dashboard" />
        <header class="mb-5 flex items-center justify-between lg:mb-8">
            <div>
                <p class="text-xs font-semibold uppercase tracking-wide text-teal-700">Slip Gaji</p>
                <h1 class="text-2xl font-semibold tracking-tight">Hai, {{ profil.nama }}</h1>
                <p class="text-sm text-muted">Ringkasan pendapatanmu</p>
                <p class="mt-2 inline-flex items-center gap-2 rounded-full bg-surface-soft px-3 py-1.5 text-xs font-medium text-ink">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" class="h-4 w-4 shrink-0" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M8 3v3m8-3v3M4 10h16M5 5h14a1 1 0 0 1 1 1v13H4V6a1 1 0 0 1 1-1Z" />
                    </svg>
                    <time>{{ hariIni }}</time>
                </p>
            </div>
            <div class="flex items-center gap-2">
                <Link
                    href="/notifikasi"
                    :aria-label="`Notifikasi, ${jumlahPengingatBelumDibaca} belum dibaca`"
                    class="relative flex h-11 w-11 items-center justify-center rounded-full bg-white text-ink transition-colors duration-200 hover:bg-surface-soft focus-visible:ring-2 focus-visible:ring-ink"
                >
                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="h-6 w-6" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9m-8 12a2 2 0 0 0 4 0" />
                    </svg>
                    <span v-if="jumlahPengingatBelumDibaca" class="absolute -right-1 -top-1 min-w-5 rounded-full bg-ink px-1 py-0.5 text-center text-[10px] font-bold leading-none text-white">
                        {{ jumlahPengingatBelumDibaca > 9 ? '9+' : jumlahPengingatBelumDibaca }}
                    </span>
                </Link>
                <img v-if="profil.foto" :src="profil.foto" :alt="`Foto ${profil.nama}`" class="h-12 w-12 rounded-full object-cover" />
                <div v-else class="flex h-12 w-12 items-center justify-center rounded-full bg-teal-100 font-bold text-teal-800">{{ inisial }}</div>
            </div>
        </header>

        <div class="grid gap-4 lg:grid-cols-12 lg:gap-5">
        <Link href="/notifikasi" class="mb-4 flex min-h-14 items-center justify-between gap-3 rounded-3xl bg-surface-soft px-4 py-3 text-sm transition-colors duration-200 hover:bg-stone-100 focus-visible:ring-2 focus-visible:ring-ink lg:col-span-12 lg:mb-0">
            <span>
                <span class="block font-bold">Notifikasi</span>
                <span class="text-stone-500">
                    {{ jumlahPengingatBelumDibaca ? `${jumlahPengingatBelumDibaca} pengingat belum dibaca` : 'Tidak ada pengingat baru' }}
                </span>
            </span>
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" class="h-5 w-5 shrink-0 text-ink" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m9 18 6-6-6-6" /></svg>
        </Link>

        <section v-if="pushDidukung && !pushAktif && !bannerDitutup" class="mb-4 flex items-center justify-between gap-3 rounded-3xl bg-surface-soft px-4 py-3 lg:col-span-12 lg:mb-0">
            <Link href="/profil" class="min-w-0 min-h-11 flex-1 content-center text-sm font-semibold text-ink">
                Aktifkan notifikasi di perangkat ini
            </Link>
            <button type="button" aria-label="Tutup ajakan notifikasi" class="flex h-11 w-11 shrink-0 items-center justify-center rounded-full text-ink hover:bg-white focus-visible:ring-2 focus-visible:ring-ink" @click="tutupBannerNotifikasi">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" class="h-5 w-5" aria-hidden="true"><path stroke-linecap="round" d="m6 6 12 12M18 6 6 18" /></svg>
            </button>
        </section>

        <Card tone="dark" padding="p-5" class="mb-4 lg:col-span-7 lg:mb-0 lg:flex lg:min-h-44 lg:flex-col lg:justify-center lg:p-8">
            <p class="text-sm text-white/70">Pendapatan bulan ini</p>
            <p class="mt-1 text-3xl font-semibold tabular-nums tracking-tight"><AngkaHitung :nilai="total" :durasi="1500" /></p>
        </Card>

        <section class="mb-5 grid grid-cols-3 gap-2 lg:col-span-5 lg:mb-0 lg:grid-cols-1">
            <article class="rounded-3xl bg-status-running-bg p-3">
                <p class="text-xs font-bold text-blue-700">Berjalan</p>
                <p class="mt-2 text-sm font-semibold tabular-nums text-ink"><AngkaHitung :nilai="status.berjalan" :tunda="100" /></p>
            </article>
            <article class="rounded-3xl bg-status-pending-bg p-3">
                <p class="text-xs font-bold text-status-pending-text">Ngegantung</p>
                <p class="mt-2 text-sm font-semibold tabular-nums text-ink"><AngkaHitung :nilai="status.ngegantung" :tunda="200" /></p>
            </article>
            <article class="rounded-3xl bg-status-paid-bg p-3">
                <p class="text-xs font-bold text-status-paid-text">Udah Cair</p>
                <p class="mt-2 text-sm font-semibold tabular-nums text-ink"><AngkaHitung :nilai="status.cair" :tunda="300" /></p>
            </article>
        </section>

        <Card v-if="gajianTerdekat" tone="dark" padding="p-5" class="mb-5 lg:col-span-5 lg:mb-0 lg:p-7">
            <div class="flex items-start justify-between">
                <div>
                    <p class="text-xs font-semibold uppercase tracking-wide text-white/55">Gajian terdekat</p>
                    <p class="mt-1 font-semibold">{{ gajianTerdekat.nama }}</p>
                    <p class="text-sm text-white/70">{{ tanggal(gajianTerdekat.tanggal) }}</p>
                </div>
                <div class="text-right">
                    <p class="text-lg font-semibold"><AngkaHitung :nilai="sisaHari" awalan="" akhiran=" hari" :durasi="800" /></p>
                    <p class="text-xs text-white/55">{{ gajianTerdekat.estimasi ? 'Estimasi' : 'Sudah pasti' }}</p>
                </div>
            </div>
            <p class="mt-3 text-2xl font-semibold tabular-nums tracking-tight"><AngkaHitung :nilai="gajianTerdekat.nominal" :durasi="1500" :tunda="150" /></p>
        </Card>

        <section v-if="cards.length" class="mb-5 space-y-3 lg:col-span-7 lg:mb-0">
            <h2 class="text-lg font-semibold tracking-tight">Pekerjaan</h2>
            <div class="grid gap-3 2xl:grid-cols-2">
            <Card v-for="card in cards" :key="card.id" as="article" padding="p-5" class="self-start">
                    <div class="min-w-0">
                        <p class="font-semibold">{{ card.nama }}</p>
                        <p class="mt-1 text-xs leading-5 text-muted">
                            {{ card.jenis === 'utama' ? 'Utama' : 'Sampingan' }} · {{ card.label_hitungan }} · {{ card.label_gajian }}
                        </p>
                        <p class="mt-2 text-xs text-muted">
                            <span class="font-medium text-ink">Absensi terakhir:</span>
                            {{ tanggalAbsensi(card.tanggal_absensi_terakhir) || 'Belum ada absensi' }}
                        </p>
                    </div>
                    <div v-if="card.langsung_cair" class="mt-3 rounded-2xl bg-status-pending-bg p-3 text-sm text-status-pending-text">Dibayar langsung setiap absensi masuk</div>
                    <div v-else class="mt-3 grid min-w-0 grid-cols-3 gap-1.5 text-center sm:gap-2">
                        <div class="min-w-0 overflow-hidden rounded-2xl bg-status-running-bg px-1.5 py-3"><p class="whitespace-nowrap text-[10px] font-medium text-status-running-text">Berjalan</p><p class="mt-1 whitespace-nowrap text-[10px] font-semibold leading-4 tabular-nums sm:text-[11px]"><AngkaHitung :nilai="card.berjalan" /></p></div>
                        <div class="min-w-0 overflow-hidden rounded-2xl bg-status-pending-bg px-1.5 py-3"><p class="whitespace-nowrap text-[10px] font-medium text-status-pending-text">Ngegantung</p><p class="mt-1 whitespace-nowrap text-[10px] font-semibold leading-4 tabular-nums sm:text-[11px]"><AngkaHitung :nilai="card.ngegantung" :tunda="100" /></p></div>
                        <div class="min-w-0 overflow-hidden rounded-2xl bg-status-paid-bg px-1.5 py-3"><p class="whitespace-nowrap text-[10px] font-medium text-status-paid-text">Cair</p><p class="mt-1 whitespace-nowrap text-[10px] font-semibold leading-4 tabular-nums sm:text-[11px]"><AngkaHitung :nilai="card.cair" :tunda="200" /></p></div>
                    </div>
                    <div v-if="!card.langsung_cair" class="mt-4 flex flex-wrap items-center justify-between gap-x-3 gap-y-2 text-xs">
                        <span class="text-muted">Periode {{ rentangPeriode(card.periode_mulai, card.periode_selesai) }}</span>
                        <span class="rounded-full bg-surface-soft px-3 py-1.5 font-medium text-ink">Cair {{ tanggalSingkat(card.tanggal_cair) }}</span>
                    </div>
                    <Link :href="`/slip?pekerjaan=${card.id}`" class="mt-2 inline-flex min-h-11 items-center text-sm font-semibold text-ink underline decoration-line underline-offset-4 hover:decoration-ink">
                        Lihat slip
                    </Link>
            </Card>
            </div>
        </section>

        <Card v-else tone="soft" padding="p-8" class="mb-5 text-center lg:col-span-7 lg:mb-0">
            <p class="font-bold">Belum ada pekerjaan</p>
            <p class="mt-1 text-sm text-stone-500">Tambahkan pekerjaan pertama untuk mulai mencatat gaji.</p>
        </Card>
        <GrafikPendapatan :grafik="grafik" class="mb-5 lg:col-span-12 lg:mb-0" />
        </div>
    </AppLayout>
</template>