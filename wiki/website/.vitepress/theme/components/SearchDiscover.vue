<script setup lang="ts">
import { withBase } from 'vitepress';
import { onBeforeUnmount, onMounted, shallowRef } from 'vue';

const suggestions = [
    {
        icon: 'install',
        title: 'Install Nimbus',
        text: 'Add the package to your app and open it.',
        link: '/guide/get-started/installation',
    },
    {
        icon: 'play',
        title: 'Send a first request',
        text: 'Pick a route, fill it in and read the response.',
        link: '/guide/get-started/your-first-request',
    },
    {
        icon: 'wand',
        title: 'Schema and auto-fill',
        text: 'Fill a body from your validation rules.',
        link: '/guide/send-requests/schema-and-auto-fill',
    },
    {
        icon: 'environment',
        title: 'Environments',
        text: 'Switch between local, staging and production.',
        link: '/guide/send-requests/environments',
    },
    {
        icon: 'command',
        title: 'Command palette',
        text: 'Work from the keyboard and change the theme.',
        link: '/guide/organize-and-share/command-palette-and-themes',
    },
    {
        icon: 'agent',
        title: 'MCP server',
        text: 'Let an AI agent read routes and send requests.',
        link: '/guide/organize-and-share/mcp-server',
    },
];

// A failed search gets a shorter list, so the message stays in focus.
const fallbacks = suggestions.slice(0, 4);

// Neither search window has a slot, so we move the panel into it.
const host = shallowRef<Element | null>(null);

let observer: MutationObserver | undefined;

const findHost = () => {
    host.value = document.querySelector('.VPLocalSearchBox .shell, .DocSearch-Modal');
};

const close = () => {
    host.value
        ?.closest('.VPLocalSearchBox, .DocSearch-Container')
        ?.querySelector<HTMLElement>('.backdrop, .DocSearch-Close')
        ?.click();
};

// Both windows are added to and removed from the body as a whole.
onMounted(() => {
    observer = new MutationObserver(findHost);
    observer.observe(document.body, { childList: true });
});

onBeforeUnmount(() => observer?.disconnect());
</script>

<template>
    <Teleport v-if="host" :to="host">
        <nav class="search-discover" aria-label="Suggested pages">
            <p class="search-discover-title">Discover</p>
            <ul>
                <li v-for="item in suggestions" :key="item.link">
                    <a :href="withBase(item.link)" @click="close">
                        <span class="search-discover-icon">
                            <span class="icon" :class="`icon-${item.icon}`" />
                        </span>
                        <strong>{{ item.title }}</strong>
                        <span>{{ item.text }}</span>
                    </a>
                </li>
            </ul>
        </nav>

        <nav class="search-missing" aria-label="Pages to try instead">
            <p class="search-discover-title">Or start here</p>
            <ul>
                <li v-for="item in fallbacks" :key="item.link">
                    <a :href="withBase(item.link)" @click="close">
                        <span class="icon" :class="`icon-${item.icon}`" />
                        {{ item.title }}
                    </a>
                </li>
            </ul>
        </nav>
    </Teleport>
</template>
