import type { PendingRequest, RelayProxyResponse, Response } from '@/interfaces/http';
import { convertPayloadToFormData } from '@/utils/http';
import {
    createRelayPayload,
    transformRelayResponse,
    type ResolveEnvironmentVariables,
} from '@/utils/request/relayRequest';
import { base64ToBlob, triggerDownload } from '@/utils/ui/download';
import type { AxiosError, AxiosResponse } from 'axios';
import axios from 'axios';

export interface RequestResult {
    response: Response;
    duration: number;
}

export interface SendRelayRequestOptions {
    request: PendingRequest;
    apiUrl: string;
    environment?: string;
    appBasePath: string;
    resolve: ResolveEnvironmentVariables;
    signal?: AbortSignal;
    /** Clears the rate limiter of the route before the request is handled. */
    resetLimiter?: boolean;
}

/**
 * Sends a request through the relay proxy.
 *
 * Resolves with null when the request was canceled through the signal.
 * Rejects with a plain object holding the message, and the status and body for HTTP errors.
 */
export const sendRelayRequest = (
    options: SendRelayRequestOptions,
): Promise<RequestResult | null> => {
    const { request, apiUrl, environment, appBasePath, resolve, signal, resetLimiter } =
        options;

    return new Promise<RequestResult | null>((resolveResult, reject) => {
        const url = appBasePath + '/api/relay';
        const payload = createRelayPayload(request, apiUrl, resolve, environment);
        const formData = convertPayloadToFormData(payload);

        const headers: Record<string, string> = {
            'Content-Type': 'multipart/form-data',
        };

        if (request.transactionMode) {
            headers['X-Nimbus-Transaction-Mode'] = '1';
        }

        const timeTravel = request.timeTravel?.trim();

        if (timeTravel) {
            headers['X-Nimbus-Time-Travel'] = timeTravel;
        }

        if (resetLimiter) {
            headers['X-Nimbus-Reset-Limiter'] = '1';
        }

        if (request.sandbox?.length) {
            headers['X-Nimbus-Sandbox'] = request.sandbox.join(',');
        }

        axios
            .post(url, formData, {
                headers: headers,
                // Prevent Axios from parsing JSON automatically as we are handling it manually.
                transformResponse: response => response,
                signal: signal,
            })
            .then((axiosResponse: AxiosResponse) => {
                const relayResponse = JSON.parse(
                    axiosResponse.data,
                ) as RelayProxyResponse;

                // Only fresh responses reach this point, so history rewinds never re-download.
                if (relayResponse.download) {
                    triggerDownload(
                        base64ToBlob(
                            relayResponse.download.content,
                            relayResponse.download.mimeType,
                        ),
                        relayResponse.download.filename,
                    );
                }

                resolveResult({
                    response: transformRelayResponse(relayResponse),
                    duration: relayResponse.duration,
                });
            })
            .catch((error: AxiosError) => {
                // Cancellation is not an error state.
                if (error.code === 'ERR_CANCELED') {
                    resolveResult(null);

                    return;
                }

                // HTTP error responses (4xx, 5xx) include status and body for debugging.
                if (error.response) {
                    let responseMessage = error.message;

                    try {
                        responseMessage =
                            JSON.parse(error.response.data as string).message ??
                            error.message;
                    } catch (e) {
                        console.error(e);
                    }

                    reject({
                        message: responseMessage,
                        status: error.response.status,
                        body: error.response.data,
                    });

                    return;
                }

                reject({ message: error.message });
            });
    });
};
