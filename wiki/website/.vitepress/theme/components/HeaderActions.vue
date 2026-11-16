<script setup lang="ts">
import { useData } from 'vitepress';
import VersionBadge from './VersionBadge.vue';

const { isDark } = useData();

const toggleTheme = () => {
    isDark.value = !isDark.value;
};
</script>

<template>
    <div class="header-actions">
        <VersionBadge />
        <a
            class="icon-button"
            href="https://github.com/sunchayn/nimbus"
            title="GitHub"
            aria-label="GitHub"
        >
            <span class="icon icon-github" />
        </a>
        <span class="header-separator" />
        <button
            type="button"
            class="icon-button"
            title="Toggle theme"
            aria-label="Toggle theme"
            @click="toggleTheme"
        >
            <!-- CSS picks the icon, so the server render matches both themes. -->
            <span class="icon icon-theme" />
        </button>
    </div>
</template>
