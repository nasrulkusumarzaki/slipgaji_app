<script setup>
// Kerangka halaman Login/Daftar.
// HP: layar gelap penuh (hero di atas, form di bawah). Desktop (lg): dua kolom, hero kiri, form kanan di panel krem.
defineProps({
    eyebrow: { type: String, default: '' },
    judul: { type: String, required: true },       // pakai \n untuk pindah baris
    deskripsi: { type: String, default: '' },
    orbit: { type: Boolean, default: true },        // lingkaran dekoratif + logo besar
    heading: { type: String, default: '' },         // judul panel form (hanya tampil di desktop)
    subheading: { type: String, default: '' },
});
</script>

<template>
    <div class="min-h-screen bg-[#161513] text-white lg:grid lg:grid-cols-2">
        <section
            class="relative flex flex-col overflow-hidden px-6 pb-6 pt-6 sm:px-10 lg:min-h-screen lg:px-14 lg:pb-14 lg:pt-10"
            style="background: radial-gradient(120% 80% at 85% 0%, #3a3631 0%, rgba(22,21,19,0) 60%), linear-gradient(180deg, #1f1d1a 0%, #161513 100%)"
        >
            <a href="/" class="relative z-10 flex w-fit items-center gap-3 text-sm font-semibold tracking-wide" aria-label="Slip Gaji">
                <img src="/icons/slipgaji-logo-sidebar.png" alt="" width="44" height="44" class="h-11 w-11 shrink-0 rounded-full" />
                SLIP GAJI
            </a>

            <div
                v-if="orbit"
                class="orbit relative mx-auto my-6 flex h-56 w-56 items-center justify-center lg:my-auto lg:h-80 lg:w-80"
                aria-hidden="true"
            >
                <span class="ring ring-luar absolute inset-0 rounded-[50%/42%] border border-white/15"></span>
                <span class="absolute inset-8 rounded-full border border-white/15 lg:inset-12"></span>
                <img src="/icons/slipgaji-logo-sidebar.png" alt="" class="relative h-24 w-24 rounded-full shadow-2xl shadow-black/40 lg:h-32 lg:w-32" />
            </div>

            <div class="relative z-10" :class="orbit ? '' : 'mt-8 lg:mt-auto'">
                <p v-if="eyebrow" class="text-xs font-semibold uppercase tracking-[0.25em] text-white/60">{{ eyebrow }}</p>
                <h1 class="mt-3 text-4xl font-semibold leading-[1.05] tracking-tight sm:text-5xl lg:text-6xl">
                    <template v-for="(baris, i) in judul.split('\n')" :key="i">
                        {{ baris }}<br v-if="i < judul.split('\n').length - 1" />
                    </template>
                </h1>
                <p v-if="deskripsi" class="mt-4 max-w-md text-base leading-relaxed text-white/75 lg:text-lg">{{ deskripsi }}</p>
            </div>
        </section>

        <section class="px-6 pb-10 pt-4 sm:px-10 lg:flex lg:items-center lg:justify-center lg:bg-[#F6F5F1] lg:px-14 lg:py-14 lg:text-[#161513]">
            <div class="mx-auto w-full max-w-sm lg:max-w-md">
                <h2 v-if="heading" class="hidden text-3xl font-semibold tracking-tight lg:block">{{ heading }}</h2>
                <p v-if="subheading" class="mt-2 hidden text-[#6B675F] lg:block">{{ subheading }}</p>
                <div :class="heading ? 'lg:mt-8' : ''">
                    <slot />
                </div>
            </div>
        </section>
    </div>
</template>

<style scoped>
.ring-luar { animation: putar 40s linear infinite; }
@keyframes putar { to { transform: rotate(360deg); } }
@media (prefers-reduced-motion: reduce) {
    .ring-luar { animation: none; }
}
</style>