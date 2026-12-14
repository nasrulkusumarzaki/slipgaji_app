<script setup>
import Card from '@/Components/Card.vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { computed, watch } from 'vue';

const props = defineProps({ pekerjaan: Object });
const cutoffAwal = props.pekerjaan?.cutoff_1
    ?? (props.pekerjaan?.sistem_gajian === 'bulanan' ? 'akhir_bulan' : 15);

const form = useForm({
    nama: props.pekerjaan?.nama || '',
    jenis: props.pekerjaan?.jenis || 'sampingan',
    hitungan: props.pekerjaan?.hitungan || 'per_hari',
    gaji: props.pekerjaan?.gaji || 0,
    tarif_lembur: props.pekerjaan?.tarif_lembur || 0,
    bonus: props.pekerjaan?.bonus || 0,
    sistem_gajian: props.pekerjaan?.sistem_gajian || 'mingguan',
    cutoff_1: String(cutoffAwal),
    cair_mode: props.pekerjaan?.cair_mode || 'tanggal_tetap',
    cair_tanggal_1: props.pekerjaan?.cair_tanggal_1 || '',
    cair_tanggal_2: props.pekerjaan?.cair_tanggal_2 || '',
    cair_jeda_hari: props.pekerjaan?.cair_jeda_hari || 0,
    warna: props.pekerjaan?.warna || '#0f766e',
    aktif: props.pekerjaan?.aktif ?? true,
});

const langsungCair = computed(() => form.sistem_gajian === 'langsung_cair');
const bulanSingkat = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
const getLastDayOfMonth = (tanggal) => new Date(tanggal.getFullYear(), tanggal.getMonth() + 1, 0).getDate();
const tambahHari = (tanggal, jumlah) => new Date(
    tanggal.getFullYear(),
    tanggal.getMonth(),
    tanggal.getDate() + jumlah,
);
const formatTanggal = (tanggal) => `${tanggal.getDate()} ${bulanSingkat[tanggal.getMonth()]}`;

const periodeAktif = () => {
    const hariIni = new Date();
    const bulanIni = new Date(hariIni.getFullYear(), hariIni.getMonth(), 1);

    if (form.sistem_gajian === 'bulanan') {
        if (form.cutoff_1 === 'akhir_bulan') {
            return [bulanIni, new Date(hariIni.getFullYear(), hariIni.getMonth() + 1, 0)];
        }

        const cutoff = Number(form.cutoff_1) || 28;
        if (hariIni.getDate() <= cutoff) {
            return [
                new Date(hariIni.getFullYear(), hariIni.getMonth() - 1, cutoff + 1),
                new Date(hariIni.getFullYear(), hariIni.getMonth(), cutoff),
            ];
        }

        return [
            new Date(hariIni.getFullYear(), hariIni.getMonth(), cutoff + 1),
            new Date(hariIni.getFullYear(), hariIni.getMonth() + 1, cutoff),
        ];
    }

    if (form.sistem_gajian === 'dua_mingguan') {
        const cutoff = Number(form.cutoff_1) || 15;
        return hariIni.getDate() <= cutoff
            ? [bulanIni, new Date(hariIni.getFullYear(), hariIni.getMonth(), cutoff)]
            : [
                new Date(hariIni.getFullYear(), hariIni.getMonth(), cutoff + 1),
                new Date(hariIni.getFullYear(), hariIni.getMonth() + 1, 0),
            ];
    }

    const hariSejakSenin = (hariIni.getDay() + 6) % 7;

    return [tambahHari(hariIni, -hariSejakSenin), tambahHari(hariIni, 6 - hariSejakSenin)];
};

