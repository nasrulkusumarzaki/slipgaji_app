<script setup>
import Card from '@/Components/Card.vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps({
    tanggal: String,
    pekerjaans: Array,
});

const statusPilihan = [
    { nilai: 'masuk', label: 'Masuk' },
    { nilai: 'sakit', label: 'Sakit' },
    { nilai: 'izin', label: 'Izin' },
    { nilai: 'libur', label: 'Libur' },
    { nilai: 'alpa', label: 'Alpa' },
];

const forms = Object.fromEntries(props.pekerjaans.map((pekerjaan) => [
    pekerjaan.id,
    useForm({
        pekerjaan_id: pekerjaan.id,
        tanggal: props.tanggal,
        status: pekerjaan.absensi?.status || '',
        shift_id: pekerjaan.absensi?.shift_id || '',
        jam_lembur: pekerjaan.absensi?.jam_lembur || 0,
        alasan: pekerjaan.absensi?.alasan || '',
        dibayar: pekerjaan.absensi?.dibayar || false,
    }),
]));

const tanggalLokal = (nilai) => {
    const [tahun, bulan, hari] = nilai.split('-').map(Number);
    return new Date(tahun, bulan - 1, hari);
};

const formatTanggal = (nilai) => new Intl.DateTimeFormat('id-ID', {
    weekday: 'long',
    day: 'numeric',
    month: 'long',
    year: 'numeric',
}).format(tanggalLokal(nilai));

const formatInputTanggal = (date) => {
    const tahun = date.getFullYear();
    const bulan = String(date.getMonth() + 1).padStart(2, '0');
    const hari = String(date.getDate()).padStart(2, '0');
    return `${tahun}-${bulan}-${hari}`;
};

const tanggalSebelumnya = computed(() => {
    const date = tanggalLokal(props.tanggal);
    date.setDate(date.getDate() - 1);
    return formatInputTanggal(date);
});

const tanggalBerikutnya = computed(() => {
    const date = tanggalLokal(props.tanggal);
    date.setDate(date.getDate() + 1);
    return formatInputTanggal(date);
});

const bolehBerikutnya = computed(() => tanggalBerikutnya.value <= formatInputTanggal(new Date()));

const ubahStatus = (pekerjaan, status) => {
    const form = forms[pekerjaan.id];
    form.status = status;
    if (status !== 'masuk') {
        form.shift_id = '';
        form.jam_lembur = 0;
    }
    if (!['sakit', 'izin'].includes(status)) {
        form.alasan = '';
        form.dibayar = false;
    }
};

const kelasStatus = (terpilih) => terpilih
    ? 'bg-ink text-white'
    : 'bg-surface-soft text-ink hover:bg-stone-200';

const simpan = (pekerjaan) => forms[pekerjaan.id].post('/absensi', {
    preserveScroll: true,
});
</script>

