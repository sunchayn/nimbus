import { AuthorizationType } from '@/interfaces/generated';
import type { PendingRequest, Response } from '@/interfaces/http';
import { RequestBodyTypeEnum, STATUS } from '@/interfaces/http';
import { ParameterType } from '@/interfaces/ui';
import {
    SHAREABLE_LINK_VERSION,
    buildShareableUrl,
    encodeShareablePayload,
} from '@/utils/shareableLinks';
import { inflate } from 'pako';
import { beforeEach, describe, expect, it } from 'vitest';

const decodePayload = (encoded: string) => {
    const binary = atob(encoded.replace(/-/g, '+').replace(/_/g, '/'));
    const bytes = Uint8Array.from(binary, character => character.charCodeAt(0));

    return JSON.parse(inflate(bytes, { toText: true }) as string);
};

const createRequestWithBodies = (payloadType: RequestBodyTypeEnum): PendingRequest => ({
    method: 'POST',
    endpoint: '/api/users',
    headers: [],
    queryParameters: [],
    body: {
        POST: {
            [RequestBodyTypeEnum.JSON]: 'json',
            [RequestBodyTypeEnum.PLAIN_TEXT]: 'text',
        },
        PUT: { [RequestBodyTypeEnum.JSON]: 'other method' },
    },
    payloadType: payloadType,
    schema: { shape: {}, extractionErrors: null },
    authorization: { type: AuthorizationType.None },
    supportedRoutes: [],
    routeDefinition: {
        endpoint: '/api/users',
        method: 'POST',
        schema: { shape: {}, extractionErrors: null },
        shortEndpoint: '/users',
    },
});

