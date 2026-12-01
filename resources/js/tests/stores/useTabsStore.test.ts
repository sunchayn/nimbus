import { ParameterType } from '@/interfaces';
import { AuthorizationType } from '@/interfaces/generated';
import type { RequestLog } from '@/interfaces/history/logs';
import { RequestBodyTypeEnum } from '@/interfaces/http';
import type { RouteDefinition } from '@/interfaces/routes';
import { useTabsStore } from '@/stores/request/useTabsStore';
import { useRoutesStore } from '@/stores/routes/useRoutesStore';
import { createPinia, setActivePinia } from 'pinia';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { nextTick, reactive } from 'vue';

/*
 * Fixtures.
 */

const preferences = reactive({
    autoRefreshRoutes: true,
    maxHistoryLogs: 100,
    theme: 'system' as const,
    defaultRequestBodyType: -1 as RequestBodyTypeEnum | -1,
    defaultAuthorizationType: AuthorizationType.CurrentUser,
});

const apiUrl = 'https://api.example.com';
let activeApplication: string | null = 'app-1';
let headers: Array<{
    header: string;
    type: 'raw' | 'generator';
    value: string | number;
}> = [{ header: 'X-App-1', type: 'raw', value: 'value-1' }];

vi.mock('@/utils/value-generator/generateValue', () => ({
    generateValue: (type: string) => `generated-${type}`,
}));

vi.mock('@/stores/core/useSettingsStore', () => ({
    useSettingsStore: () => ({ preferences: preferences }),
}));

vi.mock('@/stores/core/useConfigStore', () => ({
    useConfigStore: () => ({
        get apiUrl() {
            return apiUrl;
        },
        get activeApplication() {
            return activeApplication;
        },
        get headers() {
            return headers;
        },
    }),
}));

vi.mock('@/stores/core/useEnvironmentVariablesStore', () => ({
    useEnvironmentVariablesStore: () => ({
        isCurrentHost: true,
        get baseUrl() {
            return apiUrl;
        },
        resolve: (value: string) => value,
    }),
}));

const baseRoute: RouteDefinition = {
    method: 'GET',
    endpoint: 'users',
    shortEndpoint: 'users',
    schema: { shape: {}, extractionErrors: null },
};

const secondRoute: RouteDefinition = {
    method: 'POST',
    endpoint: 'posts',
    shortEndpoint: 'posts',
    schema: { shape: {}, extractionErrors: null },
};