<template>
    <AppLayout>
        <Head title="Absensi" />
        <header class="mb-5">
            <p class="text-xs font-semibold uppercase tracking-wide text-muted">Catatan harian</p>
            <h1 class="text-2xl font-semibold">Absensi</h1>
            <Link href="/absensi/massal" class="app-button-secondary mt-3 text-sm">
                Isi absensi massal
            </Link>
        </header>

        <Card as="nav" padding="p-3" class="mb-5 flex items-center justify-between gap-2 md:max-w-2xl" aria-label="Pilih tanggal absensi">
            <Link :href="`/absensi?tanggal=${tanggalSebelumnya}`" class="app-button-secondary px-3 text-xs">
                Sebelumnya
            </Link>
            <p class="text-center text-sm font-semibold text-ink">{{ formatTanggal(tanggal) }}</p>
            <Link
                v-if="bolehBerikutnya"
                :href="`/absensi?tanggal=${tanggalBerikutnya}`"
                class="app-button-secondary px-3 text-xs"
            >
                Berikutnya
            </Link>
            <span v-else aria-disabled="true" class="inline-flex min-h-12 cursor-not-allowed items-center rounded-full bg-surface-soft px-3 text-xs font-semibold text-muted">
                Berikutnya
            </span>
        </Card>

        <section v-if="pekerjaans.length" class="grid gap-4 md:grid-cols-2 2xl:grid-cols-3">
            <Card v-for="pekerjaan in pekerjaans" :key="pekerjaan.id" as="article" padding="p-5" class="space-y-4">
                    <div class="flex items-start justify-between gap-3">
                        <div>
                            <h2 class="flex items-center gap-2 font-semibold">
                                <span class="h-2.5 w-2.5 rounded-full" :style="{ backgroundColor: pekerjaan.warna }" aria-hidden="true"></span>
                                {{ pekerjaan.nama }}
                            </h2>
                            <p class="mt-1 text-xs text-muted">{{ pekerjaan.jenis === 'utama' ? 'Utama' : 'Sampingan' }}</p>
                        </div>
                        <span
                            class="shrink-0 rounded-full px-2 py-1 text-xs font-bold"
                            :class="pekerjaan.absensi ? 'bg-status-paid-bg text-status-paid-text' : 'bg-surface-soft text-muted'"
                        >
                            {{ pekerjaan.absensi ? 'Sudah diisi' : 'Belum diisi' }}
                        </span>
                    </div>

                    <fieldset>
                        <legend class="mb-2 text-sm font-bold">Status hari ini</legend>
                        <div class="grid grid-cols-2 gap-2 sm:grid-cols-3">
                            <button
                                v-for="pilihan in statusPilihan"
                                :key="pilihan.nilai"
                                type="button"
                                :aria-pressed="forms[pekerjaan.id].status === pilihan.nilai"
                                class="min-h-11 rounded-full px-3 py-2 text-sm font-semibold transition-colors focus-visible:ring-2 focus-visible:ring-ink"
                                :class="kelasStatus(forms[pekerjaan.id].status === pilihan.nilai)"
                                @click="ubahStatus(pekerjaan, pilihan.nilai)"
                            >
                                {{ pilihan.label }}
                            </button>
                        </div>
                        <p v-if="forms[pekerjaan.id].errors.status" class="mt-1 text-sm text-red-600">{{ forms[pekerjaan.id].errors.status }}</p>
                    </fieldset>

                    <div v-if="forms[pekerjaan.id].status === 'masuk' && pekerjaan.shifts.length" class="space-y-2">
                        <label :for="`shift-${pekerjaan.id}`" class="text-sm font-bold">Shift</label>
                        <select
                            :id="`shift-${pekerjaan.id}`"
                            v-model="forms[pekerjaan.id].shift_id"
                            required
                            class="app-input"
                        >
                            <option value="">Pilih shift</option>
                            <option v-for="shift in pekerjaan.shifts" :key="shift.id" :value="shift.id">
                                {{ shift.nama }} ({{ shift.jam_mulai }}–{{ shift.jam_selesai }})
                            </option>
                        </select>
                        <p v-if="forms[pekerjaan.id].errors.shift_id" class="text-sm text-red-600">{{ forms[pekerjaan.id].errors.shift_id }}</p>
                    </div>

                    <div v-if="forms[pekerjaan.id].status === 'masuk'">
                        <label :for="`lembur-${pekerjaan.id}`" class="text-sm font-bold">Jam lembur</label>
                        <input
                            :id="`lembur-${pekerjaan.id}`"
                            v-model.number="forms[pekerjaan.id].jam_lembur"
                            type="number"
                            min="0"
                            max="12"
                            step="0.5"
                            class="app-input"
                        >
                        <p v-if="forms[pekerjaan.id].errors.jam_lembur" class="mt-1 text-sm text-red-600">{{ forms[pekerjaan.id].errors.jam_lembur }}</p>
                    </div>

                    <div v-if="['sakit', 'izin'].includes(forms[pekerjaan.id].status)" class="space-y-3">
                        <div>
                            <label :for="`alasan-${pekerjaan.id}`" class="text-sm font-bold">Alasan</label>
                            <textarea
                                :id="`alasan-${pekerjaan.id}`"
                                v-model="forms[pekerjaan.id].alasan"
                                rows="2"
                                required
                                class="app-input"
                                placeholder="Tuliskan alasan"
                            ></textarea>
                            <p v-if="forms[pekerjaan.id].errors.alasan" class="mt-1 text-sm text-red-600">{{ forms[pekerjaan.id].errors.alasan }}</p>
                        </div>
                        <label class="flex min-h-12 items-center gap-3 rounded-2xl bg-surface-soft p-3 text-sm">
                            <input v-model="forms[pekerjaan.id].dibayar" type="checkbox" class="rounded border-line text-ink focus:ring-ink">
                            Hari ini tetap dibayar
                        </label>
                    </div>

                    <p v-if="['sakit', 'izin', 'alpa'].includes(forms[pekerjaan.id].status)" class="rounded-2xl bg-status-pending-bg p-3 text-sm font-medium text-status-pending-text">
                        Bonus mingguan di minggu ini akan hangus.
                    </p>

                    <button
                        type="button"
                        :disabled="!forms[pekerjaan.id].status || forms[pekerjaan.id].processing"
                        class="app-button-primary w-full"
                        @click="simpan(pekerjaan)"
                    >
                        Simpan absensi
                    </button>
            </Card>
        </section>

        <Card v-else tone="soft" padding="p-8" class="text-center">
            <p class="font-semibold">Belum ada pekerjaan aktif</p>
            <p class="mt-1 text-sm text-muted">Tambahkan pekerjaan untuk mulai mencatat absensi.</p>
            <Link href="/pekerjaan/create" class="app-button-primary mt-4 w-full">
                Tambah pekerjaan
            </Link>
        </Card>
    </AppLayout>
</template>
