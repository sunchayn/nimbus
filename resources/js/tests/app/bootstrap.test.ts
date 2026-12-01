import axios from 'axios';
import { describe, expect, it } from 'vitest';

describe('bootstrap', () => {
    it('sends the client header on every axios call', async () => {
        // Act

        await import('@/app/bootstrap');

        // Assert

        expect(axios.defaults.headers.common['X-Nimbus-Client']).toBe('web');
    });
});
