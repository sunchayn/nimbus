import { useAppToast } from '@/components/base/toast';
import type { AuthorizationContract } from '@/interfaces/auth/authorization';
import type { AuthorizationType } from '@/interfaces/generated';
import type { RequestLog } from '@/interfaces/history/logs';
import type { PendingRequest, RequestBodyTypeEnum } from '@/interfaces/http';
import type { ShareableLinkPayload, SharedState } from '@/interfaces/share';
import { ParameterType } from '@/interfaces/ui';
import type { Tab } from '@/interfaces/ui/tabs';
import { useSharedStateStore } from '@/stores/core/useSharedStateStore';
import { useRequestsHistoryStore } from '@/stores/request/useRequestsHistoryStore';
import { useTabsStore } from '@/stores/request/useTabsStore';
import { useRoutesStore } from '@/stores/routes/useRoutesStore';
import { cloneParameters } from '@/utils/request/pendingRequestBuilders';
import { createSynthesizedLog, reviveSharedPayload } from '@/utils/shareableRestore';
import { whenever } from '@vueuse/core';
import { onMounted } from 'vue';

export interface UseSharedStateRestorationResult {
    restoreSharedState: () => void;
}

/**
 * Composable for handling shared link state restoration.
 *
 * Initializes and restores request/response state from shareable links.
 */
export const useSharedStateRestoration = (): UseSharedStateRestorationResult => {
    /*
     * Dependencies.
     */

    const toast = useAppToast();
    const sharedStateStore = useSharedStateStore();
    const tabsStore = useTabsStore();
    const historyStore = useRequestsHistoryStore();
    const routesStore = useRoutesStore();

    /*
     * Helpers.
     */

    /**
     * Shows a notification about the restoration result.
     */
    const showRestorationNotification = (sharedState: SharedState): void => {
        if (sharedState.error) {
            toast.error('Failed to Restore Shareable Link', {
                description: sharedState.error,
                duration: 8000,
            });
        } else if (!sharedState.routeExists) {
            toast.warning('Route Not Found', {
                description:
                    'The shared route does not exist in any application. Request details are still displayed.',
                duration: 6000,
            });
        } else {
            toast.success('Shared Request Restored', {
                description:
                    'Request and response have been imported from the shareable link.',
            });
        }
    };

    /**
     * Clears the 'share' parameter from the URL.
     */
    const clearShareUrlParameter = (): void => {
        const url = new URL(window.location.href);
        url.searchParams.delete('share');
        window.history.replaceState({}, '', url.toString());
    };

    /**
     * Adds the shared response to history.
     */
    const addSharedResponseToHistory = (
        payload: ShareableLinkPayload,
        historyStore: ReturnType<typeof useRequestsHistoryStore>,
    ): void => {
        if (payload.requestLog) {
            const importedLog: RequestLog = {
                ...payload.requestLog,
                importedFromShare: true,
            };
            historyStore.addLog(importedLog);
        } else if (payload.response) {
            const synthesizedLog = createSynthesizedLog(payload);
            historyStore.addLog(synthesizedLog);
        }
    };

    /*
     * Actions.
     */

    const restoreSharedState = () => {
        const sharedState = window.Nimbus?.sharedState as SharedState | null | undefined;

        if (!sharedState) {
            return;
        }

        sharedStateStore.sharedState = sharedState;
        sharedStateStore.isRestoredFromShare = true;

        if (sharedState.error) {
            showRestorationNotification(sharedState);
            clearShareUrlParameter();

            return;
        }

        if (!sharedState.payload) {
            return;
        }

        const payload = reviveSharedPayload(sharedState.payload);

        tabsStore.openImportedTab(createTabFromShareableLinkPayload(payload));

        addSharedResponseToHistory(payload, historyStore);

        showRestorationNotification(sharedState);

        clearShareUrlParameter();
    };

    /*
     * Lifecycle.
     */

    // The restored request is matched against the routes, so it waits for them to load.
    onMounted(() => {
        whenever(() => !routesStore.isLoading, restoreSharedState, {
            immediate: true,
            once: true,
        });
    });

    return {
        // Actions
        restoreSharedState: restoreSharedState,
    };
};

/*
 * Helpers.
 */

/**
 * Builds a pending request from a shared link payload.
 */
const createRequestFromShareableLinkPayload = (
    payload: ShareableLinkPayload,
): PendingRequest => {
    const wasExecuted =
        payload.response !== undefined && payload.response.durationInMs !== undefined;

    return {
        method: payload.method.toUpperCase(),
        endpoint: payload.endpoint,
        headers: payload.headers.map(
            (header: { key: string; value: string | number | boolean | null }) => ({
                key: header.key,
                value: String(header.value ?? ''),
                type: ParameterType.Text,
                enabled: true,
            }),
        ),
        body: payload.body,
        payloadType: payload.payloadType as RequestBodyTypeEnum,
        schema: {
            shape: {},
            extractionErrors: null,
        },
        queryParameters: payload.queryParameters.map(
            (param: { key: string; value: string; type?: 'text' | 'file' }) => ({
                key: param.key,
                value: param.value,
                type: param.type === 'file' ? ParameterType.File : ParameterType.Text,
                enabled: true,
            }),
        ),
        authorization: {
            type: payload.authorization.type as AuthorizationType,
            value: payload.authorization.value,
        } as AuthorizationContract,
        supportedRoutes: [],
        routeDefinition: {
            endpoint: payload.endpoint,
            method: payload.method.toUpperCase(),
            schema: {
                shape: {},
                extractionErrors: null,
            },
            shortEndpoint: payload.endpoint,
        },
        isProcessing: false,
        wasExecuted: wasExecuted,
        durationInMs: payload.response?.durationInMs ?? 0,
        transactionMode: false,
        sandbox: [],
    };
};

/**
 * Builds the tab of a shared link, with its response when the request was sent.
 */
const createTabFromShareableLinkPayload = (
    payload: ShareableLinkPayload,
): Omit<Tab, 'id'> => {
    const request = createRequestFromShareableLinkPayload(payload);

    return {
        title: payload.endpoint,
        method: payload.method,
        request: request,
        response:
            request.wasExecuted && payload.response
                ? {
                      durationInMs: payload.response.durationInMs,
                      isProcessing: false,
                      request: {
                          ...request,
                          headers: cloneParameters(request.headers),
                          queryParameters: cloneParameters(request.queryParameters),
                          body: request.body
                              ? (request.body[request.method]?.[request.payloadType] ??
                                null)
                              : null,
                      },
                      response: payload.response,
                      importedFromShare: true,
                  }
                : null,
    };
};
