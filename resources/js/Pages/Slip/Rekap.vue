<script setup>
import Card from '@/Components/Card.vue';
import PemilihBulan from '@/Components/PemilihBulan.vue';
import PillTabs from '@/Components/PillTabs.vue';
import StatusChip from '@/Components/StatusChip.vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import { Head, router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

const props = defineProps({
    bulan: String,
    ringkasan: Object,
    perPekerjaan: Array,
});

const bulanDipilih = ref(props.bulan);

// Bulan terakhir yang boleh dipilih = bulan ini (format "YYYY-MM")
const sekarang = new Date();
const bulanIni = `${sekarang.getFullYear()}-${String(sekarang.getMonth() + 1).padStart(2, '0')}`;

const rupiah = (nilai) => new Intl.NumberFormat('id-ID', {
    style: 'currency',
    currency: 'IDR',
    maximumFractionDigits: 0,
}).format(nilai || 0);

const labelBulan = computed(() => new Intl.DateTimeFormat('id-ID', {
    month: 'long',
    year: 'numeric',
}).format(new Date(`${bulanDipilih.value}-01T00:00:00`)));

const nilaiMaksimum = computed(() => Math.max(...props.perPekerjaan.map((item) => item.total), 1));
const arahPerubahan = computed(() => props.ringkasan.selisih > 0
    ? 'naik'
    : props.ringkasan.selisih < 0 ? 'turun' : 'tetap');

function bukaBulan(nilai = bulanDipilih.value) {
    bulanDipilih.value = nilai;
    router.get('/slip/rekap', { bulan: nilai }, { preserveState: true, preserveScroll: true, replace: true });
}
</script>

