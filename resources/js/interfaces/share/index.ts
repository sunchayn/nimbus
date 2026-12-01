/**
 * Interfaces for shareable links feature
 */

import type { RequestLog } from '@/interfaces/history/logs';
import type { Request } from '@/interfaces/http/request';
import type { Response } from '@/interfaces/http/response';

/**
 * A request log as a link holds it.
 * The body and the response are left out when the payload already holds them.
 */
export type SharedRequestLog = Omit<RequestLog, 'request' | 'response'> & {
    request: Omit<Request, 'body'> & Partial<Pick<Request, 'body'>>;
    response?: Response;
};

/**
 * The payload structure stored in a shareable link.
 *
 * Contains the pending request state and optional response data
 * that will be restored when the link is accessed.
 */
export interface ShareableLinkPayload {
    /** The format version of the payload. A link without it is version 1. */
    version?: number;

    /** The HTTP method for the request */
    method: string;

    /** The API endpoint path */
    endpoint: string;

    /** Request headers */
    headers: Array<{
        key: string;
        value: string | number | boolean | null;
    }>;

    /** Query parameters */
    queryParameters: Array<{
        key: string;
        value: string;
        type?: 'text' | 'file';
    }>;

    /** The selected request body, nested under its method and payload type */
    body: Record<
        string,
        Record<string, FormData | string | null | undefined> | undefined
    >;

    /** The currently selected payload type */
    payloadType: string;

    /** Authorization configuration */
    authorization: {
        type: string;
        value?: string | number | { username: string; password: string };
    };

    /** The response data (if available) */
    response?: Response & { durationInMs: number };

    /** Request log for history restoration */
    requestLog?: SharedRequestLog;

    /** Application key this request was created in */
    applicationKey?: string;
}

/**
 * Shared state injected by the backend into window.Nimbus.
 *
 * Contains decoded payload and route existence metadata.
 */
export interface SharedState {
    /** The decoded shareable link payload, which is null when the link could not be read */
    payload: ShareableLinkPayload | null;

    /** Whether the route exists in any application */
    routeExists: boolean;

    /** Error message if decoding failed */
    error?: string;
}
