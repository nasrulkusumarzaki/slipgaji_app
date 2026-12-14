<script setup>
defineProps({
    welcome: {
        type: Boolean,
        default: false,
    },
});
</script>

<template>
    <div class="min-h-screen bg-canvas" :class="welcome ? 'bg-ink' : ''">
        <main v-if="welcome" class="min-h-screen">
            <slot />
        </main>
        <main v-else class="flex min-h-screen items-center justify-center px-4 py-8">
            <div class="w-full max-w-md rounded-3xl bg-white p-6 sm:p-8">
                <slot />
            </div>
        </main>
    </div>
</template>
