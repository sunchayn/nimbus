/**
 * Utilities for encoding and decoding shareable link payloads.
 *
 * Uses pako (gzip/deflate) for compression to keep URLs within browser limits.
 */

import type { AuthorizationContract } from '@/interfaces';
import type { ResolverFn } from '@/interfaces/common/env-vars';
import type { RequestLog } from '@/interfaces/history/logs';
import type { PendingRequest, Response } from '@/interfaces/http';
import type { ShareableLinkPayload, SharedRequestLog } from '@/interfaces/share';
import { tagFormData } from '@/utils/stores/formDataSerializer';
import { deflate } from 'pako';

/**
 * The payload version that this build writes into new links.
 * The backend reads the same number in ShareableLinkProcessorService.
 */
export const SHAREABLE_LINK_VERSION = 1;

/**
 * Encodes a pending request and optional response into a URL-safe shareable string.
 *
 * The steps are as follows.
 * 1. Create a minimal payload with essential request/response data
 * 2. Serialize to JSON
 * 3. Compress using pako (deflate)
 * 4. Base64 encode with URL-safe characters
 */
export function encodeShareablePayload(
    pendingRequest: PendingRequest,
    resolver: ResolverFn,
    response?: Response,
    requestLog?: RequestLog,
    applicationKey?: string,
): string {
    const payload: ShareableLinkPayload = {
        version: SHAREABLE_LINK_VERSION,
        method: pendingRequest.method,
        endpoint: resolver(pendingRequest.endpoint),
        headers: pendingRequest.headers.map(header => ({
            key: header.key,
            value: resolver(header.value),
        })),
        queryParameters: pendingRequest.queryParameters.map(param => ({
            key: param.key,
            value: resolver(param.value),
            type: param.type,
        })),
        body: resolveSelectedBody(pendingRequest, resolver),
        payloadType: pendingRequest.payloadType,
        authorization: {
            type: pendingRequest.authorization.type,
            value: buildAuthorizationValue(pendingRequest.authorization.value, resolver),
        },
        applicationKey: applicationKey,
    };

    if (response) {
        payload.response = {
            ...response,
            durationInMs: requestLog?.durationInMs ?? 0,
        };
    }

    if (requestLog) {
        payload.requestLog = removeDuplicatedData(requestLog, payload, response);
    }

    const jsonString = JSON.stringify(payload, tagFormData);

    const compressed = deflate(jsonString);

    const base64 = btoa(String.fromCharCode.apply(null, Array.from(compressed)));

    return base64.replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
}

/**
 * Builds the complete shareable URL for the current request.
 */
export function buildShareableUrl(basePath: string, encodedPayload: string): string {
    const baseUrl = window.location.origin;
    const cleanBasePath = basePath.startsWith('/') ? basePath : `/${basePath}`;

    return `${baseUrl}${cleanBasePath}?share=${encodedPayload}`;
}

function buildAuthorizationValue(
    value: AuthorizationContract['value'],
    resolverFn: ResolverFn,
): AuthorizationContract['value'] {
    if (typeof value === 'object' && 'username' in value) {
        return {
            username: resolverFn(value.username),
            password: resolverFn(value.password),
        };
    }

    if (typeof value !== 'object') {
        return value;
    }

    return resolverFn(value);
}

/**
 * Leaves out the log body and response that the payload already holds.
 */
function removeDuplicatedData(
    log: RequestLog,
    payload: ShareableLinkPayload,
    response?: Response,
): SharedRequestLog {
    const { body, ...request } = log.request;
    const sharedBody = payload.body[request.method]?.[request.payloadType] ?? null;
    const isSameBody =
        JSON.stringify(body, tagFormData) === JSON.stringify(sharedBody, tagFormData);

    return {
        ...log,
        request: isSameBody ? request : log.request,
        response: log.response === response ? undefined : log.response,
    };
}

/**
 * Keeps only the body of the selected method and payload type, in its nested shape.
 */
function resolveSelectedBody(
    { body, method, payloadType }: PendingRequest,
    resolver: ResolverFn,
): ShareableLinkPayload['body'] {
    const content = body[method]?.[payloadType];

    if (content === undefined) {
        return {};
    }

    const isResolvable = content !== null && !(content instanceof FormData);

    return {
        [method]: { [payloadType]: isResolvable ? resolver(content) : content },
    };
}
