<script setup>
import Card from '@/Components/Card.vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import { Head, Link, router } from '@inertiajs/vue3';

defineProps({ pekerjaans: Array });

const hapus = (pekerjaan) => {
    if (window.confirm(`Hapus pekerjaan "${pekerjaan.nama}"?`)) {
        router.delete(`/pekerjaan/${pekerjaan.id}`);
    }
};

const rupiah = (nilai) => new Intl.NumberFormat('id-ID', {
    style: 'currency',
    currency: 'IDR',
    maximumFractionDigits: 0,
}).format(nilai || 0);
</script>

<template>
    <AppLayout>
        <Head title="Pekerjaan" />
        <header class="mb-5 flex items-center justify-between">
            <div>
                <p class="text-xs font-semibold uppercase tracking-wide text-teal-700">Daftar</p>
                <h1 class="text-xl font-bold">Pekerjaan Saya</h1>
            </div>
            <Link href="/pekerjaan/create" class="app-button-primary min-h-11 px-5 py-2 text-sm">
                Tambah
            </Link>
        </header>

        <div v-if="pekerjaans.length" class="grid gap-4 md:grid-cols-2 2xl:grid-cols-3">
            <Card v-for="pekerjaan in pekerjaans" :key="pekerjaan.id" as="article" padding="p-5">
                    <div class="flex items-start justify-between">
                        <div>
                            <p class="flex items-center gap-2 font-semibold">
                                <span class="h-2.5 w-2.5 rounded-full" :style="{ backgroundColor: pekerjaan.warna }" aria-hidden="true"></span>
                                {{ pekerjaan.nama }}
                            </p>
                            <p class="mt-1 text-xs text-stone-500">
                                {{ pekerjaan.jenis === 'utama' ? 'Utama' : 'Sampingan' }} · {{ pekerjaan.label_gajian }}
                            </p>
                        </div>
                        <p class="text-sm font-semibold tabular-nums">{{ rupiah(pekerjaan.gaji) }}</p>
                    </div>
                    <div class="mt-4 flex gap-2">
                        <Link :href="`/pekerjaan/${pekerjaan.id}/edit`" class="app-button-secondary flex-1">Ubah</Link>
                        <button type="button" @click="hapus(pekerjaan)" class="min-h-12 flex-1 rounded-full bg-red-50 px-3 py-2 text-sm font-semibold text-red-800 transition-colors hover:bg-red-100 focus-visible:ring-2 focus-visible:ring-red-800">Hapus</button>
                    </div>
            </Card>
        </div>

        <Card v-else tone="soft" padding="p-8" class="text-center">
            <p class="font-semibold">Belum ada pekerjaan</p>
            <p class="mt-1 text-sm text-muted">Mulai dengan menambahkan pekerjaan pertama.</p>
            <Link href="/pekerjaan/create" class="app-button-primary mt-4 w-full">Tambah pekerjaan</Link>
        </Card>
    </AppLayout>
</template>
