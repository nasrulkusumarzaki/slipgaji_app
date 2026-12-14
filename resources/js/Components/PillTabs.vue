<script setup>
import { Link } from '@inertiajs/vue3';

defineProps({
    tabs: {
        type: Array,
        required: true,
    },
});
</script>

<template>
    <nav class="app-tabs" aria-label="Navigasi bagian">
        <Link
            v-for="tab in tabs"
            :key="tab.href"
            :href="tab.href"
            class="app-tab"
            :class="tab.active ? 'app-tab-active' : ''"
            :aria-current="tab.active ? 'page' : undefined"
        >
            {{ tab.label }}
        </Link>
    </nav>
</template>
