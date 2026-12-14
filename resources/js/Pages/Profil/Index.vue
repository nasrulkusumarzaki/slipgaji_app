<script setup>
import Card from '@/Components/Card.vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import axios from 'axios';
import { computed, onMounted, ref } from 'vue';

const props = defineProps({
    profil: Object,
    pengaturanNotifikasi: Object,
    pushAktif: Boolean,
});
const page = usePage();
const vapidPublicKey = computed(() => page.props.vapidPublicKey);
const deviceSubscription = ref(null);
const pushPesan = ref('');
const pushError = ref('');
const pushProcessing = ref(false);
const izinPush = ref('default');

const form = useForm({
    nama: props.profil.nama,
    no_hp: props.profil.no_hp || '',
    foto: null,
    password: '',
    password_confirmation: '',
});

const notifikasiForm = useForm({
    notif_push: props.pengaturanNotifikasi.notif_push,
    notif_gajian: props.pengaturanNotifikasi.notif_gajian,
    notif_absen: props.pengaturanNotifikasi.notif_absen,
    jam_notif_gajian: props.pengaturanNotifikasi.jam_notif_gajian,
    jam_notif_absen: props.pengaturanNotifikasi.jam_notif_absen,
});

const pushDidukung = computed(() => typeof window !== 'undefined'
    && 'serviceWorker' in navigator
    && 'PushManager' in window
    && 'Notification' in window);
const statusPush = computed(() => {
    if (!pushDidukung.value) return 'tidak-didukung';
    if (izinPush.value === 'denied') return 'ditolak';
    return deviceSubscription.value ? 'aktif' : 'belum-aktif';
});
const statusPushLabel = computed(() => ({
    aktif: 'Aktif di perangkat ini',
    ditolak: 'Izin notifikasi ditolak di pengaturan perangkat',
    'tidak-didukung': 'Tidak didukung oleh browser ini',
    'belum-aktif': 'Belum aktif di perangkat ini',
}[statusPush.value]));
const perluPanduanIphone = computed(() => typeof navigator !== 'undefined'
    && /iPhone|iPad|iPod/i.test(navigator.userAgent)
    && !window.matchMedia('(display-mode: standalone)').matches
    && !navigator.standalone);

const inisial = computed(() => props.profil.nama
    .split(/\s+/)
    .filter(Boolean)
    .slice(0, 2)
    .map((bagian) => bagian[0])
    .join('')
    .toUpperCase() || '?');

onMounted(async () => {
    if (!pushDidukung.value) return;
    izinPush.value = Notification.permission;

    try {
        const registration = await navigator.serviceWorker.ready;
        deviceSubscription.value = await registration.pushManager.getSubscription();
    } catch (error) {
        console.error('Status langganan notifikasi tidak dapat dibaca.', error);
    }
});

function pilihFoto(event) {
    form.foto = event.target.files?.[0] || null;
}

function simpan() {
    form.post('/profil', {
        forceFormData: true,
        onSuccess: () => form.reset('password', 'password_confirmation', 'foto'),
    });
}

function applicationServerKey(kunci) {
    let base64 = kunci.replace(/-/g, '+').replace(/_/g, '/');
    base64 += '='.repeat((4 - base64.length % 4) % 4);
    const biner = window.atob(base64);
    const hasil = new Uint8Array(biner.length);

    for (let indeks = 0; indeks < biner.length; indeks++) {
        hasil[indeks] = biner.charCodeAt(indeks);
    }

    return hasil;
}

async function aktifkanPush() {
    pushError.value = '';
    pushPesan.value = '';

    if (!pushDidukung.value) {
        pushError.value = 'Browser ini belum mendukung notifikasi push.';
        return;
    }

    if (!vapidPublicKey.value) {
        pushError.value = 'Kunci VAPID belum dikonfigurasi. Ikuti panduan notifikasi terlebih dahulu.';
        return;
    }

    pushProcessing.value = true;

    try {
        const izin = Notification.permission === 'granted'
            ? 'granted'
            : await Notification.requestPermission();
        izinPush.value = izin;

        if (izin !== 'granted') {
            pushError.value = izin === 'denied'
                ? 'Izin ditolak. Ubah izin notifikasi dari pengaturan browser atau perangkat.'
                : 'Izin notifikasi belum diberikan.';
            return;
        }

        const registration = await navigator.serviceWorker.register('/sw.js');
        let subscription = await registration.pushManager.getSubscription();

        if (!subscription) {
            subscription = await registration.pushManager.subscribe({
                userVisibleOnly: true,
                applicationServerKey: applicationServerKey(vapidPublicKey.value),
            });
        }

        await axios.post('/push/langganan', subscription.toJSON());
        deviceSubscription.value = subscription;
        pushPesan.value = 'Notifikasi berhasil diaktifkan di perangkat ini.';
    } catch (error) {
        pushError.value = error.response?.data?.message || 'Notifikasi gagal diaktifkan. Periksa koneksi dan pengaturan browser.';
    } finally {
        pushProcessing.value = false;
    }
}

