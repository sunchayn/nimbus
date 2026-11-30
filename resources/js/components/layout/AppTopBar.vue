<script setup lang="ts">
/**
 * @component AppTopBar
 * @description The application bar with the brand, the active environment, the current request and the app level actions.
 */
import { AppButton } from '@/components/base/button';
import { AppDropdownMenu } from '@/components/base/dropdown-menu';
import AppBrandIcon from '@/components/base/icons/AppBrandIcon.vue';
import { AppTooltip } from '@/components/base/tooltip';
import ToolboxDialog from '@/components/domain/Toolbox/ToolboxDialog.vue';
import { useEnvironmentSwitch } from '@/composables/environment/useEnvironmentSwitch';
import { useCommandPalette } from '@/composables/ui/useCommandPalette';
import { useExplorerVisibility } from '@/composables/ui/useExplorerVisibility';
import { useConfigStore } from '@/stores/core/useConfigStore';
import { useEnvironmentVariablesStore } from '@/stores/core/useEnvironmentVariablesStore';
import { isProductionEnvironment } from '@/utils/environment';
import { useEventListener } from '@vueuse/core';
import { computed } from 'vue';
import { useRoute, useRouter } from 'vue-router';

/*
 * Component Setup.
 */

const router = useRouter();
const route = useRoute();
const environmentStore = useEnvironmentVariablesStore();
const configStore = useConfigStore();
const { toggleExplorer } = useExplorerVisibility();
const { isHelpOpen, isToolboxOpen } = useCommandPalette();

/*
 * Constants.
 */

const openExternal = (href: string) => {
    window.open(href, '_blank', 'noopener,noreferrer');
};

const secondaryPages = ['environments', 'settings'];

/*
 * Computed & Methods.
 */

const isMain = computed(() => !secondaryPages.includes(String(route.name)));

// Cmd or Ctrl plus B toggles the routes sidebar on the main page.
useEventListener(window, 'keydown', event => {
    if (
        isMain.value &&
        (event.metaKey || event.ctrlKey) &&
        !event.altKey &&
        !event.shiftKey &&
        event.key.toLowerCase() === 'b'
    ) {
        event.preventDefault();
        toggleExplorer();
    }
});

const switchEnvironment = useEnvironmentSwitch();

const environmentItems = computed(() => [
    environmentStore.enabledEnvironments.map(environment => ({
        label: environment.name,
        type: 'checkbox' as const,
        checked: environment.id === environmentStore.activeEnvironment.id,
        onSelect: () => switchEnvironment(environment.id),
    })),
    [
        {
            label: 'Manage environments',
            icon: 'i-hugeicons-all-bookmark',
            onSelect: () => router.push({ name: 'environments' }),
        },
    ],
]);

const isProduction = computed(() =>
    isProductionEnvironment(environmentStore.activeEnvironment),
);

const switcherColor = computed(() => {
    if (isProduction.value) {
        return 'error';
    }

    const { isCurrentHost, activeEnvironment } = environmentStore;

    if (!isCurrentHost) {
        return 'warning';
    }

    return activeEnvironment.detected === 'staging' ? 'warning' : 'neutral';
});

const links = [
    {
        label: 'Documentation',
        icon: 'i-hugeicons-book-open-01',
        onClick: () =>
            openExternal(
                'https://github.com/sunchayn/nimbus/tree/base/wiki/user-guide#getting-started',
            ),
    },
    {
        label: 'GitHub',
        icon: 'i-hugeicons-github',
        onClick: () => openExternal('https://github.com/sunchayn/nimbus'),
    },
];

const pageAction = (label: string, icon: string, name: string, active: boolean) => ({
    label: label,
    icon: icon,
    active: active,
    onClick: () => router.push({ name: name }),
});

const pages = computed(() => [
    pageAction('HTTP Client', 'i-hugeicons-internet-antenna-03', 'main', isMain.value),
]);

const settings = computed(() =>
    pageAction(
        'Settings',
        'i-hugeicons-settings-01',
        'settings',
        route.name === 'settings',
    ),
);

const appName = computed(() => configStore.appName);
</script>

<template>
    <header
        class="h-toolbar px-base bg-default gap-base grid grid-cols-[1fr_auto_1fr] items-center border-b"
        data-testid="app-top-bar"
    >
        <div class="gap-base flex min-w-0 items-center">
            <div class="gap-tight flex items-center">
                <AppBrandIcon class="size-icon-lg" />
                <span class="flex items-center">
                    <span class="text-highlighted text-sm font-semibold max-sm:hidden">
                        Nimbus
                    </span>
                    <span v-if="appName" class="text-muted text-sm">
                        &nbsp;/ {{ appName }}
                    </span>
                </span>
            </div>

            <div class="border-default h-chip-sm border-l" aria-hidden="true" />

            <div class="gap-tight flex items-center">
                <AppTooltip
                    v-for="action in pages"
                    :key="action.label"
                    :text="action.label"
                >
                    <AppButton
                        :aria-label="action.label"
                        :icon="action.icon"
                        color="neutral"
                        :variant="action.active ? 'soft' : 'ghost'"
                        size="sm"
                        @click="action.onClick"
                    />
                </AppTooltip>
            </div>
        </div>

        <AppDropdownMenu
            :items="environmentItems"
            :content="{ align: 'center' }"
            :ui="{ content: 'max-w-80', itemLabel: 'truncate' }"
        >
            <AppButton
                :color="switcherColor"
                variant="ghost"
                size="xs"
                :icon="environmentStore.isCurrentHost ? undefined : 'i-hugeicons-cloud'"
                trailing-icon="i-hugeicons-arrow-down-01"
                :label="environmentStore.activeEnvironment.name"
                :ui="{ label: 'truncate' }"
                class="max-w-64 border-1 border-dashed"
                data-testid="environment-switcher"
                :data-environment-current-host="environmentStore.isCurrentHost"
            />
        </AppDropdownMenu>

        <div class="gap-base flex items-center justify-end">
            <div class="max-xs:hidden gap-tight flex items-center">
                <AppTooltip
                    v-for="action in links"
                    :key="action.label"
                    :text="action.label"
                >
                    <AppButton
                        :aria-label="action.label"
                        :icon="action.icon"
                        color="neutral"
                        variant="ghost"
                        size="sm"
                        @click="action.onClick"
                    />
                </AppTooltip>

                <AppTooltip text="Keyboard shortcuts (?)">
                    <AppButton
                        aria-label="Keyboard shortcuts"
                        icon="i-hugeicons-keyboard"
                        color="neutral"
                        variant="ghost"
                        size="sm"
                        data-testid="shortcuts-button"
                        @click="isHelpOpen = true"
                    />
                </AppTooltip>
            </div>

            <div
                class="border-default max-xs:hidden h-chip-sm border-l"
                aria-hidden="true"
            />

            <div class="gap-tight flex items-center">
                <AppTooltip text="Toolbox">
                    <AppButton
                        aria-label="Toolbox"
                        icon="i-hugeicons-tools"
                        color="neutral"
                        variant="ghost"
                        size="sm"
                        data-testid="toolbox-button"
                        @click="isToolboxOpen = true"
                    />
                </AppTooltip>

                <AppTooltip :text="settings.label">
                    <AppButton
                        :aria-label="settings.label"
                        :icon="settings.icon"
                        color="neutral"
                        :variant="settings.active ? 'soft' : 'ghost'"
                        size="sm"
                        @click="settings.onClick"
                    />
                </AppTooltip>
            </div>
        </div>
    </header>

    <ToolboxDialog v-model:open="isToolboxOpen" />
</template>
