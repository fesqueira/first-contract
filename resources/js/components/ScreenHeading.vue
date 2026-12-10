<script setup>
import { onMounted, ref } from 'vue';

defineProps({ title: { type: String, required: true }, lead: { type: String, default: '' } });

// Each screen's heading takes the focus when the screen opens, so a screen reader announces it.
const heading = ref(null);
onMounted(() => heading.value?.focus());
</script>

<template>
    <header class="mb-8">
        <h1 ref="heading" tabindex="-1" class="text-2xl font-semibold text-neutral-900 outline-none">{{ title }}</h1>
        <p v-if="lead" class="mt-2 max-w-2xl text-neutral-600">{{ lead }}</p>
    </header>
</template>