async function matikanPush() {
    pushError.value = '';
    pushPesan.value = '';

    if (!deviceSubscription.value) return;

    pushProcessing.value = true;

    try {
        await axios.delete('/push/langganan', {
            data: { endpoint: deviceSubscription.value.endpoint },
        });
        await deviceSubscription.value.unsubscribe();
        deviceSubscription.value = null;
        pushPesan.value = 'Notifikasi dimatikan di perangkat ini.';
    } catch (error) {
        pushError.value = error.response?.data?.message || 'Notifikasi gagal dimatikan. Silakan coba lagi.';
    } finally {
        pushProcessing.value = false;
    }
}

async function kirimTesPush() {
    pushError.value = '';
    pushPesan.value = '';
    pushProcessing.value = true;

    try {
        const response = await axios.post('/push/tes');
        pushPesan.value = response.data.message;
    } catch (error) {
        pushError.value = error.response?.data?.message || 'Notifikasi uji gagal dikirim.';
    } finally {
        pushProcessing.value = false;
    }
}

function simpanPengaturanNotifikasi() {
    notifikasiForm.post('/profil/notifikasi', {
        preserveScroll: true,
    });
}
</script>

<template>
    <AppLayout>
        <Head title="Profil" />
        <header class="mb-5 lg:mb-8">
            <p class="text-xs font-semibold uppercase tracking-wide text-muted">Akun</p>
            <h1 class="text-2xl font-semibold">Profil</h1>
        </header>

        <div class="grid gap-4 lg:grid-cols-2 lg:gap-5">
        <form class="contents" @submit.prevent="simpan">
            <Card padding="p-5">
                <div class="mb-5 flex flex-col items-center gap-3">
                    <img v-if="profil.foto" :src="profil.foto" :alt="`Foto ${profil.nama}`" class="h-24 w-24 rounded-full object-cover" />
                    <div v-else class="flex h-24 w-24 items-center justify-center rounded-full bg-surface-soft text-2xl font-semibold text-ink">{{ inisial }}</div>
                    <label class="text-center text-sm font-semibold text-ink">
                        Pilih foto
                        <input type="file" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp" class="mt-2 block min-h-11 w-full text-xs text-muted file:mr-2 file:min-h-11 file:rounded-full file:border-0 file:bg-surface-soft file:px-4 file:py-2 file:font-semibold file:text-ink" @change="pilihFoto" />
                    </label>
                    <p v-if="form.foto" class="text-xs text-muted">{{ form.foto.name }}</p>
                    <p v-if="form.errors.foto" class="text-sm text-red-700">{{ form.errors.foto }}</p>
                    <p class="text-xs text-muted">JPG, PNG, atau WEBP. Maksimal 2 MB.</p>
                </div>

                <div class="space-y-4">
                    <label class="block text-sm font-semibold">
                        Nama
                        <input v-model="form.nama" type="text" maxlength="100" required class="app-input" />
                        <span v-if="form.errors.nama" class="mt-1 block font-normal text-red-700">{{ form.errors.nama }}</span>
                    </label>
                    <label class="block text-sm font-semibold">
                        Email
                        <input :value="profil.email" type="email" readonly class="app-input cursor-not-allowed bg-surface-soft text-muted" />
                    </label>
                    <label class="block text-sm font-semibold">
                        No. HP
                        <input v-model="form.no_hp" type="tel" inputmode="tel" class="app-input" />
                        <span v-if="form.errors.no_hp" class="mt-1 block font-normal text-red-700">{{ form.errors.no_hp }}</span>
                    </label>
                </div>
            </Card>

            <Card padding="p-5">
                <h2 class="font-semibold">Ubah password</h2>
                <p class="mt-1 text-xs text-muted">Kosongkan jika tidak ingin mengubah password.</p>
                <div class="mt-4 space-y-4">
                    <label class="block text-sm font-semibold">
                        Password baru
                        <input v-model="form.password" type="password" autocomplete="new-password" class="app-input" />
                        <span v-if="form.errors.password" class="mt-1 block font-normal text-red-700">{{ form.errors.password }}</span>
                    </label>
                    <label class="block text-sm font-semibold">
                        Konfirmasi password baru
                        <input v-model="form.password_confirmation" type="password" autocomplete="new-password" class="app-input" />
                    </label>
                </div>
            </Card>

            <button type="submit" :disabled="form.processing" class="app-button-primary w-full lg:col-span-2">
                {{ form.processing ? 'Menyimpan…' : 'Simpan profil' }}
            </button>
            <div v-if="form.progress" class="text-center text-xs text-muted lg:col-span-2">Mengunggah foto {{ form.progress.percentage }}%</div>
        </form>

        <Card class="space-y-4 lg:col-span-2 lg:mt-2 lg:grid lg:grid-cols-2 lg:items-start lg:gap-5" padding="p-5">
            <div>
                <h2 class="font-semibold">Notifikasi di perangkat</h2>
                <p class="mt-1 text-sm text-muted">{{ statusPushLabel }}</p>
            </div>

            <p v-if="perluPanduanIphone" class="rounded-2xl bg-status-pending-bg p-3 text-sm text-status-pending-text">
                Di iPhone, tambahkan Slip Gaji ke Layar Utama terlebih dahulu sebelum mengaktifkan notifikasi.
            </p>

            <div class="grid grid-cols-1 gap-2 sm:grid-cols-2">
                <button
                    v-if="statusPush !== 'aktif'"
                    type="button"
                    :disabled="pushProcessing || !pushDidukung"
                    class="app-button-primary w-full text-sm"
                    @click="aktifkanPush"
                >
                    {{ pushProcessing ? 'Memproses…' : 'Aktifkan notifikasi di HP ini' }}
                </button>
                <button
                    v-if="statusPush === 'aktif'"
                    type="button"
                    :disabled="pushProcessing"
                    class="min-h-12 rounded-full bg-red-50 px-4 py-3 text-sm font-semibold text-red-800 transition-colors hover:bg-red-100 disabled:opacity-50"
                    @click="matikanPush"
                >
                    Matikan di perangkat ini
                </button>
                <button
                    type="button"
                    :disabled="pushProcessing || statusPush !== 'aktif'"
                    class="app-button-secondary w-full text-sm"
                    @click="kirimTesPush"
                >
                    Kirim notifikasi uji
                </button>
            </div>
            <div class="space-y-2 lg:col-span-2">
                <p v-if="pushPesan" role="status" class="text-sm font-medium text-ink">{{ pushPesan }}</p>
                <p v-if="pushError" role="alert" class="text-sm font-medium text-red-700">{{ pushError }}</p>
            </div>
        </Card>

        <Card as="form" class="space-y-4 lg:col-span-2 lg:grid lg:grid-cols-2 lg:gap-5" padding="p-5" @submit.prevent="simpanPengaturanNotifikasi">
            <div>
                <h2 class="font-semibold">Pengaturan pengingat</h2>
                <p class="mt-1 text-sm text-muted">Pengingat tetap tersimpan di lonceng meskipun push dimatikan.</p>
            </div>

            <label class="flex items-center justify-between gap-3 text-sm font-semibold">
                Notifikasi push
                <input v-model="notifikasiForm.notif_push" type="checkbox" class="h-5 w-5 rounded border-line text-ink focus:ring-ink" />
            </label>
            <label class="flex items-center justify-between gap-3 text-sm font-semibold">
                Pengingat gajian
                <input v-model="notifikasiForm.notif_gajian" type="checkbox" class="h-5 w-5 rounded border-line text-ink focus:ring-ink" />
            </label>
            <label class="flex items-center justify-between gap-3 text-sm font-semibold">
                Pengingat absensi
                <input v-model="notifikasiForm.notif_absen" type="checkbox" class="h-5 w-5 rounded border-line text-ink focus:ring-ink" />
            </label>
            <label class="block text-sm font-semibold">
                Jam notifikasi gajian
                <input v-model="notifikasiForm.jam_notif_gajian" type="time" required class="app-input" />
                <span v-if="notifikasiForm.errors.jam_notif_gajian" class="mt-1 block font-normal text-red-700">{{ notifikasiForm.errors.jam_notif_gajian }}</span>
            </label>
            <label class="block text-sm font-semibold">
                Jam pengingat absensi
                <input v-model="notifikasiForm.jam_notif_absen" type="time" required class="app-input" />
                <span v-if="notifikasiForm.errors.jam_notif_absen" class="mt-1 block font-normal text-red-700">{{ notifikasiForm.errors.jam_notif_absen }}</span>
            </label>
            <button type="submit" :disabled="notifikasiForm.processing" class="app-button-primary w-full lg:col-span-2">
                {{ notifikasiForm.processing ? 'Menyimpan…' : 'Simpan pengaturan notifikasi' }}
            </button>
        </Card>

        <Link href="/logout" method="post" as="button" class="min-h-12 w-full rounded-full bg-red-50 px-4 py-3 font-semibold text-red-800 transition-colors hover:bg-red-100 focus-visible:ring-2 focus-visible:ring-red-800 lg:col-span-2">
            Keluar
        </Link>
        </div>
    </AppLayout>
</template>
