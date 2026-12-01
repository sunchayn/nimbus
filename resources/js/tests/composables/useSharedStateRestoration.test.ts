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

vi.mock('@/components/base/toast', () => ({
    useAppToast: () => ({ success: vi.fn(), warning: vi.fn(), error: vi.fn() }),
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
    });

    it('opens a tab with the shared request once mounted', () => {
        // Arrange

        useRoutesStore().isLoading = false;

        // Act

        mount(
            defineComponent({
                setup: () => {
                    useSharedStateRestoration();

                    return () => null;
                },
            }),
            { global: { plugins: [pinia] } },
        );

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
});