<template>
    <AppLayout>
        <Head title="Rekap Bulanan" />
        <header class="mb-5 lg:mb-8">
            <p class="text-xs font-semibold uppercase tracking-wide text-teal-700">Pendapatan</p>
            <h1 class="text-2xl font-bold">Rekap bulanan</h1>
        </header>

        <PillTabs class="mb-5" :tabs="[
            { href: '/slip', label: 'Riwayat', active: false },
            { href: '/slip/rekap', label: 'Rekap bulanan', active: true },
        ]" />

        <div class="grid gap-4 lg:grid-cols-12 lg:gap-5">
        <div class="mb-1 lg:col-span-12 lg:mb-0">
            <PemilihBulan
                :model-value="bulanDipilih"
                :maks="bulanIni"
                :keterangan="`Pendapatan dikelompokkan berdasarkan bulan akhir periode kerja (${labelBulan}).`"
                @ubah="bukaBulan"
            />
        </div>

        <Card tone="dark" class="mb-4 lg:col-span-7 lg:mb-0 lg:flex lg:min-h-56 lg:flex-col lg:justify-center lg:p-8" padding="p-5">
            <p class="text-sm text-white/65">Total pendapatan {{ labelBulan }}</p>
            <p class="mt-1 text-3xl font-semibold tabular-nums tracking-tight">{{ rupiah(ringkasan.total) }}</p>
            <div class="mt-4 flex items-center justify-between gap-3 rounded-2xl bg-white/10 px-4 py-3 text-sm">
                <span>Dibanding bulan lalu</span>
                <span class="flex items-center gap-2 font-semibold tabular-nums">
                    <svg v-if="arahPerubahan !== 'tetap'" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" class="h-4 w-4" :class="arahPerubahan === 'naik' ? 'rotate-[-45deg]' : 'rotate-45'" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M5 12h14m-6-6 6 6-6 6" />
                    </svg>
                    {{ arahPerubahan === 'naik' ? 'Naik' : arahPerubahan === 'turun' ? 'Turun' : 'Tetap' }}
                    {{ rupiah(Math.abs(ringkasan.selisih)) }}
                </span>
            </div>
        </Card>

        <section class="mb-4 grid grid-cols-2 gap-3 lg:col-span-5 lg:mb-0 lg:grid-cols-1">
            <article class="rounded-3xl bg-status-paid-bg p-4">
                <StatusChip status="cair" label="Sudah cair" />
                <p class="mt-3 text-lg font-semibold tabular-nums text-ink">{{ rupiah(ringkasan.cair) }}</p>
            </article>
            <article class="rounded-3xl bg-status-pending-bg p-4">
                <StatusChip status="ngegantung" label="Masih ngegantung" />
                <p class="mt-3 text-lg font-semibold tabular-nums text-ink">{{ rupiah(ringkasan.ngegantung) }}</p>
            </article>
        </section>

        <section class="mb-4 grid grid-cols-2 gap-3 lg:col-span-6 lg:mb-0">
            <article class="rounded-3xl bg-white p-4">
                <p class="text-xs font-bold text-stone-600">Total selisih tercatat</p>
                <p class="mt-2 font-semibold tabular-nums" :class="ringkasan.total_selisih < 0 ? 'text-red-800' : ringkasan.total_selisih > 0 ? 'text-amber-900' : 'text-green-900'">
                    {{ rupiah(ringkasan.total_selisih) }}
                </p>
            </article>
            <article class="rounded-3xl bg-white p-4">
                <p class="text-xs font-bold text-stone-600">Slip belum dicek</p>
                <p class="mt-2 font-semibold tabular-nums">{{ ringkasan.belum_dicek }} slip</p>
            </article>
        </section>

        <Card class="mb-4 lg:col-span-6 lg:mb-0" padding="p-5">
            <h2 class="mb-4 font-semibold tracking-tight">Pecahan pendapatan</h2>
            <dl class="space-y-3 text-sm">
                <div class="flex items-center justify-between rounded-2xl bg-surface-soft px-4 py-3"><dt class="text-muted">Gaji pokok</dt><dd class="font-semibold tabular-nums">{{ rupiah(ringkasan.pokok) }}</dd></div>
                <div class="flex items-center justify-between rounded-2xl bg-surface-soft px-4 py-3"><dt class="text-muted">Lembur</dt><dd class="font-semibold tabular-nums">{{ rupiah(ringkasan.lembur) }}</dd></div>
                <div class="flex items-center justify-between rounded-2xl bg-surface-soft px-4 py-3"><dt class="text-muted">Bonus</dt><dd class="font-semibold tabular-nums">{{ rupiah(ringkasan.bonus) }}</dd></div>
            </dl>
        </Card>

        <Card class="mb-4 lg:col-span-12 lg:mb-0" padding="p-5">
            <h2 class="mb-4 font-semibold tracking-tight">Pendapatan per pekerjaan</h2>
            <div v-if="perPekerjaan.length" class="space-y-3">
                <div class="flex h-48 items-end gap-3" role="img" aria-label="Grafik batang pendapatan per pekerjaan">
                    <div v-for="(pekerjaan, indeks) in perPekerjaan" :key="pekerjaan.id" class="flex min-w-0 flex-1 flex-col items-center justify-end gap-2">
                        <span v-if="indeks === perPekerjaan.length - 1" class="max-w-full truncate rounded-full bg-ink px-2 py-1 text-[10px] font-semibold tabular-nums text-white">
                            {{ new Intl.NumberFormat('id-ID', { notation: 'compact', maximumFractionDigits: 0 }).format(pekerjaan.total) }}
                        </span>
                        <div class="w-full max-w-12 rounded-full transition-colors duration-200" :class="indeks === perPekerjaan.length - 1 ? 'bg-ink' : 'bg-surface-soft'" :style="{ height: `${Math.max(8, pekerjaan.total / nilaiMaksimum * 104)}px` }" :title="`${pekerjaan.nama}: ${rupiah(pekerjaan.total)}`"></div>
                        <span class="w-full truncate text-center text-[10px] text-muted">{{ pekerjaan.nama }}</span>
                    </div>
                </div>
            </div>
            <p v-else class="rounded-2xl bg-surface-soft p-4 text-sm text-muted">Belum ada pendapatan pada bulan ini.</p>
        </Card>
        </div>
    </AppLayout>
</template>