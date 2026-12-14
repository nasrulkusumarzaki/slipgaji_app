<script setup>
import Card from '@/Components/Card.vue';
import PillTabs from '@/Components/PillTabs.vue';
import StatusChip from '@/Components/StatusChip.vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

const props = defineProps({
    slips: Object,
    pekerjaans: Array,
    filter: Object,
});

const pekerjaanDipilih = ref(props.filter.pekerjaan ? String(props.filter.pekerjaan) : '');
const statusDipilih = ref(props.filter.status || '');
const pencocokanDipilih = ref(props.filter.pencocokan || '');

const rupiah = (nilai) => new Intl.NumberFormat('id-ID', {
    style: 'currency',
    currency: 'IDR',
    maximumFractionDigits: 0,
}).format(nilai || 0);

const tanggal = (nilai) => new Intl.DateTimeFormat('id-ID', {
    day: 'numeric',
    month: 'long',
    year: 'numeric',
}).format(new Date(`${nilai}T00:00:00`));

const kelompokBulan = computed(() => {
    const kelompok = new Map();
    for (const slip of props.slips.data) {
        const bulan = slip.periode_selesai.slice(0, 7);
        if (!kelompok.has(bulan)) {
            kelompok.set(bulan, []);
        }
        kelompok.get(bulan).push(slip);
    }

    return [...kelompok.entries()].map(([bulan, daftar]) => ({
        bulan,
        label: new Intl.DateTimeFormat('id-ID', { month: 'long', year: 'numeric' })
            .format(new Date(`${bulan}-01T00:00:00`)),
        slips: daftar,
    }));
});

function terapkanFilter() {
    const parameter = {};
    if (pekerjaanDipilih.value) parameter.pekerjaan = pekerjaanDipilih.value;
    if (statusDipilih.value) parameter.status = statusDipilih.value;
    if (pencocokanDipilih.value) parameter.pencocokan = pencocokanDipilih.value;
    router.get('/slip', parameter, { preserveState: true, preserveScroll: true, replace: true });
}

function hapusSlip(slip) {
    if (window.confirm(`Hapus slip ${slip.nomor} dari riwayat?`)) {
        router.delete(`/slip/${slip.id}`, { preserveScroll: true });
    }
}
</script>

