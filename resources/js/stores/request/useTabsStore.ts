import type { AuthorizationContract } from '@/interfaces/auth/authorization';
import { AuthorizationType } from '@/interfaces/generated';
import type { RequestLog } from '@/interfaces/history/logs';
import {
    RequestBodyTypeEnum,
    type GeneratorType,
    type PendingRequest,
    type RequestOptions,
    type SourceGlobalHeaders,
} from '@/interfaces/http';
import type { RouteDefinition } from '@/interfaces/routes/routes';
import type { ShareableLinkPayload } from '@/interfaces/share';
import type { ParameterContract } from '@/interfaces/ui';
import { ParameterType } from '@/interfaces/ui';
import type { Tab } from '@/interfaces/ui/tabs';
import type { StoredWorkspaceRequest } from '@/interfaces/workspace';
import { useConfigStore } from '@/stores/core/useConfigStore';
import { useEnvironmentVariablesStore } from '@/stores/core/useEnvironmentVariablesStore';
import { useSettingsStore } from '@/stores/core/useSettingsStore';
import { useRoutesStore } from '@/stores/routes/useRoutesStore';
import { HOST_ONLY_AUTHORIZATION_TYPES } from '@/utils/environment';
import {
    cloneParameters,
    createDefaultAuthorization,
    createRequestFromShareableLinkPayload,
    restoreResponseBody,
} from '@/utils/request/pendingRequestBuilders';
import { buildRequestUrl } from '@/utils/request/requestUrlBuilder';
import { getDefaultPayloadTypeForRoute } from '@/utils/request/requestUtils';
import { defaultRequestName } from '@/utils/request/tabTitle';
import { findRouteByName, findRoutesByEndpoint } from '@/utils/routes';
import { formDataSerializer } from '@/utils/stores/formDataSerializer';
import { generateValue } from '@/utils/value-generator/generateValue';
import { generateValueFromType } from '@/utils/value-generator/generateValueFromType';
import { fromRequestFile, serializeRequestFile, toRequestFile } from '@/utils/workspace';
import { defineStore } from 'pinia';
import { v4 as uuidv4 } from 'uuid';
import { computed, ref, shallowRef, watch } from 'vue';

/**
 * Checks the fields every restored tab is read through.
 */
const isUsableTab = (tab: unknown): tab is Tab => {
    const candidate = tab as Partial<Tab> | null;

    return (
        typeof candidate?.id === 'string' &&
        typeof candidate.request?.method === 'string' &&
        typeof candidate.request.routeDefinition?.endpoint === 'string'
    );
};

/**
 * Store for managing application tabs and their associated request states.
 */
