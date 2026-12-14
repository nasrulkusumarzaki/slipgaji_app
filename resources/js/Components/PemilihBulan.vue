<script setup>
import { computed } from 'vue';

// Pemilih bulan: [<]  Desember 2026 [kalender]  [>]  dalam satu pil, keterangan di barisnya sendiri.
const props = defineProps({
    modelValue: { type: String, required: true }, // format "YYYY-MM"
    keterangan: { type: String, default: '' },
    maks: { type: String, default: '' },          // bulan terakhir yang boleh dipilih, "YYYY-MM" (kosong = bebas)
});
const emit = defineEmits(['update:modelValue', 'ubah']);

const label = computed(() => {
    const [t, b] = props.modelValue.split('-').map(Number);
    return new Intl.DateTimeFormat('id-ID', { month: 'long', year: 'numeric' }).format(new Date(t, b - 1, 1));
});

const geser = (n) => {
    const [t, b] = props.modelValue.split('-').map(Number);
    const d = new Date(t, b - 1 + n, 1);
    pilih(`${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}`);
};
const pilih = (nilai) => {
    if (!nilai) return;
    emit('update:modelValue', nilai);
    emit('ubah', nilai);
};
const berikutnyaMati = computed(() => props.maks !== '' && props.modelValue >= props.maks);
</script>

<template>
    <div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:gap-4">
        <div class="inline-flex w-full items-center justify-between rounded-full bg-white p-1 sm:w-auto sm:min-w-72">
            <button
                type="button"
                aria-label="Bulan sebelumnya"
                class="flex h-11 w-11 shrink-0 items-center justify-center rounded-full bg-surface-soft text-ink transition-colors duration-200 hover:bg-stone-200 focus-visible:ring-2 focus-visible:ring-ink"
                @click="geser(-1)"
            >
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" class="h-5 w-5" aria-hidden="true"><path d="m15 18-6-6 6-6" /></svg>
            </button>

            <label class="relative flex min-h-11 flex-1 cursor-pointer items-center justify-center gap-2 px-3 text-base font-semibold text-ink">
                <span>{{ label }}</span>
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" class="h-5 w-5 shrink-0" aria-hidden="true"><path d="M8 3v3m8-3v3M4 10h16M5 5h14a1 1 0 0 1 1 1v13H4V6a1 1 0 0 1 1-1Z" /></svg>
                <input
                    type="month"
                    :value="modelValue"
                    :max="maks || undefined"
                    aria-label="Pilih bulan"
                    class="absolute inset-0 h-full w-full cursor-pointer opacity-0"
                    @change="pilih($event.target.value)"
                />
            </label>

            <button
                type="button"
                aria-label="Bulan berikutnya"
                :disabled="berikutnyaMati"
                class="flex h-11 w-11 shrink-0 items-center justify-center rounded-full bg-surface-soft text-ink transition-colors duration-200 hover:bg-stone-200 focus-visible:ring-2 focus-visible:ring-ink disabled:cursor-not-allowed disabled:opacity-40 disabled:hover:bg-surface-soft"
                @click="geser(1)"
            >
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" class="h-5 w-5" aria-hidden="true"><path d="m9 18 6-6-6-6" /></svg>
            </button>
        </div>

        <p v-if="keterangan" class="min-w-0 text-sm leading-5 text-muted sm:flex-1">{{ keterangan }}</p>
    </div>
</template>