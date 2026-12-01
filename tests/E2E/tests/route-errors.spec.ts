import { expect, test } from '../core/fixtures';

test.describe('Route extraction error', () => {
    test('ignores the endpoint with a post that carries the client header', async ({
        page,
    }) => {
        // Arrange

        const ignoreCalls: { method: string; header: string | undefined; body: unknown }[] =
            [];

        await page.route('**/api/routes/ignore', async route => {
            const request = route.request();

            ignoreCalls.push({
                method: request.method(),
                header: request.headers()['x-nimbus-client'],
                body: request.postDataJSON(),
            });

            await route.fulfill({ status: 204 });
        });

        await page.route('**/api/routes', route =>
            route.fulfill({
                status: 500,
                json: {
                    routeExtractorException: {
                        exception: { message: 'Simulated route extraction error.' },
                        routeContext: {
                            uri: 'api/users/{user}',
                            methods: ['GET', 'HEAD'],
                            controllerClass: 'App\\Http\\Controllers\\UserController',
                            controllerMethod: 'show',
                        },
                        suggestedSolution: 'This is a simulated suggestion.',
                        ignoreData: 'api/users/{user}|["GET","HEAD"]',
                    },
                },
            }),
        );

        await page.goto('/demo/');

        // Act

        await page.getByRole('button', { name: 'Ignore this Endpoint' }).click();

        // Assert

        await expect.poll(() => ignoreCalls.length).toBe(1);

        expect(ignoreCalls[0]).toEqual({
            method: 'POST',
            header: 'web',
            body: { ignore: 'api/users/{user}|["GET","HEAD"]' },
        });
        expect(page.url()).not.toContain('ignore=');
    });
});
