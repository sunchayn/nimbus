<script setup lang="ts">
// A top to bottom diagram of FlowStep and FlowBranch blocks.
defineProps<{ label: string }>();
</script>

<template>
    <div class="flow" role="group" :aria-label="label">
        <slot />
    </div>
</template>
