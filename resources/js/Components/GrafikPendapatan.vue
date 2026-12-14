<script setup>
import Card from '@/Components/Card.vue';
import { computed, nextTick, onMounted, ref } from 'vue';

// Grafik batang yang bisa digeser ke samping. Otomatis berhenti di bulan terbaru (paling kanan).
const props = defineProps({
    grafik: { type: Array, default: () => [] }, // [{ bulan: 'Jul', total: 123000 }, ...] urut dari terlama ke terbaru
});

const gulir = ref(null);
const bisaDigeser = ref(false);

const rupiah = (nilai) => new Intl.NumberFormat('id-ID', {
    style: 'currency',
    currency: 'IDR',
    maximumFractionDigits: 0,
}).format(nilai || 0);

const ringkas = (nilai) => new Intl.NumberFormat('id-ID', {
    notation: 'compact',
    maximumFractionDigits: 1,
}).format(nilai || 0);

const maks = computed(() => Math.max(...props.grafik.map((item) => item.total), 1));
const lebarMinimum = computed(() => `${Math.max(props.grafik.length, 1) * 56}px`);
const judul = computed(() => `Grafik ${props.grafik.length} Bulan Terakhir`);

onMounted(async () => {
    await nextTick();
    const el = gulir.value;
    if (!el) return;
    bisaDigeser.value = el.scrollWidth > el.clientWidth + 1;
    el.scrollLeft = el.scrollWidth; // mulai dari bulan terbaru
});
</script>

<template>
    <Card padding="p-5">
        <div class="mb-4 flex items-baseline justify-between gap-3">
            <h2 class="font-semibold tracking-tight">{{ judul }}</h2>
            <p v-if="bisaDigeser" class="text-xs text-muted" aria-hidden="true">Geser untuk melihat bulan lain</p>
        </div>

        <div
            ref="gulir"
            class="gulir -mx-1 overflow-x-auto px-1 pb-2"
            tabindex="0"
            role="region"
            aria-label="Grafik pendapatan per bulan. Geser ke samping untuk melihat bulan lainnya."
        >
            <div class="flex h-44 items-end gap-2" :style="{ minWidth: lebarMinimum }">
                <div
                    v-for="(item, index) in grafik"
                    :key="`${item.bulan}-${index}`"
                    class="flex flex-1 flex-col items-center justify-end gap-1"
                >
                    <span
                        v-if="item.total > 0 || index === grafik.length - 1"
                        class="mb-1 whitespace-nowrap rounded-full px-2 py-1 text-[10px] font-semibold tabular-nums"
                        :class="index === grafik.length - 1 ? 'bg-ink text-white' : 'bg-surface-soft text-ink'"
                    >
                        {{ ringkas(item.total) }}
                    </span>
                    <div
                        class="w-full rounded-full transition-colors duration-200"
                        :class="index === grafik.length - 1 ? 'bg-ink' : 'bg-surface-soft'"
                        :style="{ height: `${Math.max(8, (item.total / maks) * 100)}px` }"
                        :title="`${item.bulan}: ${rupiah(item.total)}`"
                    ></div>
                    <span class="text-[10px] text-stone-500">{{ item.bulan }}</span>
                </div>
            </div>
        </div>
    </Card>
</template>

<style scoped>
.gulir {
    scrollbar-width: thin;
    scrollbar-color: #d6d3d1 transparent;
}
.gulir:focus-visible {
    outline: 2px solid #161513;
    outline-offset: 2px;
    border-radius: 1rem;
}
</style>