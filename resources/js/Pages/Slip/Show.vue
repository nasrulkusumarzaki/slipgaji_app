<script setup>
import Card from '@/Components/Card.vue';
import StatusChip from '@/Components/StatusChip.vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

const props = defineProps({
    slip: Object,
});
const caraHitungTerbuka = ref(false);
const form = useForm({
    gaji_diterima: props.slip.gaji_diterima ?? '',
    catatan_selisih: props.slip.catatan_selisih ?? '',
});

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

const rentangTanggal = (minggu) => `${tanggal(minggu.mulai)} – ${tanggal(minggu.selesai)}`;
const namaHari = (nilai) => new Intl.DateTimeFormat('id-ID', { weekday: 'long' })
    .format(new Date(`${nilai}T00:00:00`));

const hasilPencocokan = computed(() => {
    if (props.slip.selisih_diterima === null) return null;
    if (props.slip.selisih_diterima === 0) return { teks: 'Sesuai', kelas: 'bg-status-paid-bg text-status-paid-text' };
    if (props.slip.selisih_diterima < 0) return {
        teks: `Kurang ${rupiah(Math.abs(props.slip.selisih_diterima))}`,
        kelas: 'bg-red-100 text-red-900',
    };
    return { teks: `Lebih ${rupiah(props.slip.selisih_diterima)}`, kelas: 'bg-status-pending-bg text-status-pending-text' };
});

function simpanPencocokan() {
    form.post(`/slip/${props.slip.id}/diterima`, {
        preserveScroll: true,
        onSuccess: (page) => {
            form.gaji_diterima = page.props.slip.gaji_diterima;
            form.catatan_selisih = page.props.slip.catatan_selisih || '';
        },
    });
}
</script>

