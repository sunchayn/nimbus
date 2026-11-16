<script setup lang="ts">
import { useData } from 'vitepress';
import { computed, onMounted, ref, watchEffect } from 'vue';

const { page, theme } = useData();
const updated = ref('');

const editUrl = computed(() =>
    theme.value.editLink.pattern.replace(':path', page.value.filePath),
);

// The date follows the reader's locale, so we format it in the browser.
onMounted(() => {
    watchEffect(() => {
        updated.value = page.value.lastUpdated
            ? new Intl.DateTimeFormat(
                  undefined,
                  theme.value.lastUpdated.formatOptions,
              ).format(page.value.lastUpdated)
            : '';
    });
});
</script>

<template>
    <div class="page-meta">
        <a :href="editUrl">
            <span class="icon icon-edit" />
            {{ theme.editLink.text }}
        </a>
        <span v-if="updated">{{ theme.lastUpdated.text }} {{ updated }}</span>
    </div>
</template>