export const useTabsStore = defineStore(
    'tabs',
    () => {
        /*
         * Stores.
         */

        const settingsStore = useSettingsStore();
        const configStore = useConfigStore();
        const routesStore = useRoutesStore();
        const environmentVariablesStore = useEnvironmentVariablesStore();

        /*
         * State.
         */

        const tabs = ref<Tab[]>([]);
        const activeTabId = shallowRef<string | null>(null);

        const activeApplication = shallowRef<string | null>(null);
        const lastSyncedGlobalHeaders = ref<ParameterContract[]>([]);

        /*
         * Computed.
         */

        const activeTab = computed(
            () => tabs.value.find(tab => tab.id === activeTabId.value) ?? null,
        );

        const activeRequest = computed(() => activeTab.value?.request ?? null);
        const activeResponse = computed(() => activeTab.value?.response ?? null);

        /**
         * Alias for activeRequest (backward compatibility during migration).
         */
        const pendingRequestData = computed(() => activeRequest.value);

        const hasActiveRequest = computed(() => activeRequest.value !== null);

        /*
         * Internal Helpers.
         */

        const generateGlobalHeaders = (): ParameterContract[] => {
            return configStore.headers.map(
                (globalHeader: SourceGlobalHeaders): ParameterContract => {
                    const value =
                        globalHeader.type === 'generator'
                            ? generateValueFromType(
                                  globalHeader.value as GeneratorType,
                                  generateValue,
                              )
                            : String(globalHeader.value);

                    return {
                        type: ParameterType.Text,
                        key: globalHeader.header,
                        value: value,
                        enabled: true,
                    };
                },
            );
        };

        function useCurrentApplicationGlobalHeaders() {
            if (!activeRequest.value) {
                return;
            }

            const previousGlobalHeaderKeys = lastSyncedGlobalHeaders.value.map(
                header => header.key,
            );

            const filteredHeaders = activeRequest.value.headers.filter(
                header => !previousGlobalHeaderKeys.includes(header.key),
            );

            const newGlobalHeaders = generateGlobalHeaders();

            activeRequest.value.headers = [...newGlobalHeaders, ...filteredHeaders];
            lastSyncedGlobalHeaders.value = newGlobalHeaders;
        }

        const getAuthorizationForNewRequest = (): AuthorizationContract => {
            const authorization =
                activeRequest.value?.authorization ??
                createDefaultAuthorization(
                    settingsStore.preferences.defaultAuthorizationType,
                );

            // Host only authorization cannot work on other environments.
            return !environmentVariablesStore.isCurrentHost &&
                HOST_ONLY_AUTHORIZATION_TYPES.includes(authorization.type)
                ? { type: AuthorizationType.None }
                : authorization;
        };

        const getDefaultPayload = (route: RouteDefinition): RequestBodyTypeEnum => {
            if (settingsStore.preferences.defaultRequestBodyType === -1) {
                return getDefaultPayloadTypeForRoute(route);
            }

            return settingsStore.preferences.defaultRequestBodyType;
        };

        function syncGlobalHeadersForRequest(request: PendingRequest) {
            const newGlobalHeaders = generateGlobalHeaders();

            const newGlobalHeaderKeys = newGlobalHeaders.map(header => header.key);
            const filteredHeaders = request.headers.filter(
                header => !newGlobalHeaderKeys.includes(header.key),
            );

            request.headers = [...newGlobalHeaders, ...filteredHeaders];
            lastSyncedGlobalHeaders.value = newGlobalHeaders;
        }

        // The last authorization that was not "none", offered again to routes that need one.
        let lastUsedAuthorization: AuthorizationContract | null = null;

        function getAuthorizationForRoute(route: RouteDefinition): AuthorizationContract {
            const previous = activeRequest.value?.authorization;

            if (previous && previous.type !== AuthorizationType.None) {
                lastUsedAuthorization = previous;
            }

            const authorization =
                activeRequest.value?.authorization ?? getAuthorizationForNewRequest();

            const canPreselect =
                route.metadata?.auth === 'required' &&
                authorization.type === AuthorizationType.None &&
                lastUsedAuthorization !== null &&
                (environmentVariablesStore.isCurrentHost ||
                    !HOST_ONLY_AUTHORIZATION_TYPES.includes(lastUsedAuthorization.type));

            return canPreselect && lastUsedAuthorization
                ? (JSON.parse(
                      JSON.stringify(lastUsedAuthorization),
                  ) as AuthorizationContract)
                : authorization;
        }

        function createPendingRequest(
            route: RouteDefinition,
            availableRoutesForEndpoint: RouteDefinition[],
        ): PendingRequest {
            const request: PendingRequest = {
                method: route.method,
                endpoint: route.endpoint,
                headers: activeRequest.value?.headers
                    ? cloneParameters(activeRequest.value.headers)
                    : [],
                body: {},
                payloadType: getDefaultPayload(route),
                schema: route.schema,
                queryParameters: [],
                authorization: getAuthorizationForRoute(route),
                supportedRoutes: availableRoutesForEndpoint,
                routeDefinition: route,
                isProcessing: false,
                wasExecuted: false,
                durationInMs: 0,
                transactionMode: activeRequest.value?.transactionMode ?? false,
                signUrl: activeRequest.value?.signUrl ?? false,
                timeTravel: activeRequest.value?.timeTravel ?? '',
                options: activeRequest.value?.options
                    ? { ...activeRequest.value.options }
                    : undefined,
                sandbox: [...(activeRequest.value?.sandbox ?? [])],
            };

            syncGlobalHeadersForRequest(request);

            return request;
        }

        /*
         * Actions.
         */

        /**
         * Opens a tab for the specified route.
         * A tab for the same route that has not sent a request yet is activated instead.
         */
        function openTab(
            route: RouteDefinition,
            availableRoutesForEndpoint: RouteDefinition[],
        ) {
            const unusedTab = tabs.value.find(
                tab =>
                    !tab.request.wasExecuted &&
                    tab.method.toUpperCase() === route.method.toUpperCase() &&
                    tab.request.endpoint === route.endpoint,
            );

            if (unusedTab) {
                activeTabId.value = unusedTab.id;

                return;
            }

            const id = uuidv4();
            const newTab: Tab = {
                id: id,
                title: defaultRequestName(route.shortEndpoint || route.endpoint),
                method: route.method,
                request: createPendingRequest(route, availableRoutesForEndpoint),
                response: null,
            };

            tabs.value.push(newTab);
            activeTabId.value = id;
        }

        /**
         * Closes a tab by its ID.
         */
        function closeTab(id: string) {
            const index = tabs.value.findIndex(tab => tab.id === id);

            if (index === -1) {
                return;
            }

            tabs.value.splice(index, 1);

            if (activeTabId.value === id) {
                if (tabs.value.length > 0) {
                    const nextIndex = Math.min(index, tabs.value.length - 1);
                    activeTabId.value = tabs.value[nextIndex].id;
                } else {
                    activeTabId.value = null;
                }
            }
        }

        /**
         * Closes every unpinned tab except the given one, and activates it.
         */
        function closeOtherTabs(id: string) {
            if (!tabs.value.some(tab => tab.id === id)) {
                return;
            }

            tabs.value = tabs.value.filter(tab => tab.id === id || tab.pinned);
            activeTabId.value = id;
        }

        /**
         * Closes the unpinned tabs on the left of the given one.
         * The given tab is activated when the active tab was closed.
         */
        function closeTabsToLeft(id: string) {
            const index = tabs.value.findIndex(tab => tab.id === id);

            if (index === -1) {
                return;
            }

            tabs.value = tabs.value.filter((tab, i) => i >= index || tab.pinned);

            if (!tabs.value.some(tab => tab.id === activeTabId.value)) {
                activeTabId.value = id;
            }
        }

        /**
         * Closes the unpinned tabs on the right of the given one.
         * The given tab is activated when the active tab was closed.
         */
        function closeTabsToRight(id: string) {
            const index = tabs.value.findIndex(tab => tab.id === id);

            if (index === -1) {
                return;
            }

            tabs.value = tabs.value.filter((tab, i) => i <= index || tab.pinned);

            if (!tabs.value.some(tab => tab.id === activeTabId.value)) {
                activeTabId.value = id;
            }
        }

        /**
         * Sets a custom title for a tab. A blank name restores the route title.
         */
        function renameTab(id: string, name: string) {
            const tab = tabs.value.find(tab => tab.id === id);

            if (tab) {
                tab.customTitle = name.trim() || undefined;
            }
        }

        /**
         * Pins or unpins a tab. Pinned tabs always sit at the start of the list.
         */
        function togglePinTab(id: string) {
            const tab = tabs.value.find(tab => tab.id === id);

            if (!tab) {
                return;
            }

            tab.pinned = !tab.pinned;
            tabs.value = [
                ...tabs.value.filter(item => item.pinned),
                ...tabs.value.filter(item => !item.pinned),
            ];
        }

        /**
         * Activates a tab by its ID.
         */
        function setActiveTab(id: string) {
            if (tabs.value.some(tab => tab.id === id)) {
                activeTabId.value = id;
            }
        }

        /**
         * Reorders tabs by moving a tab from one index to another.
         */
        function moveTab(fromIndex: number, toIndex: number) {
            if (
                fromIndex < 0 ||
                fromIndex >= tabs.value.length ||
                toIndex < 0 ||
                toIndex >= tabs.value.length
            ) {
                return;
            }

            const element = tabs.value.splice(fromIndex, 1)[0];
            tabs.value.splice(toIndex, 0, element);
        }

        /**
         * Updates the response log for the active tab.
         */
        function updateActiveTabResponse(log: RequestLog) {
            if (activeTab.value) {
                activeTab.value.response = log;
            }
        }

        /*
         * Request Building Actions (work on active tab).
         */

        function updateRequestMethod(method: string) {
            if (!activeRequest.value) {
                return;
            }

            const normalizedMethod = method.toUpperCase();

            if (normalizedMethod === activeRequest.value.method) {
                return;
            }

            activeRequest.value.method = normalizedMethod;

            const targetRoute = activeRequest.value.supportedRoutes.find(
                (route: RouteDefinition) =>
                    route.method.toUpperCase() === normalizedMethod,
            );

            if (!targetRoute) {
                activeRequest.value.payloadType = RequestBodyTypeEnum.EMPTY;
                activeRequest.value.schema = {
                    shape: {},
                    extractionErrors: null,
                };

                return;
            }

            activeRequest.value.payloadType = getDefaultPayloadTypeForRoute(targetRoute);
            activeRequest.value.schema = targetRoute.schema;
        }

        function updateRequestEndpoint(endpoint: string) {
            if (activeRequest.value) {
                activeRequest.value.endpoint = endpoint;
            }
        }

        function updateRequestHeaders(headers: ParameterContract[]) {
            if (activeRequest.value) {
                activeRequest.value.headers = headers;
            }
        }

        function updateRequestBody(body: PendingRequest['body']) {
            if (activeRequest.value) {
                activeRequest.value.body = body;
            }
        }

        function updateQueryParameters(parameters: ParameterContract[]) {
            if (activeRequest.value) {
                activeRequest.value.queryParameters = parameters;
            }
        }

        function updateAuthorization(authorization: AuthorizationContract) {
            if (activeRequest.value) {
                activeRequest.value.authorization = authorization;
            }
        }

        function updateTransactionMode(transactionMode: boolean) {
            if (activeRequest.value) {
                activeRequest.value.transactionMode = transactionMode;
            }
        }

        function updateOptions(options: RequestOptions) {
            if (activeRequest.value) {
                activeRequest.value.options = {
                    ...activeRequest.value.options,
                    ...options,
                };
            }
        }

        function updateSignUrl(signUrl: boolean) {
            if (activeRequest.value) {
                activeRequest.value.signUrl = signUrl;
            }
        }

        function updateTimeTravel(timeTravel: string) {
            if (activeRequest.value) {
                activeRequest.value.timeTravel = timeTravel;
            }
        }

        function updateSandbox(sandbox: string[]) {
            if (activeRequest.value) {
                activeRequest.value.sandbox = sandbox;
            }
        }

        const resetRequest = () => {
            if (activeTabId.value) {
                closeTab(activeTabId.value);
            }
        };

        /**
         * Gives open tabs the schema the backend serves now.
         * A restored tab would otherwise keep the schema saved when it was opened.
         */
        const refreshSchemas = () => {
            if (!routesStore.routes) {
                return;
            }

            for (const tab of tabs.value) {
                const request = tab.request;

                const supportedRoutes = findRoutesByEndpoint(
                    routesStore.routes,
                    request.routeDefinition.endpoint,
                );

                const route = supportedRoutes.find(
                    (supported: RouteDefinition) =>
                        supported.method.toUpperCase() === request.method.toUpperCase(),
                );

                if (!route) {
                    continue;
                }

                request.schema = route.schema;
                request.routeDefinition = route;
                request.supportedRoutes = supportedRoutes;
            }
        };

        watch(() => routesStore.routes, refreshSchemas, { immediate: true });

        /**
         * Drops restored tabs that an older version saved in a shape this version cannot read.
         */
        const discardUnusableTabs = () => {
            const restored: unknown = tabs.value;

            tabs.value = Array.isArray(restored) ? restored.filter(isUsableTab) : [];

            if (!tabs.value.some(tab => tab.id === activeTabId.value)) {
                activeTabId.value = tabs.value[0]?.id ?? null;
            }
        };

        /**
         * Opens a new tab holding the request and response of a history log.
         */
        const restoreFromHistory = (historicalRequest: RequestLog) => {
            const { request } = historicalRequest;
            const method = request.method.toUpperCase();
            const supportedRoutes = findRoutesByEndpoint(
                routesStore.routes,
                request.endpoint,
            );
            const route =
                supportedRoutes.find(
                    (supported: RouteDefinition) =>
                        supported.method.toUpperCase() === method,
                ) ?? request.routeDefinition;
            const pendingRequest = createPendingRequest(
                route,
                supportedRoutes.length ? supportedRoutes : [route],
            );

            const id = uuidv4();
            const newTab: Tab = {
                id: id,
                title: defaultRequestName(route.shortEndpoint || route.endpoint),
                method: method,
                request: {
                    ...pendingRequest,
                    method: method,
                    endpoint: request.endpoint,
                    headers: cloneParameters(request.headers),
                    queryParameters: cloneParameters(request.queryParameters),
                    payloadType: request.payloadType,
                    body: restoreResponseBody(
                        pendingRequest.body,
                        method,
                        request.payloadType,
                        request.body,
                    ),
                    authorization: { ...request.authorization },
                    wasExecuted: true,
                },
                response: historicalRequest,
            };

            tabs.value.push(newTab);
            activeTabId.value = id;
        };

        /**
         * Builds the pending request that a request file describes.
         */
        const buildRequestFromFile = (file: StoredWorkspaceRequest['request']) => {
            const restored = fromRequestFile(file);

            // The route name reconnects the file to its schema even when the URL changed.
            const namedRoute = findRouteByName(
                routesStore.routes,
                file.route,
                restored.method,
            );
            const supportedRoutes = findRoutesByEndpoint(
                routesStore.routes,
                namedRoute?.endpoint ?? file.endpoint,
            );
            const route = namedRoute ??
                supportedRoutes.find(
                    (supported: RouteDefinition) =>
                        supported.method.toUpperCase() === restored.method,
                ) ?? {
                    endpoint: file.endpoint,
                    method: restored.method,
                    schema: { shape: {}, extractionErrors: null },
                    shortEndpoint: file.endpoint,
                };

            const pendingRequest = createPendingRequest(
                route,
                supportedRoutes.length ? supportedRoutes : [route],
            );

            const request: PendingRequest = {
                ...pendingRequest,
                method: restored.method,
                endpoint: restored.endpoint,
                headers: restored.headers,
                queryParameters: restored.queryParameters,
                payloadType: restored.payloadType,
                body: restoreResponseBody(
                    pendingRequest.body,
                    restored.method,
                    restored.payloadType,
                    restored.body,
                ),
                authorization: restored.authorization,
            };

            return {
                request: request,
                method: restored.method,
                title: defaultRequestName(route.shortEndpoint || route.endpoint),
            };
        };

        /**
         * Opens a tab for a request file of the workspace.
         * The tab already open for the same file is activated instead.
         */
        const openSavedRequest = ({ request: file, hash }: StoredWorkspaceRequest) => {
            const openTab = tabs.value.find(tab => tab.workspace?.id === file.id);

            if (openTab) {
                activeTabId.value = openTab.id;

                return;
            }

            const { request, method, title } = buildRequestFromFile(file);

            const id = uuidv4();

            tabs.value.push({
                id: id,
                title: title,
                method: method,
                request: request,
                response: null,
                workspace: {
                    id: file.id,
                    name: file.name,
                    hash: hash,
                    saved: serializeRequestFile(toRequestFile(request, file.name)),
                },
            });
            activeTabId.value = id;
        };

        /**
         * Replaces the content of the tab of a request file with the file as it is on disk.
         * A file with no open tab is left alone, and the active tab does not change.
         */
        const reloadSavedRequest = (stored: StoredWorkspaceRequest) => {
            const { request: file, hash } = stored;
            const openTab = tabs.value.find(tab => tab.workspace?.id === file.id);

            if (!openTab) {
                return;
            }

            const { request, method } = buildRequestFromFile(file);

            openTab.request = request;
            openTab.method = method;
            openTab.workspace = {
                id: file.id,
                name: file.name,
                hash: hash,
                saved: serializeRequestFile(toRequestFile(request, file.name)),
            };
        };

        const restoreFromSharedPayload = (payload: ShareableLinkPayload) => {
            const newRequest = createRequestFromShareableLinkPayload(payload);

            const id = uuidv4();
            const newTab: Tab = {
                id: id,
                title: payload.endpoint,
                method: payload.method,
                request: newRequest,
                response:
                    newRequest.wasExecuted && payload.response
                        ? {
                              durationInMs: payload.response.durationInMs,
                              isProcessing: false,
                              request: {
                                  ...newRequest,
                                  headers: cloneParameters(newRequest.headers),
                                  queryParameters: cloneParameters(
                                      newRequest.queryParameters,
                                  ),
                                  body: newRequest.body
                                      ? (newRequest.body[newRequest.method]?.[
                                            newRequest.payloadType
                                        ] ?? null)
                                      : null,
                              },
                              response: payload.response,
                              importedFromShare: true,
                          }
                        : null,
            };

            tabs.value.push(newTab);
            activeTabId.value = id;
        };

        const syncGlobalHeadersWhenApplicable = () => {
            if (activeApplication.value === configStore.activeApplication) {
                return;
            }

            useCurrentApplicationGlobalHeaders();

            // Update the active application for the next time.
            // It will be preserved because we persist the store state.
            activeApplication.value = configStore.activeApplication;
        };

        /**
         * Builds complete request URL with query parameters.
         */
        const getRequestUrl = (request: PendingRequest): string => {
            return buildRequestUrl(
                environmentVariablesStore.baseUrl,
                environmentVariablesStore.resolve(request.endpoint),
                request.queryParameters.filter(
                    (parameter: ParameterContract) => parameter.enabled,
                ),
                environmentVariablesStore.resolve,
            );
        };

        return {
            // State
            tabs: tabs,
            activeTabId: activeTabId,
            activeApplication: activeApplication,
            lastSyncedGlobalHeaders: lastSyncedGlobalHeaders,

            pendingRequestData: pendingRequestData,

            // Computed
            activeTab: activeTab,
            activeRequest: activeRequest,
            activeResponse: activeResponse,
            hasActiveRequest: hasActiveRequest,

            // Actions
            openTab: openTab,
            closeTab: closeTab,
            closeOtherTabs: closeOtherTabs,
            closeTabsToLeft: closeTabsToLeft,
            closeTabsToRight: closeTabsToRight,
            renameTab: renameTab,
            togglePinTab: togglePinTab,
            setActiveTab: setActiveTab,
            moveTab: moveTab,
            updateActiveTabResponse: updateActiveTabResponse,
            updateRequestMethod: updateRequestMethod,
            updateRequestEndpoint: updateRequestEndpoint,
            updateRequestHeaders: updateRequestHeaders,
            updateRequestBody: updateRequestBody,
            updateQueryParameters: updateQueryParameters,
            updateAuthorization: updateAuthorization,
            updateTransactionMode: updateTransactionMode,
            updateOptions: updateOptions,
            updateSignUrl: updateSignUrl,
            updateTimeTravel: updateTimeTravel,
            updateSandbox: updateSandbox,
            resetRequest: resetRequest,
            restoreFromHistory: restoreFromHistory,
            openSavedRequest: openSavedRequest,
            reloadSavedRequest: reloadSavedRequest,
            restoreFromSharedPayload: restoreFromSharedPayload,
            syncGlobalHeadersWhenApplicable: syncGlobalHeadersWhenApplicable,
            discardUnusableTabs: discardUnusableTabs,
            getRequestUrl: getRequestUrl,
        };
    },
    {
        persist: {
            serializer: formDataSerializer,
            pick: ['tabs', 'activeTabId', 'activeApplication', 'lastSyncedGlobalHeaders'],
            afterHydrate: context => {
                context.store.discardUnusableTabs();
                context.store.syncGlobalHeadersWhenApplicable();
            },
        },
    },
);