<template>
    <AppLayout>
        <Head :title="`Slip ${slip.nomor}`" />
        <header class="mb-5 lg:mb-8">
            <Link href="/slip" class="text-sm font-semibold text-teal-700">← Kembali ke riwayat</Link>
            <div class="mt-4 flex items-start justify-between gap-3">
                <div>
                    <p class="text-xs text-stone-500">{{ slip.nomor }}</p>
                    <h1 class="mt-1 text-2xl font-bold" :style="{ color: slip.warna }">{{ slip.nama_pekerjaan }}</h1>
                </div>
                <StatusChip :status="slip.status" :label="slip.status === 'cair' ? 'Udah Cair' : 'Ngegantung'" />
            </div>
        </header>

        <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-12">
        <Card class="mb-4 md:col-span-1 xl:col-span-4" padding="p-5">
            <h2 class="mb-3 font-semibold tracking-tight">Periode kerja</h2>
            <dl class="grid grid-cols-2 gap-3 text-sm">
                <div>
                    <dt class="text-stone-500">Mulai</dt>
                    <dd class="mt-1 font-semibold">{{ tanggal(slip.periode_mulai) }}</dd>
                </div>
                <div>
                    <dt class="text-stone-500">Selesai</dt>
                    <dd class="mt-1 font-semibold">{{ tanggal(slip.periode_selesai) }}</dd>
                </div>
                <div class="col-span-2 border-t border-stone-100 pt-3">
                    <dt class="text-stone-500">Tanggal cair</dt>
                    <dd class="mt-1 font-semibold">{{ tanggal(slip.tanggal_cair) }}</dd>
                </div>
            </dl>
        </Card>

        <Card class="mb-4 md:col-span-1 xl:col-span-5" padding="p-5">
            <h2 class="mb-3 font-semibold tracking-tight">Rincian gaji</h2>
            <dl class="space-y-3 text-sm">
                <div class="flex justify-between gap-3">
                    <dt>Gaji pokok</dt>
                    <dd class="font-semibold">{{ rupiah(slip.gaji_pokok) }}</dd>
                </div>
                <div class="flex justify-between gap-3">
                    <dt>Lembur ({{ slip.jam_lembur }} jam × {{ rupiah(slip.tarif_lembur) }})</dt>
                    <dd class="font-semibold">{{ rupiah(slip.lembur) }}</dd>
                </div>
                <div class="flex justify-between gap-3">
                    <dt>
                        Bonus ({{ slip.minggu_bonus }} minggu × {{ rupiah(slip.tarif_bonus) }})
                        <span v-if="slip.minggu_hangus" class="mt-1 block text-xs text-amber-700">
                            {{ slip.minggu_hangus }} minggu hangus
                            <span v-for="minggu in slip.minggu_hangus_tanggal" :key="minggu.mulai" class="block">
                                {{ rentangTanggal(minggu) }}
                            </span>
                        </span>
                    </dt>
                    <dd class="font-semibold">{{ rupiah(slip.bonus) }}</dd>
                </div>
                <div class="flex justify-between border-t border-stone-200 pt-3 text-base font-bold">
                    <dt>Total</dt>
                    <dd class="text-ink">{{ rupiah(slip.total) }}</dd>
                </div>
            </dl>
        </Card>

        <Card class="mb-5 md:col-span-2 xl:col-span-3" padding="p-5">
            <h2 class="mb-3 font-semibold tracking-tight">Ringkasan kehadiran</h2>
            <dl class="grid grid-cols-2 gap-3 text-sm">
                <div v-for="(jumlah, status) in slip.kehadiran" :key="status" class="rounded-2xl bg-surface-soft p-3">
                    <dt class="capitalize text-stone-500">{{ status }}</dt>
                    <dd class="mt-1 font-bold">{{ jumlah }} hari</dd>
                </div>
            </dl>
        </Card>
        </div>

        <Card as="section" class="mb-5 max-w-full overflow-hidden" padding="p-0">
            <button
                type="button"
                class="flex min-h-14 w-full items-center justify-between px-5 py-4 text-left font-semibold transition-colors hover:bg-surface-soft focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-ink"
                :aria-expanded="caraHitungTerbuka"
                @click="caraHitungTerbuka = !caraHitungTerbuka"
            >
                Cara hitungnya
                <span aria-hidden="true">{{ caraHitungTerbuka ? '−' : '+' }}</span>
            </button>
            <div v-if="caraHitungTerbuka" class="space-y-4 bg-white p-5">
                <div v-if="slip.absensi_berubah" role="alert" class="rounded-xl bg-amber-100 p-3 text-sm font-semibold text-amber-900">
                    Absensi berubah sejak slip ini dibuat. Selisih hitungan saat ini:
                    {{ rupiah(slip.selisih_absensi) }}.
                </div>
                <ul class="space-y-1 text-sm text-stone-600">
                    <li v-for="rumus in slip.cara_hitung.rumus" :key="rumus">{{ rumus }}</li>
                </ul>

                <div>
                    <h3 class="mb-2 font-bold">Rincian per tanggal</h3>
                    <div class="overflow-x-auto">
                        <table class="w-full min-w-[620px] text-left text-xs">
                            <thead class="bg-surface-soft text-muted">
                                <tr>
                                    <th class="p-2">Tanggal</th>
                                    <th class="p-2">Status</th>
                                    <th class="p-2">Shift / jam</th>
                                    <th class="p-2">Lembur</th>
                                    <th class="p-2">Pokok</th>
                                    <th class="p-2">Lembur (Rp)</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="hari in slip.cara_hitung.harian" :key="hari.tanggal" class="border-t border-line">
                                    <td class="p-2 capitalize">{{ namaHari(hari.tanggal) }}, {{ tanggal(hari.tanggal) }}</td>
                                    <td class="p-2 capitalize">{{ hari.status || 'Belum diisi' }}</td>
                                    <td class="p-2">
                                        <template v-if="hari.shift">
                                            {{ hari.shift.nama }} {{ hari.shift.jam_mulai }}–{{ hari.shift.jam_selesai }}
                                            ({{ hari.shift.durasi_jam }} jam)
                                        </template>
                                        <template v-else-if="hari.jam_kerja">
                                            Tanpa shift ({{ hari.jam_kerja }} jam)
                                        </template>
                                        <template v-else>—</template>
                                    </td>
                                    <td class="p-2">{{ hari.jam_lembur }} jam</td>
                                    <td class="p-2">{{ rupiah(hari.kontribusi_pokok) }}</td>
                                    <td class="p-2">{{ rupiah(hari.kontribusi_lembur) }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>

                <div>
                    <h3 class="mb-2 font-bold">Rincian minggu bonus</h3>
                    <ul class="space-y-2 text-sm">
                        <li v-for="minggu in slip.cara_hitung.mingguan" :key="minggu.mulai" class="rounded-2xl bg-surface-soft p-3">
                            <p>{{ rentangTanggal(minggu) }}:
                                <strong>{{ minggu.status === 'bonus' ? 'mendapat bonus' : minggu.status === 'hangus' ? 'bonus hangus' : minggu.status === 'tanpa_masuk' ? 'tidak ada hari Masuk' : 'dihitung di periode lain' }}</strong>
                            </p>
                            <p v-for="penyebab in minggu.penyebab_hangus" :key="penyebab.tanggal" class="mt-1 text-xs text-amber-800">
                                Hangus karena {{ penyebab.status }} pada {{ tanggal(penyebab.tanggal) }}.
                            </p>
                        </li>
                    </ul>
                </div>
            </div>
        </Card>

        <div class="grid gap-4 md:grid-cols-2">
        <Card v-if="slip.dapat_dicek" class="mb-5 md:col-span-1" padding="p-5">
            <h2 class="mb-3 font-semibold tracking-tight">Gaji yang kamu terima</h2>
            <form class="space-y-3" @submit.prevent="simpanPencocokan">
                <label class="block text-sm font-semibold">
                    Nominal yang diterima
                    <input
                        v-model="form.gaji_diterima"
                        type="number"
                        min="0"
                        step="1"
                        required
                        class="app-input"
                    >
                    <span v-if="form.errors.gaji_diterima" class="text-sm text-red-600">{{ form.errors.gaji_diterima }}</span>
                </label>
                <label class="block text-sm font-semibold">
                    Catatan (opsional)
                    <input v-model="form.catatan_selisih" type="text" maxlength="255" class="app-input">
                    <span v-if="form.errors.catatan_selisih" class="text-sm text-red-600">{{ form.errors.catatan_selisih }}</span>
                </label>
                <button type="submit" :disabled="form.processing" class="app-button-primary w-full">
                    Simpan pencocokan
                </button>
            </form>
            <p v-if="hasilPencocokan" class="mt-3 rounded-xl px-3 py-2 text-sm font-bold" :class="hasilPencocokan.kelas">
                {{ hasilPencocokan.teks }}
            </p>
        </Card>

        <a
            :href="`/slip/${slip.id}/pdf`"
            class="app-button-primary mb-5 block w-full self-start md:mt-5"
        >
            Unduh PDF
        </a>
        </div>
    </AppLayout>
</template>
