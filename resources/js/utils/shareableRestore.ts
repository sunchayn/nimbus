import type { AuthorizationContract } from '@/interfaces';
import type { RequestLog } from '@/interfaces/history/logs';
import type { Request, RequestBodyTypeEnum } from '@/interfaces/http';
import type { RouteDefinition } from '@/interfaces/routes/routes';
import type { ShareableLinkPayload } from '@/interfaces/share';
import type { ParameterContract } from '@/interfaces/ui';
import { ParameterType } from '@/interfaces/ui';
import { reviveFormData } from '@/utils/stores/formDataSerializer';

/**
 * Maps header objects to ParameterContract format.
 */
export const mapHeadersToParameterContract = (
    headers: Array<{ key: string; value: string | number | boolean | null }>,
): ParameterContract[] => {
    return headers.map(header => ({
        key: header.key,
        value: String(header.value ?? ''),
        type: ParameterType.Text,
        enabled: true,
    }));
};

/**
 * Maps query parameter objects to ParameterContract format.
 */
export const mapQueryParametersToParameterContract = (
    queryParameters: Array<{ key: string; value: string; type?: string }>,
): ParameterContract[] => {
    return queryParameters.map(param => ({
        key: param.key,
        value: param.value,
        type: param.type === 'file' ? ParameterType.File : ParameterType.Text,
        enabled: true,
    }));
};

/**
 * Builds a route definition from payload data.
 */
export const buildRouteDefinition = (payload: ShareableLinkPayload): RouteDefinition => {
    return {
        endpoint: payload.endpoint,
        method: payload.method,
        schema: { shape: {}, extractionErrors: null },
        shortEndpoint: payload.endpoint,
    };
};

/**
 * Rebuilds the FormData values of a payload.
 * A body that is not text or FormData, as older links hold, becomes null.
 */
export const reviveSharedPayload = (
    payload: ShareableLinkPayload,
): ShareableLinkPayload => {
    const revived: ShareableLinkPayload = JSON.parse(
        JSON.stringify(payload),
        (_key, value) => reviveFormData(value),
    );

    // The backend turns an empty object into an array, which loses keys when saved.
    if (Array.isArray(revived.body)) {
        revived.body = {};
    }

    Object.values(revived.body).forEach(contents => {
        Object.entries(contents ?? {}).forEach(([type, content]) => {
            if (typeof content !== 'string' && !(content instanceof FormData)) {
                contents![type] = null;
            }
        });
    });

    return revived;
};

/**
 * Builds a Request object from the shared payload.
 */
export const buildRequestFromPayload = (payload: ShareableLinkPayload): Request => {
    return {
        method: payload.method,
        endpoint: payload.endpoint,
        headers: mapHeadersToParameterContract(payload.headers),
        body: payload.body[payload.method]?.[payload.payloadType] ?? null,
        queryParameters: mapQueryParametersToParameterContract(payload.queryParameters),
        payloadType: payload.payloadType as RequestBodyTypeEnum,
        authorization: payload.authorization as AuthorizationContract,
        routeDefinition: buildRouteDefinition(payload),
    };
};

/**
 * Creates a synthesized RequestLog from payload data.
 */
export const createSynthesizedLog = (payload: ShareableLinkPayload): RequestLog => {
    if (!payload.response) {
        throw new Error('Cannot create synthesized log without response data');
    }

    return {
        durationInMs: payload.response.durationInMs,
        isProcessing: false,
        request: buildRequestFromPayload(payload),
        response: payload.response,
        importedFromShare: true,
    };
};

/**
 * Builds the history log of a payload, or null when the request was never sent.
 */
export const buildHistoryLog = (payload: ShareableLinkPayload): RequestLog | null => {
    const log = payload.requestLog;

    if (!log) {
        return payload.response ? createSynthesizedLog(payload) : null;
    }

    const { method, payloadType, body } = log.request;

    return {
        ...log,
        request: {
            ...log.request,
            body:
                body === undefined ? (payload.body[method]?.[payloadType] ?? null) : body,
        },
        response: log.response ?? payload.response,
        importedFromShare: true,
    };
};