describe('useTabsStoreUnitTest', () => {
    beforeEach(() => {
        setActivePinia(createPinia());
        vi.clearAllMocks();
        activeApplication = 'app-1';
        headers = [{ header: 'X-App-1', type: 'raw', value: 'value-1' }];
    });

    /*
     * Tab Management.
     */

    describe('Tab Management', () => {
        it('opens a new tab and sets it as active', () => {
            // Arrange

            const store = useTabsStore();

            // Act

            store.openTab(baseRoute, [baseRoute]);

            // Assert

            expect(store.tabs).toHaveLength(1);
            expect(store.tabs[0].id).toMatch(/^[0-9a-f-]{36}$/);
            expect(store.activeTabId).toBe(store.tabs[0].id);
            expect(store.activeTab?.title).toBe('/users');
        });

        it('activates the existing tab when its request was not sent yet', () => {
            // Arrange

            const store = useTabsStore();
            store.openTab(baseRoute, [baseRoute]);
            const firstTabId = store.tabs[0].id;
            store.openTab(secondRoute, [secondRoute]);

            // Act

            store.openTab(baseRoute, [baseRoute]);

            // Assert

            expect(store.tabs).toHaveLength(2);
            expect(store.activeTabId).toBe(firstTabId);
        });

        it('opens a new tab when the existing tab already sent its request', () => {
            // Arrange

            const store = useTabsStore();
            store.openTab(baseRoute, [baseRoute]);
            store.tabs[0].request.wasExecuted = true;

            // Act

            store.openTab(baseRoute, [baseRoute]);

            // Assert

            expect(store.tabs).toHaveLength(2);
            expect(store.activeTabId).toBe(store.tabs[1].id);
        });

        it('removes the stored cookies toggle of a closed tab and of stale tabs', async () => {
            // Arrange

            const store = useTabsStore();
            store.openTab(baseRoute, [baseRoute]);
            store.openTab(secondRoute, [secondRoute]);
            const [first, second] = store.tabs.map(tab => tab.id);
            const prefix = 'nimbus:response-viewer-cookies-decrypted-';

            window.localStorage.setItem(prefix + first, 'true');
            window.localStorage.setItem(prefix + second, 'true');
            window.localStorage.setItem(prefix + 'stale-tab', 'true');

            // Act

            store.closeTab(second);
            await nextTick();

            // Assert

            expect(window.localStorage.getItem(prefix + first)).toBe('true');
            expect(window.localStorage.getItem(prefix + second)).toBeNull();
            expect(window.localStorage.getItem(prefix + 'stale-tab')).toBeNull();
        });

        it('closes a tab and updates active tab if necessary', () => {
            // Arrange

            const store = useTabsStore();
            store.openTab(baseRoute, [baseRoute]);
            store.openTab(secondRoute, [secondRoute]);
            const secondTabId = store.tabs[1].id;

            // Act

            store.closeTab(secondTabId);

            // Assert

            expect(store.tabs).toHaveLength(1);
            expect(store.activeTabId).toBe(store.tabs[0].id);
        });

        it('reorders tabs using moveTab', () => {
            // Arrange

            const store = useTabsStore();
            store.openTab(baseRoute, [baseRoute]);
            const firstId = store.tabs[0].id;
            store.openTab(secondRoute, [secondRoute]);
            const secondId = store.tabs[1].id;

            // Act

            store.moveTab(0, 1);

            // Assert

            expect(store.tabs[0].id).toBe(secondId);
            expect(store.tabs[1].id).toBe(firstId);
        });
    });

    /*
     * Response Management.
     */

    describe('Tab Context Actions', () => {
        const openThree = () => {
            const store = useTabsStore();
            const thirdRoute = { ...secondRoute, endpoint: 'api/posts' };
            store.openTab(baseRoute, [baseRoute]);
            store.openTab(secondRoute, [secondRoute]);
            store.openTab(thirdRoute, [thirdRoute]);

            return store;
        };

        it('closes the other tabs and keeps pinned ones', () => {
            // Arrange

            const store = openThree();
            const [first, second, third] = store.tabs.map(tab => tab.id);
            store.togglePinTab(first);

            // Act

            store.closeOtherTabs(third);

            // Assert

            expect(store.tabs.map(tab => tab.id)).toEqual([first, third]);
            expect(store.activeTabId).toBe(third);
            expect(store.tabs.some(tab => tab.id === second)).toBe(false);
        });

        it('closes the tabs to the left and activates the target when needed', () => {
            // Arrange

            const store = openThree();
            const [, second, third] = store.tabs.map(tab => tab.id);
            store.setActiveTab(store.tabs[0].id);

            // Act

            store.closeTabsToLeft(third);

            // Assert

            expect(store.tabs.map(tab => tab.id)).toEqual([third]);
            expect(store.activeTabId).toBe(third);
            expect(store.tabs.some(tab => tab.id === second)).toBe(false);
        });

        it('keeps pinned tabs when closing to the left and right', () => {
            // Arrange

            const store = openThree();
            const [first, second, third] = store.tabs.map(tab => tab.id);
            store.togglePinTab(first);

            // Act & Assert

            store.closeTabsToLeft(third);
            expect(store.tabs.map(tab => tab.id)).toEqual([first, third]);

            store.togglePinTab(third);
            store.closeTabsToRight(first);
            expect(store.tabs.map(tab => tab.id)).toEqual([first, third]);
            expect(store.tabs.some(tab => tab.id === second)).toBe(false);
        });

        it('ignores unknown tab ids', () => {
            // Arrange

            const store = openThree();
            const before = store.tabs.map(tab => tab.id);

            // Act

            store.closeOtherTabs('missing');
            store.closeTabsToLeft('missing');
            store.closeTabsToRight('missing');
            store.renameTab('missing', 'x');
            store.togglePinTab('missing');

            // Assert

            expect(store.tabs.map(tab => tab.id)).toEqual(before);
        });

        it('closes the tabs to the right', () => {
            // Arrange

            const store = openThree();
            const [first, second] = store.tabs.map(tab => tab.id);

            // Act

            store.closeTabsToRight(second);

            // Assert

            expect(store.tabs.map(tab => tab.id)).toEqual([first, second]);
        });

        it('renames a tab and restores the route title on a blank name', () => {
            // Arrange

            const store = openThree();
            const id = store.tabs[0].id;

            // Act & Assert

            store.renameTab(id, '  My tab ');
            expect(store.tabs[0].customTitle).toBe('My tab');

            store.renameTab(id, '   ');
            expect(store.tabs[0].customTitle).toBeUndefined();
        });

        it('keeps pinned tabs at the start of the list', () => {
            // Arrange

            const store = openThree();
            const third = store.tabs[2].id;

            // Act

            store.togglePinTab(third);

            // Assert

            expect(store.tabs[0].id).toBe(third);
            expect(store.tabs[0].pinned).toBe(true);

            store.togglePinTab(third);
            expect(store.tabs[0].pinned).toBe(false);
        });
    });

    describe('Response Management', () => {
        it('updates active tab response', () => {
            // Arrange

            const store = useTabsStore();
            store.openTab(baseRoute, [baseRoute]);
            const mockLog = {
                id: 'log-1',
                method: 'GET',
                endpoint: 'users',
            } as unknown as RequestLog;

            // Act

            store.updateActiveTabResponse(mockLog);

            // Assert

            expect(store.activeResponse).toEqual(mockLog);
            expect(store.tabs[0].response).toEqual(mockLog);
        });

        it('isolates responses per tab', () => {
            // Arrange

            const store = useTabsStore();
            store.openTab(baseRoute, [baseRoute]);
            const id1 = store.tabs[0].id;
            store.openTab(secondRoute, [secondRoute]);
            const id2 = store.tabs[1].id;

            const log1 = {
                id: 'log-1',
                endpoint: 'users',
            } as unknown as RequestLog;
            const log2 = {
                id: 'log-2',
                endpoint: 'posts',
            } as unknown as RequestLog;

            // Act

            store.setActiveTab(id1);
            store.updateActiveTabResponse(log1);
            store.setActiveTab(id2);
            store.updateActiveTabResponse(log2);

            // Assert

            expect(store.tabs.find(t => t.id === id1)?.response).toEqual(log1);
            expect(store.tabs.find(t => t.id === id2)?.response).toEqual(log2);
            expect(store.activeResponse).toEqual(log2);
        });
    });

    /*
     * Request Building.
     */

    describe('Request Building', () => {
        it('updates request data for the active tab', () => {
            // Arrange

            const store = useTabsStore();
            store.openTab(baseRoute, [baseRoute]);

            // Act

            store.updateRequestEndpoint('new-endpoint');

            // Assert

            expect(store.activeRequest?.endpoint).toEqual('new-endpoint');
        });

        it('offers the last used authorization to a route that needs one', () => {
            // Arrange

            const store = useTabsStore();
            const protectedRoute: RouteDefinition = {
                ...secondRoute,
                metadata: { auth: 'required' },
            };

            store.openTab(baseRoute, [baseRoute]);
            store.updateAuthorization({ type: AuthorizationType.Bearer, value: 'token' });

            // The second tab inherits the bearer token, then the user clears it.
            store.openTab({ ...baseRoute, endpoint: 'orders', method: 'POST' }, []);
            store.updateAuthorization({ type: AuthorizationType.None });

            // Act

            store.openTab(protectedRoute, [protectedRoute]);

            // Assert

            expect(store.activeRequest?.authorization).toEqual({
                type: AuthorizationType.Bearer,
                value: 'token',
            });
        });

        it('keeps no authorization for a route that needs none', () => {
            // Arrange

            const store = useTabsStore();

            store.openTab(baseRoute, [baseRoute]);
            store.updateAuthorization({ type: AuthorizationType.Bearer, value: 'token' });
            store.openTab({ ...baseRoute, endpoint: 'orders', method: 'POST' }, []);
            store.updateAuthorization({ type: AuthorizationType.None });

            // Act

            store.openTab(secondRoute, [secondRoute]);

            // Assert

            expect(store.activeRequest?.authorization).toEqual({
                type: AuthorizationType.None,
            });
        });

        it('synchronizes global headers when switching apps across tabs', () => {
            // Arrange

            const store = useTabsStore();
            store.openTab(baseRoute, [baseRoute]);

            // Simulate initial sync
            store.activeApplication = 'app-1';
            store.lastSyncedGlobalHeaders = [
                {
                    key: 'X-App-1',
                    value: 'value-1',
                    type: ParameterType.Text,
                    enabled: true,
                },
            ];

            // Mock app switch
            activeApplication = 'app-2';
            headers = [{ header: 'X-App-2', type: 'raw', value: 'value-2' }];

            // Act

            store.syncGlobalHeadersWhenApplicable();

            // Assert

            expect(store.activeRequest?.headers[0].key).toBe('X-App-2');
            expect(store.activeApplication).toBe('app-2');
        });
    });

    /*
     * Restoration.
     */

    describe('Schema refresh', () => {
        it('gives an open tab the schema of the loaded routes', async () => {
            // Arrange

            const store = useTabsStore();
            const routesStore = useRoutesStore();
            store.openTab(baseRoute, [baseRoute]);

            const freshRoute: RouteDefinition = {
                ...baseRoute,
                schema: {
                    shape: { type: 'object', properties: { name: { type: 'string' } } },
                    extractionErrors: null,
                },
            };

            // Act

            routesStore.routes = {
                v1: [{ name: 'f', path: 'f', routes: [freshRoute], children: [] }],
            };
            await nextTick();

            // Assert

            expect(store.activeRequest?.schema).toEqual(freshRoute.schema);
            expect(store.activeRequest?.routeDefinition).toEqual(freshRoute);
        });

        it('keeps the schema of a tab whose route is no longer served', async () => {
            // Arrange

            const store = useTabsStore();
            store.openTab(baseRoute, [baseRoute]);

            // Act

            useRoutesStore().routes = {
                v1: [{ name: 'f', path: 'f', routes: [secondRoute], children: [] }],
            };
            await nextTick();

            // Assert

            expect(store.activeRequest?.schema).toEqual(baseRoute.schema);
        });
    });

    describe('Stale saved state', () => {
        it('keeps usable tabs and drops tabs without a route definition', () => {
            // Arrange

            const store = useTabsStore();

            store.openTab(baseRoute, [baseRoute]);

            const usableTab = store.tabs[0];

            store.tabs.push({
                id: 'stale',
                title: 'stale',
                method: 'GET',
                request: { method: 'GET' },
                response: null,
            } as never);

            // Act

            store.discardUnusableTabs();

            // Assert

            expect(store.tabs).toEqual([usableTab]);
            expect(store.activeTabId).toBe(usableTab.id);
        });

        it('resets when the saved tabs have the wrong shape', () => {
            // Arrange

            const store = useTabsStore();

            store.tabs = 'x' as never;
            store.activeTabId = 5 as never;

            // Act

            store.discardUnusableTabs();

            // Assert

            expect(store.tabs).toEqual([]);
            expect(store.activeTabId).toBeNull();
        });
    });

    describe('Restoration', () => {
        const makeLog = (route: RouteDefinition): RequestLog =>
            ({
                durationInMs: 5,
                isProcessing: false,
                request: {
                    method: route.method,
                    endpoint: route.endpoint,
                    headers: [],
                    queryParameters: [],
                    body: null,
                    payloadType: RequestBodyTypeEnum.JSON,
                    authorization: { type: AuthorizationType.None },
                    routeDefinition: route,
                },
                response: { status: 200, headers: [], body: '', timestamp: 1 },
            }) as unknown as RequestLog;

        it('restores a history log into a new tab and keeps the active tab', () => {
            // Arrange

            const store = useTabsStore();
            useRoutesStore().routes = {
                v1: [{ name: 'f', path: 'f', routes: [baseRoute], children: [] }],
            };
            store.openTab(baseRoute, [baseRoute]);
            store.openTab(secondRoute, [secondRoute]);
            const activeTabId = store.activeTabId;
            const log = makeLog(baseRoute);

            // Act

            store.restoreFromHistory(log);

            // Assert

            expect(store.tabs).toHaveLength(3);
            expect(store.tabs[1].request.endpoint).toBe('posts');
            expect(store.tabs[1].id).toBe(activeTabId);
            expect(store.activeTabId).toBe(store.tabs[2].id);
            expect(store.activeTab?.title).toBe('/users');
            expect(store.activeTab?.method).toBe('GET');
            expect(store.activeRequest?.routeDefinition).toEqual(baseRoute);
            expect(store.activeRequest?.wasExecuted).toBe(true);
            expect(store.activeTab?.response).toEqual(log);
        });

        it('falls back to the logged route when the route no longer exists', () => {
            // Arrange

            const store = useTabsStore();
            useRoutesStore().routes = null;

            // Act

            store.restoreFromHistory(makeLog(baseRoute));

            // Assert

            expect(store.tabs).toHaveLength(1);
            expect(store.activeRequest?.routeDefinition).toEqual(baseRoute);
        });

        it('opens a separate tab each time the same log is restored', () => {
            // Arrange

            const store = useTabsStore();
            const log = makeLog(baseRoute);

            // Act

            store.restoreFromHistory(log);
            store.restoreFromHistory(log);

            // Assert

            expect(store.tabs).toHaveLength(2);
        });

        it('opens an imported tab and activates it', () => {
            // Arrange

            const store = useTabsStore();
            store.restoreFromHistory(makeLog(baseRoute));
            const { title, method, request, response } = store.tabs[0];

            // Act

            store.openImportedTab({
                title: title,
                method: method,
                request: request,
                response: response,
            });

            // Assert

            expect(store.tabs).toHaveLength(2);
            expect(store.activeTabId).toBe(store.tabs[1].id);
            expect(store.tabs[1].id).not.toBe(store.tabs[0].id);
        });
    });

    /*
     * Workspace.
     */

    describe('Saved requests', () => {
        const file = {
            version: 1,
            id: 'request-1234',
            name: 'Create post',
            method: 'POST',
            endpoint: 'posts',
            route: 'posts.store',
            headers: [{ key: 'Accept', value: 'application/json', enabled: false }],
            query: [{ key: 'page', value: '2', enabled: true }],
            body: { type: 'json' as const, content: '{"title":"{{title}}"}' },
            authorization: { type: AuthorizationType.Bearer, value: '{{token}}' },
        };

        it('opens a tab linked to the file', () => {
            // Arrange

            const store = useTabsStore();

            // Act

            store.openSavedRequest({ request: file, hash: 'hash-1' });

            // Assert

            expect(store.tabs).toHaveLength(1);
            expect(store.activeTabId).toBe(store.tabs[0].id);
            expect(store.activeRequest).toMatchObject({
                method: 'POST',
                endpoint: 'posts',
                payloadType: RequestBodyTypeEnum.JSON,
                authorization: { type: AuthorizationType.Bearer, value: '{{token}}' },
            });
            expect(store.activeRequest?.headers).toHaveLength(1);
            expect(store.activeRequest?.body.POST?.[RequestBodyTypeEnum.JSON]).toBe(
                '{"title":"{{title}}"}',
            );
            expect(store.tabs[0].workspace).toMatchObject({
                id: 'request-1234',
                name: 'Create post',
                hash: 'hash-1',
            });
        });

        it('connects the file to its route by name', () => {
            // Arrange

            const routesStore = useRoutesStore();

            routesStore.routes = {
                v1: [
                    {
                        name: 'posts',
                        path: 'posts',
                        children: [],
                        routes: [
                            {
                                ...secondRoute,
                                endpoint: 'blog/posts',
                                metadata: { name: 'posts.store' },
                            },
                        ],
                    },
                ],
            };

            const store = useTabsStore();

            // Act

            store.openSavedRequest({ request: file, hash: 'hash-1' });

            // Assert

            expect(store.activeRequest?.routeDefinition.endpoint).toBe('blog/posts');
            expect(store.activeRequest?.endpoint).toBe('posts');
        });

        it('activates the tab that is already open for the file', () => {
            // Arrange

            const store = useTabsStore();

            store.openSavedRequest({ request: file, hash: 'hash-1' });
            store.openTab(baseRoute, [baseRoute]);

            // Act

            store.openSavedRequest({ request: file, hash: 'hash-1' });

            // Assert

            expect(store.tabs).toHaveLength(2);
            expect(store.activeTabId).toBe(store.tabs[0].id);
        });

        it('replaces the content of the open tab when it reloads the file', () => {
            // Arrange

            const store = useTabsStore();

            store.openSavedRequest({ request: file, hash: 'hash-1' });

            store.tabs[0].request.endpoint = 'changed';

            // Act

            store.reloadSavedRequest({
                request: { ...file, endpoint: 'posts/new' },
                hash: 'hash-2',
            });

            // Assert

            expect(store.tabs).toHaveLength(1);
            expect(store.activeRequest?.endpoint).toBe('posts/new');
            expect(store.tabs[0].workspace?.hash).toBe('hash-2');
        });

        it('does not change the active tab when it reloads another tab', () => {
            // Arrange

            const store = useTabsStore();

            store.openSavedRequest({ request: file, hash: 'hash-1' });
            const savedTabId = store.tabs[0].id;
            store.openSavedRequest({
                request: { ...file, id: 'request-5678' },
                hash: 'hash-3',
            });

            // Act

            store.reloadSavedRequest({ request: file, hash: 'hash-2' });

            // Assert

            expect(store.tabs.find(tab => tab.id === savedTabId)?.workspace?.hash).toBe(
                'hash-2',
            );
            expect(store.activeTabId).not.toBe(savedTabId);
        });

        it('leaves the tabs alone when it reloads a file that is not open', () => {
            // Arrange

            const store = useTabsStore();

            // Act

            store.reloadSavedRequest({ request: file, hash: 'hash-1' });

            // Assert

            expect(store.tabs).toHaveLength(0);
        });
    });
});
