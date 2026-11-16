<script setup lang="ts">
// One box of a flow, with an optional class name and a short note.
defineProps<{ title: string; code?: string }>();
</script>

<template>
    <div class="flow-step">
        <span class="flow-title">{{ title }}</span>
        <code v-if="code" class="flow-code">{{ code }}</code>
        <span v-if="$slots.default" class="flow-note"><slot /></span>
    </div>
</template>
