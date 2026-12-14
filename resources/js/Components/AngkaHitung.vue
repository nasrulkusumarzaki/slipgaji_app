<script setup>
import { onBeforeUnmount, onMounted, ref, watch } from 'vue';

// Angka yang "menghitung naik" dari 0 ke nilai tujuan saat halaman dibuka,
// dan menghitung ulang dengan halus saat nilainya berubah.
const props = defineProps({
    nilai: { type: Number, default: 0 },
    awalan: { type: String, default: 'Rp ' },
    akhiran: { type: String, default: '' },
    durasi: { type: Number, default: 1200 }, // milidetik
    tunda: { type: Number, default: 0 },     // milidetik, untuk efek berurutan antar kartu
});

const tampil = ref(0);
let raf = null;
let timer = null;

const format = (n) => new Intl.NumberFormat('id-ID').format(Math.round(n));
const easeOut = (t) => 1 - Math.pow(1 - t, 3);

function jalan(dari, ke) {
    cancelAnimationFrame(raf);
    const kurangGerak = window.matchMedia?.('(prefers-reduced-motion: reduce)').matches;
    if (kurangGerak || dari === ke) {
        tampil.value = ke;
        return;
    }
    let mulai = null;
    const langkah = (waktu) => {
        if (mulai === null) mulai = waktu;
        const p = Math.min((waktu - mulai) / props.durasi, 1);
        tampil.value = dari + (ke - dari) * easeOut(p);
        if (p < 1) raf = requestAnimationFrame(langkah);
        else tampil.value = ke;
    };
    raf = requestAnimationFrame(langkah);
}

onMounted(() => {
    timer = setTimeout(() => jalan(0, props.nilai), props.tunda);
});
watch(() => props.nilai, (baru) => jalan(tampil.value, baru));
onBeforeUnmount(() => {
    cancelAnimationFrame(raf);
    clearTimeout(timer);
});
</script>

<template>
    <span>
        <span class="tabular-nums" aria-hidden="true">{{ awalan }}{{ format(tampil) }}{{ akhiran }}</span>
        <span class="sr-only">{{ awalan }}{{ format(nilai) }}{{ akhiran }}</span>
    </span>
</template>