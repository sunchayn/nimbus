<script setup lang="ts">
// Shows flow paths side by side, or in rows when their order matters.
defineProps<{ label: string; isOrdered?: boolean }>();
</script>

<template>
    <div class="flow-branch" :class="{ 'flow-ordered': isOrdered }">
        <span class="flow-label">{{ label }}</span>
        <div class="flow-paths">
            <slot />
        </div>
    </div>
</template>
