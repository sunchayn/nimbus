import { useSharedStateRestoration } from '@/composables/request/useSharedStateRestoration';
import { AuthorizationType } from '@/interfaces/generated';
import { RequestBodyTypeEnum } from '@/interfaces/http';
import type { ShareableLinkPayload } from '@/interfaces/share';
import { useTabsStore } from '@/stores/request/useTabsStore';
import { useRoutesStore } from '@/stores/routes/useRoutesStore';
import { mount } from '@vue/test-utils';
import { createPinia, setActivePinia, type Pinia } from 'pinia';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { defineComponent } from 'vue';

/*
 * Fixtures.
 */

const toast = vi.hoisted(() => ({ success: vi.fn(), warning: vi.fn(), error: vi.fn() }));

vi.mock('@/components/base/toast', () => ({
    useAppToast: () => toast,
}));

const payload: ShareableLinkPayload = {
    method: 'post',
    endpoint: 'shared-route',
    headers: [{ key: 'X-Shared', value: 'val' }],
    queryParameters: [],
    body: { POST: { [RequestBodyTypeEnum.JSON]: '{"a":1}' } },
    payloadType: RequestBodyTypeEnum.JSON,
    authorization: { type: AuthorizationType.None },
};

describe('useSharedStateRestoration', () => {
    const originalNimbus = window.Nimbus;
    let pinia: Pinia;

    beforeEach(() => {
        pinia = createPinia();
        setActivePinia(pinia);

        window.Nimbus = {
            ...window.Nimbus,
            sharedState: { payload: payload, routeExists: true },
        };
    });

    afterEach(() => {
        window.Nimbus = originalNimbus;

        vi.clearAllMocks();
    });

    const mountRestoration = () => {
        useRoutesStore().isLoading = false;

        mount(
            defineComponent({
                setup: () => {
                    useSharedStateRestoration();

                    return () => null;
                },
            }),
            { global: { plugins: [pinia] } },
        );
    };

    it('opens a tab with the shared request once mounted', () => {
        // Arrange

        // Act

        mountRestoration();

        // Assert

        const store = useTabsStore();

        expect(store.tabs).toHaveLength(1);
        expect(store.activeTabId).toBe(store.tabs[0].id);
        expect(store.activeRequest).toMatchObject({
            method: 'POST',
            endpoint: 'shared-route',
            body: payload.body,
        });
        expect(store.tabs[0].response).toBeNull();
    });

    it('restores a payload that carries the current version', () => {
        // Arrange

        window.Nimbus = {
            ...window.Nimbus,
            sharedState: { payload: { ...payload, version: 1 }, routeExists: true },
        };

        // Act

        mountRestoration();

        // Assert

        expect(useTabsStore().tabs).toHaveLength(1);
        expect(toast.success).toHaveBeenCalledOnce();
    });

    it('shows the message of the backend and opens no tab for a newer version', () => {
        // Arrange

        const message =
            'This link uses format version 2, which this version of Nimbus cannot read. Update Nimbus to open it.';

        window.Nimbus = {
            ...window.Nimbus,
            sharedState: { payload: null, routeExists: false, error: message },
        };

        // Act

        mountRestoration();

        // Assert

        expect(useTabsStore().tabs).toHaveLength(0);
        expect(toast.error).toHaveBeenCalledWith(
            'Failed to Restore Shareable Link',
            expect.objectContaining({ description: message }),
        );
    });
});
