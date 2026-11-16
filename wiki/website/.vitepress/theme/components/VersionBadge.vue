<script setup lang="ts">
import { useData, withBase } from 'vitepress';

const { theme } = useData();
</script>

<template>
    <a
        class="version-badge"
        :href="withBase('/guide/release-notes')"
        title="Release notes"
    >
        {{ theme.version }}
    </a>
</template>
