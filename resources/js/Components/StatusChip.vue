<script setup>
import { computed } from 'vue';

const props = defineProps({
    status: {
        type: String,
        required: true,
    },
    label: {
        type: String,
        default: '',
    },
});

const statusClass = computed(() => ({
    berjalan: 'bg-blue-100 text-blue-900',
    ngegantung: 'bg-amber-100 text-amber-900',
    cair: 'bg-green-100 text-green-900',
}[props.status] || 'bg-surface-soft text-ink'));

const labelStatus = computed(() => props.label || ({
    berjalan: 'Berjalan',
    ngegantung: 'Ngegantung',
    cair: 'Udah Cair',
}[props.status] || props.status));
</script>

<template>
    <span class="inline-flex min-h-7 items-center gap-2 rounded-full px-3 py-1 text-xs font-semibold" :class="statusClass">
        <span class="h-1.5 w-1.5 rounded-full bg-current" aria-hidden="true"></span>
        {{ labelStatus }}
    </span>
</template>
