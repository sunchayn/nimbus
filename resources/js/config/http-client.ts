/**
 * HTTP client configuration
 *
 * This configuration defines core settings for HTTP client behavior.
 */
export const httpClientConfig = {
    /**
     * Request timeout in milliseconds (30 seconds).
     *
     * Maximum time to wait for a response before considering the request failed.
     * Prevents hanging requests and provides user feedback for slow endpoints.
     */
    TIMEOUT: 30000,

    /**
     * Minimum delay in milliseconds (200ms).
     *
     * Artificial delay added to simulate realistic response times to have better UX.
     * Developers would know a new request happened.
     */
    MINIMUM_DELAY: 200,

    /**
     * Name of the header that tells the Nimbus API the call comes from the web client.
     *
     * A page on another origin cannot add it to a form post, so the backend refuses such calls.
     */
    CLIENT_HEADER: 'X-Nimbus-Client',

    /**
     * Value of the client header for the web client.
     */
    CLIENT_HEADER_VALUE: 'web',
} satisfies HttpClientConfig;

export interface HttpClientConfig {
    TIMEOUT: number;
    MINIMUM_DELAY: number;
    CLIENT_HEADER: string;
    CLIENT_HEADER_VALUE: string;
}