describe('shareableLinks', () => {
    describe('encodeShareablePayload', () => {
        it('encodes a pending request into a URL-safe string', () => {
            // Arrange

            const pendingRequest: PendingRequest = {
                method: 'POST',
                endpoint: '/api/users',
                headers: [
                    {
                        key: 'Content-Type',
                        value: 'application/json',
                        type: ParameterType.Text,
                        enabled: true,
                    },
                ],
                queryParameters: [
                    {
                        key: 'page',
                        value: '1',
                        type: ParameterType.Text,
                        enabled: true,
                    },
                ],
                body: {},
                payloadType: RequestBodyTypeEnum.JSON,
                schema: { shape: {}, extractionErrors: null },
                authorization: { type: AuthorizationType.None },
                supportedRoutes: [],
                routeDefinition: {
                    endpoint: '/api/users',
                    method: 'POST',
                    schema: { shape: {}, extractionErrors: null },
                    shortEndpoint: '/users',
                },
            };

            // Act

            const encoded = encodeShareablePayload(pendingRequest, val => String(val));

            // Assert

            expect(encoded).toBeDefined();
            expect(typeof encoded).toBe('string');
            expect(encoded.length).toBeGreaterThan(0);
            // Should be URL-safe (no +, /, or = characters)
            expect(encoded).not.toMatch(/[+/=]/);
        });

        it('encodes request with response data', () => {
            // Arrange

            const pendingRequest: PendingRequest = {
                method: 'GET',
                endpoint: '/api/health',
                headers: [],
                queryParameters: [],
                body: {},
                payloadType: RequestBodyTypeEnum.EMPTY,
                schema: { shape: {}, extractionErrors: null },
                authorization: { type: AuthorizationType.None },
                supportedRoutes: [],
                routeDefinition: {
                    endpoint: '/api/health',
                    method: 'GET',
                    schema: { shape: {}, extractionErrors: null },
                    shortEndpoint: '/health',
                    metadata: {
                        isMissingImplementation: false,
                        isUndocumented: false,
                    },
                },
            };

            const response: Response = {
                status: STATUS.SUCCESS,
                statusCode: 200,
                statusText: 'OK',
                body: '{"status": "healthy"}',
                sizeInBytes: 21,
                headers: [{ key: 'Content-Type', value: 'application/json' }],
                cookies: [],
                timestamp: 1234567890,
            };

            // Act

            const encoded = encodeShareablePayload(
                pendingRequest,
                val => String(val),
                response,
            );

            // Assert

            expect(encoded).toBeDefined();
            expect(encoded.length).toBeGreaterThan(0);
        });
    });

    describe('encodeShareablePayload version', () => {
        it('writes the format version into the payload', () => {
            // Arrange

            const request = createRequestWithBodies(RequestBodyTypeEnum.JSON);

            // Act

            const payload = decodePayload(
                encodeShareablePayload(request, value => String(value)),
            );

            // Assert

            expect(SHAREABLE_LINK_VERSION).toBe(1);
            expect(payload.version).toBe(SHAREABLE_LINK_VERSION);
        });
    });

    describe('encodeShareablePayload body', () => {
        it('keeps only the resolved body of the selected method and type', () => {
            // Arrange

            const request = createRequestWithBodies(RequestBodyTypeEnum.JSON);

            // Act

            const encoded = encodeShareablePayload(request, value => `resolved ${value}`);

            // Assert

            expect(decodePayload(encoded).body).toEqual({
                POST: { [RequestBodyTypeEnum.JSON]: 'resolved json' },
            });
        });

        it('shares no body when the selected type has none', () => {
            // Arrange

            const request = createRequestWithBodies(RequestBodyTypeEnum.EMPTY);

            // Act

            const encoded = encodeShareablePayload(request, value => String(value));

            // Assert

            expect(decodePayload(encoded).body).toEqual({});
        });
    });

    describe('encodeShareablePayload request log', () => {
        const response: Response = {
            status: STATUS.SUCCESS,
            statusCode: 200,
            statusText: 'OK',
            body: '{}',
            sizeInBytes: 2,
            headers: [],
            cookies: [],
            timestamp: 1,
        };

        const encodeWithLog = (sentBody: string | FormData) => {
            const request = createRequestWithBodies(RequestBodyTypeEnum.JSON);
            const log = {
                durationInMs: 5,
                isProcessing: false,
                request: { ...request, body: sentBody },
                response: response,
            };

            return decodePayload(encodeShareablePayload(request, String, response, log));
        };

        it('leaves out the body and response the payload already holds', () => {
            // Act

            const payload = encodeWithLog('json');

            // Assert

            expect(payload.requestLog.request).not.toHaveProperty('body');
            expect(payload.requestLog).not.toHaveProperty('response');
        });

        it('keeps the sent body when it differs from the shared one', () => {
            // Act

            const payload = encodeWithLog('sent before the edit');

            // Assert

            expect(payload.requestLog.request.body).toBe('sent before the edit');
        });

        it('keeps form data fields and file names', () => {
            // Arrange

            const formData = new FormData();
            formData.append('name', 'nimbus');
            formData.append('avatar', new File(['content'], 'me.png'));

            // Act

            const payload = encodeWithLog(formData);

            // Assert

            expect(payload.requestLog.request.body).toEqual({
                __formData: [
                    ['name', 'nimbus'],
                    ['avatar', { file: 'me.png' }],
                ],
            });
        });
    });

    describe('buildShareableUrl', () => {
        beforeEach(() => {
            // Mock window.location for tests
            Object.defineProperty(globalThis, 'window', {
                value: {
                    location: {
                        origin: 'http://localhost:3000',
                    },
                },
                writable: true,
                configurable: true,
            });
        });

        it('builds a complete URL with share parameter', () => {
            // Arrange

            const basePath = '/nimbus';
            const encodedPayload = 'encodedPayloadString';

            // Act

            const url = buildShareableUrl(basePath, encodedPayload);

            // Assert

            expect(url).toBe('http://localhost:3000/nimbus?share=encodedPayloadString');
        });

        it('handles base path without leading slash', () => {
            // Arrange

            const basePath = 'nimbus';
            const encodedPayload = 'test123';

            // Act

            const url = buildShareableUrl(basePath, encodedPayload);

            // Assert

            expect(url).toBe('http://localhost:3000/nimbus?share=test123');
        });
    });
});
