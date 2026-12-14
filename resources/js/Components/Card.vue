<script setup>
import { computed } from 'vue';

const props = defineProps({
    as: {
        type: String,
        default: 'section',
    },
    tone: {
        type: String,
        default: 'white',
    },
    padding: {
        type: String,
        default: 'p-5',
    },
});

const toneClass = computed(() => ({
    white: 'bg-surface text-ink',
    soft: 'bg-surface-soft text-ink',
    dark: 'bg-ink text-white',
}[props.tone] || 'bg-surface text-ink'));
</script>

<template>
    <component
        :is="as"
        class="rounded-3xl transition-colors duration-200"
        :class="[toneClass, padding]"
        v-bind="$attrs"
    >
        <slot />
    </component>
</template>
