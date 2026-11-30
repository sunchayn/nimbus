<script setup lang="ts">
import { useData, withBase } from 'vitepress';
import { computed } from 'vue';
import { sections } from '../../navigation';
import { currentSection } from '../current';

const { page } = useData();
const active = computed(() => currentSection(page.value.relativePath));
</script>

<template>
    <nav class="header-links" aria-label="Main">
        <a
            v-for="section in sections"
            :key="section.label"
            :href="withBase(section.link)"
            :aria-current="section === active ? 'true' : undefined"
        >
            {{ section.label }}
        </a>
    </nav>
</template>
