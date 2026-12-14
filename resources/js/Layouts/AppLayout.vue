<script setup>
import BottomNav from '@/Components/BottomNav.vue';
import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

const page = usePage();
const flashSuccess = computed(() => page.props.flash?.success);
const flashError = computed(() => page.props.flash?.error);
const flashWarning = computed(() => page.props.flash?.warning);
const jumlahPengingatBelumDibaca = computed(() => Number(page.props.pengingatBelumDibaca || 0));
</script>

<template>
    <div class="min-h-screen bg-canvas text-ink lg:pl-64">
        <div v-if="flashSuccess || flashError || flashWarning" class="fixed left-1/2 top-3 z-50 flex w-[calc(100%-2rem)] max-w-md -translate-x-1/2 flex-col gap-2 lg:left-[calc(50%+8rem)]">
            <div v-if="flashSuccess" role="status" class="rounded-2xl bg-ink px-4 py-3 text-sm font-semibold text-white">
                {{ flashSuccess }}
            </div>
            <div v-if="flashError" role="alert" class="rounded-2xl bg-red-800 px-4 py-3 text-sm font-semibold text-white">
                {{ flashError }}
            </div>
            <div v-if="flashWarning" role="alert" class="rounded-2xl bg-amber-100 px-4 py-3 text-sm font-semibold text-amber-950">
                {{ flashWarning }}
            </div>
        </div>

        <main class="mx-auto min-h-screen w-full max-w-md px-4 pt-6 pb-[calc(112px+env(safe-area-inset-bottom))] lg:max-w-3xl lg:px-8 lg:pb-12 lg:pt-10">
            <slot />
        </main>

        <BottomNav :unread-count="jumlahPengingatBelumDibaca" />
    </div>
</template>