const tanggalCairPreview = (akhirPeriode) => {
    if (form.cair_mode === 'akhir_bulan') {
        return new Date(akhirPeriode.getFullYear(), akhirPeriode.getMonth() + 1, 0);
    }

    if (form.cair_mode === 'jeda_hari') {
        return tambahHari(akhirPeriode, Number(form.cair_jeda_hari) || 0);
    }

    const tanggalTetap = [form.cair_tanggal_1, form.cair_tanggal_2]
        .map(Number)
        .filter((tanggal) => tanggal >= 1 && tanggal <= 31)
        .sort((a, b) => a - b);

    for (let offset = 0; offset <= 2; offset++) {
        const bulan = new Date(akhirPeriode.getFullYear(), akhirPeriode.getMonth() + offset, 1);
        for (const tanggal of tanggalTetap) {
            const cair = new Date(
                bulan.getFullYear(),
                bulan.getMonth(),
                Math.min(tanggal, getLastDayOfMonth(bulan)),
            );
            if (cair > akhirPeriode) return cair;
        }
    }

    return akhirPeriode;
};

const previewPeriode = computed(() => {
    if (langsungCair.value) return 'Absensi Masuk langsung membuat slip berstatus Cair.';

    const [mulai, selesai] = periodeAktif();
    const periode = mulai.getMonth() === selesai.getMonth()
        && mulai.getFullYear() === selesai.getFullYear()
        ? `${mulai.getDate()} - ${formatTanggal(selesai)}`
        : `${formatTanggal(mulai)} - ${formatTanggal(selesai)}`;

    return `Periode ${periode}, Cair ${formatTanggal(tanggalCairPreview(selesai))}. Status Berjalan selama periode, Ngegantung setelah tutup, lalu Cair pada tanggal tersebut.`;
});

watch(() => form.sistem_gajian, (sistemGajian) => {
    if (sistemGajian === 'dua_mingguan' && form.cutoff_1 === 'akhir_bulan') {
        form.cutoff_1 = '15';
    }
});

const submit = () => {
    form.transform((data) => ({
        ...data,
        cutoff_1: data.cutoff_1 === 'akhir_bulan' || data.cutoff_1 === ''
            ? null
            : Number(data.cutoff_1),
    }));

    if (props.pekerjaan) form.put(`/pekerjaan/${props.pekerjaan.id}`);
    else form.post('/pekerjaan');
};

const warnaPilihan = ['#0f766e', '#b45309', '#1d4ed8', '#7c3aed', '#be123c', '#475569'];
const shiftForm = useForm({
    nama: '',
    jam_mulai: '',
    jam_selesai: '',
});

const simpanShift = () => {
    shiftForm.post(`/pekerjaan/${props.pekerjaan.id}/shift`, {
        onSuccess: () => shiftForm.reset(),
    });
};

const hapusShift = (shift) => {
    if (window.confirm(`Hapus shift "${shift.nama}"?`)) {
        router.delete(`/shift/${shift.id}`);
    }
};
</script>

