<script setup lang="ts">
import { useData } from 'vitepress';
import { computed, ref } from 'vue';
import { currentSection, pagePath } from '../current';

const { page, theme } = useData();
const isCopied = ref(false);

const folder = computed(() => {
    const path = pagePath(page.value.relativePath);
    const section = currentSection(page.value.relativePath);
    const group = section.items.find(item =>
        item.items?.some(child => child.link === path),
    );

    return group?.text ?? section.label;
});

const editUrl = computed(() =>
    theme.value.editLink.pattern.replace(':path', page.value.filePath),
);

const copyPage = async () => {
    // We strip the zero width space that every heading anchor holds.
    const text = document
        .querySelector<HTMLElement>('.vp-doc')
        ?.innerText.replaceAll('\u200B', '');

    if (!text) {
        return;
    }

    try {
        await navigator.clipboard.writeText(text);
    } catch {
        // If the browser blocks the clipboard, the label stays the same.
        return;
    }

    isCopied.value = true;
    setTimeout(() => (isCopied.value = false), 1500);
};
</script>

<template>
    <div class="page-bar">
        <div class="breadcrumbs">
            <span class="icon icon-folder" />
            <span>{{ folder }}</span>
            <span class="icon icon-chevron" />
            <strong>{{ page.title }}</strong>
        </div>
        <div class="page-actions">
            <a
                class="bar-button"
                :href="editUrl"
                :aria-label="theme.editLink.text"
                target="_blank"
                rel="noreferrer"
            >
                <span class="icon icon-edit" />
                <span class="bar-label">{{ theme.editLink.text }}</span>
            </a>
            <button
                type="button"
                class="bar-button"
                aria-label="Copy page"
                @click="copyPage"
            >
                <span class="icon icon-copy" />
                <span class="bar-label">
                    {{ isCopied ? 'Copied' : 'Copy page' }}
                </span>
            </button>
        </div>
    </div>
</template>
