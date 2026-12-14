<script setup>
import Card from '@/Components/Card.vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';

const props = defineProps({
    pekerjaans: Array,
    preview: Object,
    nilaiPreview: Object,
});

const form = useForm({
    pekerjaan_id: props.nilaiPreview?.pekerjaan_id || '',
    mulai: props.nilaiPreview?.mulai || '',
    selesai: props.nilaiPreview?.selesai || '',
    status: props.nilaiPreview?.status || 'masuk',
    shift_id: '',
    jam_lembur: 0,
    alasan: '',
    dibayar: false,
    skip_sundays: props.nilaiPreview?.skip_sundays || false,
    timpa: props.nilaiPreview?.timpa || false,
});

const pekerjaanTerpilih = () => props.pekerjaans.find((pekerjaan) => pekerjaan.id === Number(form.pekerjaan_id));

function pratinjau() {
    router.get('/absensi/massal', {
        pekerjaan_id: form.pekerjaan_id,
        mulai: form.mulai,
        selesai: form.selesai,
        status: form.status,
        skip_sundays: form.skip_sundays,
        timpa: form.timpa,
    }, { preserveState: true, preserveScroll: true, replace: true });
}

function simpan() {
    form.post('/absensi/massal', { preserveScroll: true });
}
</script>

<template>
    <AppLayout>
        <Head title="Absensi Massal" />
        <header class="mb-5 max-w-3xl lg:mb-8">
            <Link href="/absensi" class="text-sm font-semibold text-muted hover:text-ink">← Kembali ke absensi</Link>
            <h1 class="mt-3 text-2xl font-semibold">Absensi massal</h1>
            <p class="mt-1 text-sm text-muted">Isi tanggal-tanggal sebelumnya dalam satu kali proses (maksimal 62 hari).</p>
        </header>

        <div :class="preview ? 'grid max-w-6xl gap-5 lg:grid-cols-[minmax(0,1.2fr)_minmax(20rem,0.8fr)]' : 'max-w-3xl'">
        <Card as="form" class="space-y-4" padding="p-5" @submit.prevent="pratinjau">
            <label class="block text-sm font-semibold">
                Pekerjaan
                <select v-model="form.pekerjaan_id" required class="app-input">
                    <option value="">Pilih pekerjaan</option>
                    <option v-for="pekerjaan in pekerjaans" :key="pekerjaan.id" :value="pekerjaan.id">{{ pekerjaan.nama }}</option>
                </select>
                <span v-if="form.errors.pekerjaan_id" class="text-sm text-red-600">{{ form.errors.pekerjaan_id }}</span>
            </label>

            <div class="grid grid-cols-2 gap-3">
                <label class="text-sm font-semibold">
                    Dari tanggal
                    <input v-model="form.mulai" type="date" required class="app-input">
                    <span v-if="form.errors.mulai" class="text-sm text-red-600">{{ form.errors.mulai }}</span>
                </label>
                <label class="text-sm font-semibold">
                    Sampai tanggal
                    <input v-model="form.selesai" type="date" required class="app-input">
                    <span v-if="form.errors.selesai" class="text-sm text-red-600">{{ form.errors.selesai }}</span>
                </label>
            </div>

            <label class="block text-sm font-semibold">
                Status
                <select v-model="form.status" class="app-input">
                    <option value="masuk">Masuk</option>
                    <option value="sakit">Sakit</option>
                    <option value="izin">Izin</option>
                    <option value="libur">Libur</option>
                    <option value="alpa">Alpa</option>
                </select>
            </label>

            <template v-if="form.status === 'masuk'">
                <label v-if="pekerjaanTerpilih()?.shifts.length" class="block text-sm font-semibold">
                    Shift (opsional)
                    <select v-model="form.shift_id" class="app-input">
                        <option value="">Tanpa shift</option>
                        <option v-for="shift in pekerjaanTerpilih().shifts" :key="shift.id" :value="shift.id">
                            {{ shift.nama }} ({{ shift.jam_mulai }}–{{ shift.jam_selesai }})
                        </option>
                    </select>
                    <span v-if="form.errors.shift_id" class="text-sm text-red-600">{{ form.errors.shift_id }}</span>
                </label>
                <label class="block text-sm font-semibold">
                    Jam lembur default
                    <input v-model.number="form.jam_lembur" type="number" min="0" max="12" step="0.5" class="app-input">
                    <span v-if="form.errors.jam_lembur" class="text-sm text-red-600">{{ form.errors.jam_lembur }}</span>
                </label>
            </template>

            <template v-if="['sakit', 'izin'].includes(form.status)">
                <label class="block text-sm font-semibold">
                    Alasan
                    <textarea v-model="form.alasan" required rows="2" class="app-input"></textarea>
                    <span v-if="form.errors.alasan" class="text-sm text-red-600">{{ form.errors.alasan }}</span>
                </label>
                <label class="flex items-center gap-2 text-sm">
                    <input v-model="form.dibayar" type="checkbox" class="rounded border-line text-ink focus:ring-ink">
                    Hari ini tetap dibayar
                </label>
            </template>

            <label class="flex items-center gap-2 text-sm">
                <input v-model="form.skip_sundays" type="checkbox" class="rounded border-line text-ink focus:ring-ink">
                Lewati hari Minggu
            </label>
            <label class="flex items-center gap-2 text-sm">
                <input v-model="form.timpa" type="checkbox" class="rounded border-line text-ink focus:ring-ink">
                Timpa absensi yang sudah ada
            </label>

            <button type="submit" class="app-button-secondary w-full">
                Tampilkan pratinjau
            </button>
        </Card>

        <Card v-if="preview" tone="soft" class="mt-4 space-y-3 lg:sticky lg:top-8 lg:mt-0 lg:self-start">
            <h2 class="font-semibold">Pratinjau</h2>
            <p class="text-sm">Akan dibuat: <strong>{{ preview.dibuat }} hari</strong></p>
            <p class="text-sm">Akan dilewati: <strong>{{ preview.dilewati }} hari</strong></p>
            <p class="text-sm">Akan ditimpa: <strong>{{ preview.ditimpa }} hari</strong></p>
            <p v-if="preview.peringatan_slip_cair" class="rounded-2xl bg-status-pending-bg p-3 text-sm font-semibold text-status-pending-text">
                Slip periode ini sudah Cair, hitungan tidak berubah.
            </p>
            <button
                type="button"
                :disabled="form.processing"
                class="app-button-primary w-full"
                @click="simpan"
            >
                Simpan absensi massal
            </button>
        </Card>
        </div>
    </AppLayout>
</template>