<template>
    <AppLayout>
        <Head :title="pekerjaan ? 'Ubah Pekerjaan' : 'Tambah Pekerjaan'" />
        <header class="mb-5 lg:mb-8">
            <p class="text-xs font-semibold uppercase tracking-wide text-teal-700">Pengaturan</p>
            <h1 class="text-xl font-bold">{{ pekerjaan ? 'Ubah Pekerjaan' : 'Tambah Pekerjaan' }}</h1>
        </header>

        <div :class="pekerjaan ? 'grid gap-5 xl:grid-cols-[minmax(0,1.4fr)_minmax(20rem,0.8fr)]' : ''">
        <form @submit.prevent="submit" class="grid items-start gap-4 lg:grid-cols-2">
            <div class="space-y-4">
            <Card padding="p-5">
                <label class="block text-sm font-bold">Nama pekerjaan</label>
                <input v-model="form.nama" type="text" class="app-input" placeholder="Contoh: Pabrik">
                <p v-if="form.errors.nama" class="mt-1 text-sm text-red-600">{{ form.errors.nama }}</p>

                <fieldset class="mt-4">
                    <legend class="text-sm font-bold">Jenis</legend>
                    <div class="mt-2 grid grid-cols-2 gap-2">
                        <label class="rounded-2xl bg-surface-soft p-3 text-center transition-colors" :class="form.jenis === 'utama' ? 'ring-2 ring-ink' : ''"><input v-model="form.jenis" type="radio" value="utama" class="mr-2 accent-stone-900"> Utama</label>
                        <label class="rounded-2xl bg-surface-soft p-3 text-center transition-colors" :class="form.jenis === 'sampingan' ? 'ring-2 ring-ink' : ''"><input v-model="form.jenis" type="radio" value="sampingan" class="mr-2 accent-stone-900"> Sampingan</label>
                    </div>
                    <p v-if="form.errors.jenis" class="mt-1 text-sm text-red-600">{{ form.errors.jenis }}</p>
                </fieldset>
            </Card>

            <Card padding="p-5" class="space-y-4">
                <div>
                    <label class="text-sm font-bold">Cara hitung</label>
                    <select v-model="form.hitungan" class="app-input">
                        <option value="per_hari">Per Hari</option>
                        <option value="per_pertemuan">Per Pertemuan</option>
                        <option value="per_jam">Per Jam</option>
                        <option value="per_bulan">Per Bulan</option>
                    </select>
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div><label class="text-sm font-bold">Gaji</label><input v-model="form.gaji" type="number" min="0" class="app-input"></div>
                    <div><label class="text-sm font-bold">Tarif lembur</label><input v-model="form.tarif_lembur" type="number" min="0" class="app-input"></div>
                </div>
                <p v-if="form.errors.gaji" class="text-sm text-red-600">{{ form.errors.gaji }}</p>
                <div><label class="text-sm font-bold">Bonus mingguan</label><input v-model="form.bonus" type="number" min="0" class="app-input"></div>
            </Card>
            </div>

            <div class="space-y-4">
            <Card padding="p-5">
                <label class="text-sm font-bold">Sistem gajian</label>
                <div class="mt-2 grid grid-cols-2 gap-2">
                    <label v-for="pilihan in [
                        ['mingguan', 'Mingguan'], ['dua_mingguan', '2 Mingguan'],
                        ['bulanan', 'Bulanan'], ['langsung_cair', 'Langsung Cair']
                    ]" :key="pilihan[0]" class="rounded-2xl bg-surface-soft p-3 text-sm font-semibold transition-colors" :class="form.sistem_gajian === pilihan[0] ? 'ring-2 ring-ink' : ''">
                        <input v-model="form.sistem_gajian" type="radio" :value="pilihan[0]" class="mr-2 accent-stone-900">{{ pilihan[1] }}
                    </label>
                </div>

                <div v-if="!langsungCair" class="mt-5 space-y-4">
                    <div v-if="form.sistem_gajian === 'dua_mingguan' || form.sistem_gajian === 'bulanan'">
                        <label class="text-sm font-bold">Tanggal cut-off</label>
                        <select v-model="form.cutoff_1" class="app-input">
                            <option v-for="tanggal in 28" :key="tanggal" :value="String(tanggal)">Tanggal {{ tanggal }}</option>
                            <option v-if="form.sistem_gajian === 'bulanan'" value="akhir_bulan">Akhir Bulan</option>
                        </select>
                        <p v-if="form.errors.cutoff_1" class="mt-1 text-sm text-red-600">{{ form.errors.cutoff_1 }}</p>
                    </div>

                    <fieldset>
                        <legend class="text-sm font-bold">Kapan cair?</legend>
                        <div class="mt-2 space-y-3">
                            <label class="flex min-h-12 items-center rounded-2xl bg-surface-soft p-3"><input v-model="form.cair_mode" type="radio" value="tanggal_tetap" class="mr-2 accent-stone-900"> Tanggal tetap</label>
                            <div v-if="form.cair_mode === 'tanggal_tetap'" class="grid grid-cols-2 gap-3 pl-6">
                                <input v-model="form.cair_tanggal_1" type="number" min="1" max="31" class="app-input" placeholder="Tanggal 1">
                                <input v-model="form.cair_tanggal_2" type="number" min="1" max="31" class="app-input" placeholder="Tanggal 2">
                            </div>
                            <label class="flex min-h-12 items-center rounded-2xl bg-surface-soft p-3"><input v-model="form.cair_mode" type="radio" value="jeda_hari" class="mr-2 accent-stone-900"> Jeda hari</label>
                            <input v-if="form.cair_mode === 'jeda_hari'" v-model="form.cair_jeda_hari" type="number" min="0" class="app-input ml-6 w-[calc(100%-1.5rem)]" placeholder="Jumlah hari">
                            <label class="flex min-h-12 items-center rounded-2xl bg-surface-soft p-3"><input v-model="form.cair_mode" type="radio" value="akhir_bulan" class="mr-2 accent-stone-900"> Akhir Bulan</label>
                        </div>
                    </fieldset>
                </div>

                <div class="mt-4 rounded-2xl bg-surface-soft p-4 text-sm leading-6 text-ink">{{ previewPeriode }}</div>
            </Card>

            <Card padding="p-5">
                <label class="text-sm font-bold">Warna pekerjaan</label>
                <div class="mt-3 flex flex-wrap gap-3">
                    <label v-for="warna in warnaPilihan" :key="warna" class="flex h-11 w-11 cursor-pointer items-center justify-center rounded-full ring-offset-2 transition-shadow" :style="{ backgroundColor: warna }" :class="form.warna === warna ? 'ring-2 ring-ink' : ''">
                        <input v-model="form.warna" type="radio" :value="warna" class="sr-only">
                        <span v-if="form.warna === warna" class="h-2 w-2 rounded-full bg-white" aria-hidden="true"></span>
                    </label>
                </div>
            </Card>

            <div class="flex gap-3 pb-3">
                <Link href="/pekerjaan" class="app-button-secondary flex-1">Batal</Link>
                <button type="submit" :disabled="form.processing" class="app-button-primary flex-1">Simpan pekerjaan</button>
            </div>
            </div>
        </form>

        <Card v-if="pekerjaan" class="space-y-4 xl:sticky xl:top-8 xl:self-start" padding="p-5">
            <div>
                <h2 class="font-bold">Shift</h2>
                <p class="mt-1 text-sm text-stone-500">Atur jadwal kerja untuk pekerjaan ini.</p>
            </div>

            <div v-if="pekerjaan.shifts?.length" class="space-y-2">
                <article v-for="shift in pekerjaan.shifts" :key="shift.id" class="flex items-center justify-between gap-3 rounded-2xl bg-surface-soft p-4">
                    <div>
                        <p class="font-semibold">{{ shift.nama }}</p>
                        <p class="text-sm text-stone-500">{{ shift.jam_mulai.slice(0, 5) }}–{{ shift.jam_selesai.slice(0, 5) }}</p>
                    </div>
                    <button type="button" @click="hapusShift(shift)" class="rounded-lg px-3 py-2 text-sm font-bold text-red-700 focus:outline-none focus:ring-2 focus:ring-red-500">
                        Hapus
                    </button>
                </article>
            </div>
            <p v-else class="rounded-2xl bg-surface-soft p-4 text-sm text-muted">Belum ada shift.</p>

            <form @submit.prevent="simpanShift" class="space-y-3 pt-4">
                <div>
                    <label for="shift-nama" class="text-sm font-bold">Nama shift</label>
                    <input id="shift-nama" v-model="shiftForm.nama" type="text" required class="app-input" placeholder="Contoh: Pagi">
                    <p v-if="shiftForm.errors.nama" class="mt-1 text-sm text-red-600">{{ shiftForm.errors.nama }}</p>
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label for="shift-mulai" class="text-sm font-bold">Jam mulai</label>
                        <input id="shift-mulai" v-model="shiftForm.jam_mulai" type="time" required class="app-input">
                        <p v-if="shiftForm.errors.jam_mulai" class="mt-1 text-sm text-red-600">{{ shiftForm.errors.jam_mulai }}</p>
                    </div>
                    <div>
                        <label for="shift-selesai" class="text-sm font-bold">Jam selesai</label>
                        <input id="shift-selesai" v-model="shiftForm.jam_selesai" type="time" required class="app-input">
                        <p v-if="shiftForm.errors.jam_selesai" class="mt-1 text-sm text-red-600">{{ shiftForm.errors.jam_selesai }}</p>
                    </div>
                </div>
                <button type="submit" :disabled="shiftForm.processing" class="app-button-primary w-full">
                    Tambah shift
                </button>
            </form>
        </Card>
        </div>
    </AppLayout>
</template>
