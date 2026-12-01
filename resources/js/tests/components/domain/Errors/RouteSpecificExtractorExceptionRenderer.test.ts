import RouteSpecificExtractorExceptionRenderer from '@/components/domain/Errors/RouteSpecificExtractorExceptionRenderer.vue';
import type { RouteExtractorException } from '@/interfaces/routes';
import { flushPromises, mount } from '@vue/test-utils';
import axios from 'axios';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

/*
 * Fixtures.
 */

const createError = (): RouteExtractorException => ({
    exception: { message: 'Extraction failed.' },
    routeContext: { uri: 'api/users', methods: ['GET'] },
    ignoreData: 'api/users|["GET"]',
});

const createWrapper = () =>
    mount(RouteSpecificExtractorExceptionRenderer, {
        props: { error: createError() },
    });

const findIgnoreButton = (wrapper: ReturnType<typeof createWrapper>) =>
    wrapper.findAll('button').find(button => button.text().includes('Ignore'))!;

describe('RouteSpecificExtractorExceptionRenderer', () => {
    const reload = vi.fn();

    beforeEach(() => {
        Object.defineProperty(window, 'Nimbus', {
            value: { basePath: '/nimbus' },
            writable: true,
            configurable: true,
        });

        vi.stubGlobal('location', { ...window.location, reload: reload });
    });

    afterEach(() => {
        vi.unstubAllGlobals();
        vi.restoreAllMocks();
    });

    it('posts the ignore data and reloads the page', async () => {
        // Arrange

        const post = vi.spyOn(axios, 'post').mockResolvedValue({ status: 204 });
        const wrapper = createWrapper();

        // Act

        await findIgnoreButton(wrapper).trigger('click');
        await flushPromises();

        // Assert

        expect(post).toHaveBeenCalledWith('/nimbus/api/routes/ignore', {
            ignore: 'api/users|["GET"]',
        });
        expect(reload).toHaveBeenCalledTimes(1);
    });

    it('keeps the page and allows another try when the call fails', async () => {
        // Arrange

        vi.spyOn(axios, 'post').mockRejectedValue(new Error('Forbidden'));
        vi.spyOn(console, 'error').mockImplementation(() => undefined);
        const wrapper = createWrapper();

        // Act

        await findIgnoreButton(wrapper).trigger('click');
        await flushPromises();

        // Assert

        expect(reload).not.toHaveBeenCalled();
        expect(findIgnoreButton(wrapper).attributes('disabled')).toBeUndefined();
    });
});