<template>
    <AppLayout>
        <Head title="Riwayat Slip" />
        <header class="mb-5">
            <p class="text-xs font-semibold uppercase tracking-wide text-teal-700">Pendapatan</p>
            <h1 class="text-2xl font-bold">Slip Gaji</h1>
        </header>

        <PillTabs class="mb-5" :tabs="[
            { href: '/slip', label: 'Riwayat', active: true },
            { href: '/slip/rekap', label: 'Rekap bulanan', active: false },
        ]" />

        <Card class="mb-5 grid grid-cols-1 gap-4 sm:grid-cols-3" padding="p-5">
            <label class="text-xs font-semibold text-stone-600">
                Pekerjaan
                <select v-model="pekerjaanDipilih" class="mt-1 w-full rounded-lg border-stone-300 text-sm" @change="terapkanFilter">
                    <option value="">Semua pekerjaan</option>
                    <option v-for="pekerjaan in pekerjaans" :key="pekerjaan.id" :value="String(pekerjaan.id)">
                        {{ pekerjaan.nama }}
                    </option>
                </select>
            </label>
            <label class="text-xs font-semibold text-stone-600">
                Status
                <select v-model="statusDipilih" class="mt-1 w-full rounded-lg border-stone-300 text-sm" @change="terapkanFilter">
                    <option value="">Semua status</option>
                    <option value="ngegantung">Ngegantung</option>
                    <option value="cair">Cair</option>
                </select>
            </label>
            <label class="text-xs font-semibold text-stone-600">
                Pencocokan gaji
                <select v-model="pencocokanDipilih" class="mt-1 w-full rounded-lg border-stone-300 text-sm" @change="terapkanFilter">
                    <option value="">Semua</option>
                    <option value="ada_selisih">Ada selisih</option>
                    <option value="belum_dicek">Belum dicek</option>
                </select>
            </label>
        </Card>

        <section v-if="slips.data.length" class="space-y-5">
            <div v-for="kelompok in kelompokBulan" :key="kelompok.bulan">
                <h2 class="mb-2 text-sm font-bold capitalize text-stone-600">{{ kelompok.label }}</h2>
                <div class="grid gap-3 md:grid-cols-2 2xl:grid-cols-3">
                    <Card
                        v-for="slip in kelompok.slips"
                        :key="slip.id"
                        as="article"
                        padding="p-4"
                    >
                        <div class="flex items-start justify-between gap-3">
                            <Link :href="`/slip/${slip.id}`" class="min-w-0 flex-1">
                                <p class="truncate font-bold" :style="{ color: slip.warna }">{{ slip.nama_pekerjaan }}</p>
                                <p class="mt-1 text-xs text-stone-500">
                                    {{ tanggal(slip.periode_mulai) }} – {{ tanggal(slip.periode_selesai) }}
                                </p>
                                <p class="mt-1 text-xs text-stone-500">Cair {{ tanggal(slip.tanggal_cair) }}</p>
                            </Link>
                            <StatusChip :status="slip.status" :label="slip.status === 'cair' ? 'Udah Cair' : 'Ngegantung'" />
                        </div>
                        <div class="mt-3 flex items-end justify-between gap-3">
                            <div class="space-y-1">
                                <span v-if="slip.status === 'ngegantung'" class="block text-xs text-amber-700">
                                    Cair dalam {{ slip.sisa_hari }} hari
                                </span>
                                <span v-else class="block text-xs text-stone-500">{{ slip.nomor }}</span>
                                <span v-if="slip.dicek_at && slip.selisih === 0" class="flex items-center gap-2 text-xs font-semibold text-green-800">
                                    <span class="h-1.5 w-1.5 rounded-full bg-green-700" aria-hidden="true"></span>Sesuai
                                </span>
                                <span v-else-if="slip.dicek_at" class="flex items-center gap-2 text-xs font-semibold text-red-800">
                                    <span class="h-1.5 w-1.5 rounded-full bg-red-700" aria-hidden="true"></span>Ada selisih {{ rupiah(Math.abs(slip.selisih)) }}
                                </span>
                                <span v-else class="flex items-center gap-2 text-xs text-muted">
                                    <span class="h-1.5 w-1.5 rounded-full bg-stone-400" aria-hidden="true"></span>Belum dicek
                                </span>
                            </div>
                            <div class="flex shrink-0 items-center gap-3">
                                <span class="text-base font-semibold tabular-nums text-ink">{{ rupiah(slip.total) }}</span>
                                <button
                                    type="button"
                                    class="min-h-11 rounded-full bg-red-50 px-4 py-2 text-xs font-semibold text-red-800 transition-colors hover:bg-red-100 focus-visible:ring-2 focus-visible:ring-red-800"
                                    :aria-label="`Hapus slip ${slip.nomor}`"
                                    @click="hapusSlip(slip)"
                                >
                                    Hapus
                                </button>
                            </div>
                        </div>
                    </Card>
                </div>
            </div>

            <div class="flex items-center justify-between rounded-3xl bg-surface-soft px-4 py-3 text-sm">
                <Link
                    v-if="slips.prev_page_url"
                    :href="slips.prev_page_url"
                    class="font-semibold text-teal-700"
                >Sebelumnya</Link>
                <span v-else class="text-stone-300">Sebelumnya</span>
                <span class="text-xs text-stone-500">Halaman {{ slips.current_page }} dari {{ slips.last_page }}</span>
                <Link
                    v-if="slips.next_page_url"
                    :href="slips.next_page_url"
                    class="font-semibold text-teal-700"
                >Berikutnya</Link>
                <span v-else class="text-stone-300">Berikutnya</span>
            </div>
        </section>

        <Card v-else tone="soft" padding="p-8" class="text-center">
            <div class="mx-auto flex h-12 w-12 items-center justify-center rounded-full bg-white text-ink">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" class="h-6 w-6" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M6 3h9l4 4v14H6zM14 3v5h5m-9 4h6m-6 4h6" />
                </svg>
            </div>
            <h2 class="mt-3 font-semibold">Belum ada slip gaji</h2>
            <p class="mt-1 text-sm text-stone-500">Slip akan muncul setelah periode kerja selesai.</p>
        </Card>
    </AppLayout>
</template>
