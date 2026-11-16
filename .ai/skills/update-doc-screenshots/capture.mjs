/**
 * Captures the screenshots used by wiki against the running demo app.
 *
 * Run it with `node .ai/skills/update-doc-screenshots/capture.mjs`.
 * Options are `--only layout,dd`, `--out <dir>`, and `--base <url>`.
 * The available features are listed in the FEATURES map at the bottom of this file.
 */
import { chromium } from '@playwright/test';
import { fileURLToPath } from 'node:url';
import path from 'node:path';

const args = process.argv.slice(2);
const option = (name, fallback) => {
    const index = args.indexOf(`--${name}`);

    return index === -1 ? fallback : args[index + 1];
};

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../../..');
const OUT = path.resolve(option('out', path.join(root, 'wiki/content/assets')));
const BASE = option('base', 'http://127.0.0.1:8000/demo');
const ONLY = option('only', '')
    .split(',')
    .filter(Boolean);

const VIEWPORT = { width: 1440, height: 900 };

/*
 * Helpers.
 */

const wait = (page, ms = 400) => page.waitForTimeout(ms);

const shot = (page, name, clip) =>
    page.screenshot({
        path: path.join(OUT, `${name}.png`),
        ...(clip && { clip: { x: clip[0], y: clip[1], width: clip[2], height: clip[3] } }),
    });

const open = async (browser, query = '', { login = false } = {}) => {
    const context = await browser.newContext({ viewport: VIEWPORT, deviceScaleFactor: 2 });
    const page = await context.newPage();

    if (login) {
        await page.goto(`${new URL(BASE).origin}/dev/login-as-new-user`);
    }

    await page.goto(`${BASE}${query}`);
    await page.waitForLoadState('networkidle');
    await wait(page, 1200);

    return page;
};

const openGroup = async (page, name) => {
    const button = page.getByRole('button', { name, exact: true });

    if ((await button.getAttribute('aria-expanded')) !== 'true') {
        await button.click();
    }

    await wait(page, 300);
};

const openRoute = async (page, group, name) => {
    await openGroup(page, group);
    await page.getByRole('button', { name }).first().click();
    await wait(page, 600);
};

const send = async (page) => {
    await page.getByRole('button', { name: 'Send', exact: true }).click();
    await page.waitForFunction(
        () => {
            const status = document.querySelector('[data-testid="response-status-text"]');

            return status && !/Pending/.test(status.textContent);
        },
        null,
        { timeout: 20000 },
    );
    await wait(page, 600);
};

const autoFill = async (page) => {
    await page.getByRole('tab', { name: 'Body' }).click();
    await page.getByRole('button', { name: 'Auto Fill' }).click();
    await wait(page, 500);
};

const removeOverlays = (page) =>
    page.evaluate(() => document.querySelectorAll('.__overlay').forEach((el) => el.remove()));

/*
 * This runs inside the page, so it cannot use the helpers above.
 */
const addBoxes = (page, boxes) =>
    page.evaluate((boxes) => {
        for (const { x, y, w, h, color, label, radius } of boxes) {
            const box = document.createElement('div');
            box.className = '__overlay';
            box.style.cssText = `position:fixed;left:${x}px;top:${y}px;width:${w}px;height:${h}px;border:2px solid ${color};border-radius:${radius ?? 0};z-index:99999;pointer-events:none`;

            if (label) {
                const tag = document.createElement('div');
                tag.textContent = label;
                tag.style.cssText =
                    'position:absolute;right:12px;bottom:12px;background:#fef08a;font:600 34px sans-serif;padding:0 6px;color:#000';
                box.appendChild(tag);
            }

            document.body.appendChild(box);
        }
    }, boxes);

/*
 * Each shot runs in its own try block, so a failure is logged and the next shot still runs.
 */
const step = async (name, fn) => {
    try {
        await fn();
        console.log(`ok    ${name}`);
    } catch (error) {
        console.log(`FAIL  ${name}  ${error.message.split('\n')[0]}`);
    }
};

/*
 * Features. Each one starts from a fresh browser context so state never leaks between them.
 */

const layout = async (browser) => {
    const page = await open(browser);

    await step('empty-client-sections', async () => {
        await addBoxes(page, [
            { x: 8, y: 45, w: 283, h: 780, color: '#ef4444', label: '1' },
            { x: 300, y: 80, w: 563, h: 811, color: '#3b82f6', label: '2' },
            { x: 868, y: 80, w: 563, h: 811, color: '#4ade80', label: '3' },
        ]);
        await shot(page, 'empty-client-sections');
        await removeOverlays(page);
    });

    await step('request-builder', () => shot(page, 'request-builder', [300, 45, 565, 330]));
    await step('applications-switcher', () => shot(page, 'applications-switcher', [0, 848, 300, 52]));

    await step('routes', async () => {
        await openGroup(page, 'inline-validation');
        await shot(page, 'routes', [0, 0, 300, 420]);
    });

    // The demo has the snapshot off, so its header is added to show the refresh button.
    await step('routes-snapshot', async () => {
        const snapshot = await open(browser);

        await snapshot.route('**/api/routes*', async (route) => {
            const response = await route.fetch();
            const takenAt = String(Math.floor(Date.now() / 1000));

            await route.fulfill({ response, headers: { ...response.headers(), 'x-nimbus-snapshot-at': takenAt } });
        });
        await snapshot.reload();
        await snapshot.getByTestId('routes-refresh').waitFor();
        await wait(snapshot, 600);
        await shot(snapshot, 'routes-snapshot', [0, 0, 300, 120]);
    });

    await step('nested-routes', async () => {
        const nested = await open(browser);

        for (const name of ['segments', 'workspaces', 'projects', 'members', 'billing', 'invoices', 'plans']) {
            await openGroup(nested, name);
        }

        await nested.getByRole('button', { name: 'segments', exact: true }).evaluate((el) => {
            const tree = el.closest('.overflow-y-auto');
            const header = document.querySelector('[role="tablist"]').getBoundingClientRect().bottom;

            tree.scrollTop += el.getBoundingClientRect().top - header - 40;
        });
        await nested.mouse.move(700, 700);
        await wait(nested, 300);
        await shot(nested, 'nested-routes', [0, 0, 300, 420]);
    });
};

const schema = async (browser) => {
    const page = await open(browser, '', { login: true });

    await step('schema-validation', async () => {
        await openRoute(page, 'inline-validation', /POST \/conditional/);
        await page.getByRole('tab', { name: 'Body' }).click();
        await wait(page, 800);
        await page.locator('.cm-lint-marker-error, .cm-lintRange-error').first().hover();
        await wait(page, 900);
        await shot(page, 'schema-validation', [0, 0, 1440, 560]);
    });

    await step('auto-fill', async () => {
        await page.mouse.move(700, 700);
        await page.getByRole('button', { name: 'Auto Fill' }).click();
        await wait(page, 700);

        const box = await page.getByRole('button', { name: 'Auto Fill' }).boundingBox();
        await addBoxes(page, [
            { x: box.x - 14, y: box.y - 12, w: box.width + 28, h: box.height + 24, color: '#ef4444', radius: '50%' },
        ]);
        await page.mouse.move(700, 800);
        await wait(page, 300);
        await shot(page, 'auto-fill', [0, 0, 1440, 560]);
        await removeOverlays(page);
    });

    await step('auth-options', async () => {
        await page.getByRole('tab', { name: 'Authorization' }).click();
        await wait(page);
        await page.getByTestId('request-authorization').getByRole('combobox').click();
        await wait(page, 500);
        await shot(page, 'auth-options', [300, 125, 560, 330]);
    });
};

const generator = async (browser) => {
    const page = await open(browser);

    await step('value-generator', async () => {
        await openRoute(page, 'inline-validation', /POST \/conditional/);
        await page.getByRole('tab', { name: 'Parameters' }).click();
        await page.getByTestId('request-parameters').getByRole('button', { name: 'Add' }).click();
        await wait(page, 300);
        await page.getByTestId('request-parameters').getByTestId('kv-value').first().click();
        await page.getByTestId('request-parameters').getByTestId('generator-button').first().click();
        await wait(page, 700);
        await shot(page, 'value-generator', [300, 45, 700, 700]);
    });
};

const response = async (browser) => {
    const page = await open(browser);

    await step('response', async () => {
        await openRoute(page, 'shapes', /POST \/array-of-primitives/);
        await autoFill(page);
        await send(page);
        await shot(page, 'response', [300, 45, 1140, 650]);
    });

    await step('cookies', async () => {
        await page.getByRole('tab', { name: 'Cookies' }).click();
        await wait(page, 500);
        await shot(page, 'cookies', [868, 70, 572, 340]);
        await page.getByRole('button', { name: 'Decrypt' }).click();
        await wait(page, 600);
        await shot(page, 'decrypted-cookies', [868, 70, 572, 340]);
        await page.getByRole('tab', { name: 'Response' }).click();
        await wait(page);
    });

    await step('response-download', async () => {
        await page.getByTestId('download-dropdown-trigger').click();
        await wait(page, 500);
        await shot(page, 'response-download', [868, 80, 572, 200]);
    });
};

const dd = async (browser) => {
    const page = await open(browser);

    await step('dd-viewer', async () => {
        await openRoute(page, 'dd', 'GET /');
        await send(page);
        await send(page);
        await shot(page, 'dd-viewer', [300, 45, 1140, 855]);
        await shot(page, 'dd-viewer-pagination', [868, 80, 572, 240]);
    });
};

const history = async (browser) => {
    const page = await open(browser);

    await step('history-viewer', async () => {
        await openRoute(page, 'shapes', /POST \/array-of-primitives/);
        await autoFill(page);
        await send(page);
        await openRoute(page, 'dd', 'GET /');
        await send(page);
        await send(page);
        await page.getByTestId('response-history-trigger').click();
        await wait(page, 700);
        await shot(page, 'history-viewer', [868, 70, 572, 540]);
    });
};

const environments = async (browser) => {
    const page = await open(browser);

    const addVariables = async (variables) => {
        for (const [index, [key, value]] of variables.entries()) {
            if (index > 0) {
                await page.getByTestId('kv-container').getByRole('button', { name: 'Add' }).click();
                await wait(page, 200);
            }

            await page.getByTestId('kv-key').nth(index).fill(key);

            if (value) {
                await page.getByTestId('kv-value').nth(index).fill(value);
            }
        }
    };

    const addEnvironment = async (name, baseUrl) => {
        await page.getByTestId('add-environment-btn').click();
        await wait(page);

        const editor = page.getByTestId('environment-name-editor');
        await editor.click({ force: true });
        await editor.locator('input').fill(name);
        await editor.locator('input').press('Enter');
        await wait(page, 300);

        const input = page.getByTestId('environment-base-url');
        await input.fill(baseUrl);
        await input.press('Enter');
        await wait(page, 300);
    };

    await step('env-page', async () => {
        await page.getByTestId('environment-switcher').click();
        await page.getByRole('menuitem', { name: 'Manage environments' }).click();
        await wait(page, 600);

        // The current host variables are used by the variable shots below.
        await page.getByTestId('environment-item').filter({ hasText: 'Local' }).click();
        await addVariables([['example', 'value'], ['empty', '']]);

        // Staging is pre-configured and disabled, so it needs to be enabled first.
        await page.getByTestId('environment-enabled-toggle').first().click();
        await addEnvironment('Sandbox', 'https://sandbox.example.com');
        await page.getByTestId('environment-item').filter({ hasText: 'Staging' }).click();
        await page.mouse.move(700, 700);
        await wait(page, 500);
        await shot(page, 'env-page', [0, 0, 1440, 460]);
    });

    await step('env-switcher', async () => {
        await page.getByRole('button', { name: 'HTTP Client' }).click();
        await wait(page, 600);
        await page.getByTestId('environment-switcher').click();
        await page.getByRole('menuitemcheckbox', { name: 'Staging' }).click();
        await wait(page, 500);
        await page.getByTestId('environment-switcher').click();
        await wait(page, 400);
        await shot(page, 'env-switcher', [520, 0, 400, 190]);
        await page.keyboard.press('Escape');
        await page.getByTestId('environment-switcher').click();
        await page.getByRole('menuitemcheckbox', { name: 'Local' }).click();
        await wait(page, 500);
    });

    await step('env-variables-client-different-states', async () => {
        await openRoute(page, 'dd', 'GET /');
        await page.getByTestId('endpoint-input').click();
        await page.keyboard.press('ControlOrMeta+a');
        await page.keyboard.type('_demo/dd?{{not-found}}={{empty}}');
        await wait(page, 300);
        await page.getByRole('tab', { name: 'Parameters' }).click();
        await page.getByTestId('request-parameters').getByRole('button', { name: 'Add' }).click();
        await wait(page, 300);
        await page.getByTestId('request-parameters').getByTestId('kv-key').last().fill('variable');
        await page.getByTestId('request-parameters').getByTestId('kv-value').last().fill('{{example}}');
        await send(page);
        await shot(page, 'env-variables-client-different-states', [300, 45, 1140, 300]);
    });

    /*
     * The hover tooltip did not open under headless Chromium when this was written.
     * Check the output image before trusting it.
     */
    await step('env-variables-resolved-value', async () => {
        const value = page.getByTestId('request-parameters').getByTestId('kv-value').last();
        const box = await value.boundingBox();

        await page.mouse.move(box.x + 100, box.y + box.height / 2);
        await page.mouse.move(box.x + 30, box.y + box.height / 2, { steps: 8 });
        await wait(page, 1200);
        await shot(page, 'env-variables-resolved-value', [box.x, box.y - 6, 420, 90]);
    });
};

const requestOptions = async (browser) => {
    const page = await open(browser);
    const menu = [620, 110, 250, 375];

    await step('request-options', async () => {
        await openRoute(page, 'inline-validation', /POST \/conditional/);
        await autoFill(page);
        await send(page);

        await page.getByTestId('request-options-button').click();
        await wait(page, 500);
        await page.getByTestId('transaction-mode-option').getByRole('switch').click();
        await wait(page, 500);
        await page.mouse.move(700, 700);
        await shot(page, 'transaction-mode', menu);

        await page.getByRole('menuitem', { name: /Export to cURL/i }).hover();
        await wait(page, 300);
        await shot(page, 'export-to-curl', menu);

        await page.getByRole('menuitem', { name: /shareable link/i }).hover();
        await wait(page, 300);
        await shot(page, 'shareable-link', menu);

        await page.getByRole('menuitem', { name: /Export to cURL/i }).click();
        await wait(page, 800);
        await page.getByRole('dialog').screenshot({ path: path.join(OUT, 'curl-command-export.png') });
        await page.keyboard.press('Escape');
        await wait(page, 500);

        await page.getByTestId('request-options-button').click();
        await wait(page, 500);
        await page.getByRole('menuitem', { name: /shareable link/i }).click();
        await wait(page, 800);
        await page.getByRole('dialog').screenshot({ path: path.join(OUT, 'shareable-link-2.png') });
    });
};

const openapi = async (browser) => {
    const page = await open(browser, '?application=internal');

    await step('open-api-support', async () => {
        await openGroup(page, 'products');
        await page.getByRole('button', { name: /createProduct/ }).first().click();
        await wait(page, 800);
        await page.getByRole('tab', { name: 'Body' }).click();
        await wait(page, 500);
        await shot(page, 'open-api-support', [0, 0, 1000, 540]);
    });
};

const requestOptionsMenu = async (browser) => {
    const page = await open(browser);

    await step('request-options-menu', async () => {
        await openRoute(page, 'inline-validation', /POST \/conditional/);
        await page.getByTestId('request-options-button').click();
        await wait(page, 500);
        await page.getByTestId('sandbox-option').hover();
        await wait(page, 700);
        await shot(page, 'request-options-menu', [620, 110, 440, 380]);
    });

    await step('time-travel-dialog', async () => {
        await page.keyboard.press('Escape');
        await page.keyboard.press('Escape');
        await wait(page, 300);
        await page.getByTestId('request-options-button').click();
        await page.getByRole('menuitem', { name: /Set current time/i }).click();
        await wait(page, 600);
        await page.getByTestId('time-travel-mode').getByRole('tab', { name: /Relative/i }).click();
        await wait(page, 300);
        await page.getByTestId('time-travel-preset-1').click();
        await wait(page, 600);
        await page.getByRole('dialog').screenshot({ path: path.join(OUT, 'time-travel-dialog.png') });
    });
};

const existingRecords = async (browser) => {
    const page = await open(browser);

    await step('existing-records-picker', async () => {
        await openRoute(page, 'shapes', /POST \/rule-coverage/);
        await page.getByRole('tab', { name: 'Body' }).click();
        await wait(page, 500);
        await page.getByTestId('record-picker-trigger').click();
        await wait(page, 800);
        await shot(page, 'existing-records-picker', [300, 110, 800, 330]);
    });
};

const dynamicVariables = async (browser) => {
    const page = await open(browser);

    await step('dynamic-variable-suggestions', async () => {
        await openRoute(page, 'request-parameters', /GET \//);
        await page.getByRole('tab', { name: 'Parameters' }).click();
        await page.getByTestId('request-parameters').getByRole('button', { name: 'Add' }).click();
        await wait(page, 300);
        const value = page.getByTestId('request-parameters').getByTestId('kv-value').first();
        await value.click();
        await page.keyboard.type('{$');
        await wait(page, 800);
        await shot(page, 'dynamic-variable-suggestions', [300, 110, 565, 340]);
    });
};

const authorization = async (browser) => {
    const page = await open(browser, '', { login: true });

    const chooseType = async (name) => {
        await page.getByRole('tab', { name: 'Authorization' }).click();
        await wait(page, 300);
        await page.getByTestId('request-authorization').getByRole('combobox').first().click();
        await wait(page, 400);
        await page.getByRole('option', { name }).click();
        await wait(page, 600);
    };

    await openRoute(page, 'auth', /GET \/session/);

    await step('impersonate-picker', async () => {
        await chooseType(/Impersonate/i);
        await page.getByTestId('actor-picker-button').click();
        await wait(page, 1000);
        await shot(page, 'impersonate-picker', [300, 110, 565, 540]);
        await page.keyboard.press('Escape');
    });

    await step('token-for-user', async () => {
        await chooseType(/Token for user/i);
        await wait(page, 600);
        await shot(page, 'token-for-user', [300, 110, 565, 350]);
    });
};

const responseExtras = async (browser) => {
    const page = await open(browser);

    await step('response-search', async () => {
        await openRoute(page, 'responses', /GET \/json-resource/);
        await send(page);
        await page.mouse.move(1100, 400);
        await page.keyboard.press('ControlOrMeta+f');
        await wait(page, 400);
        await page.keyboard.type('id');
        await wait(page, 600);
        await shot(page, 'response-search', [868, 80, 572, 300]);
        await page.keyboard.press('Escape');
    });

    await step('response-plain-tab', async () => {
        await openRoute(page, 'echo', /GET \/redirect/);
        await send(page);
        await page.getByRole('tab', { name: 'Plain' }).click();
        await wait(page, 600);
        await shot(page, 'response-plain-tab', [868, 80, 572, 640]);
    });
};

const insight = async (browser) => {
    const page = await open(browser);

    await openRoute(page, 'insight', /GET \/activity/);
    await send(page);
    await page.getByRole('tab', { name: /Insight/ }).click();
    await wait(page, 800);

    await step('insight-timeline', async () => {
        await page.getByRole('tab', { name: /Timeline/ }).click();
        await wait(page, 800);
        await shot(page, 'insight-timeline', [868, 80, 572, 480]);
    });

    await step('insight-queries', async () => {
        await page.getByRole('tab', { name: /Queries/ }).click();
        await wait(page, 800);
        await shot(page, 'insight-queries', [868, 80, 572, 520]);
    });
};

const sandbox = async (browser) => {
    const page = await open(browser);

    await step('sandbox-tab', async () => {
        await openRoute(page, 'insight', /GET \/sandbox/);
        await page.getByTestId('request-options-button').click();
        await page.getByTestId('sandbox-option').hover();
        await wait(page, 500);

        for (const name of ['Mail', 'Notifications', 'Queued jobs']) {
            await page.getByRole('menuitemcheckbox', { name }).click();
            await wait(page, 200);
        }

        await page.keyboard.press('Escape');
        await page.keyboard.press('Escape');
        await send(page);
        await page.getByRole('tab', { name: /Insight/ }).click();
        await wait(page, 600);
        await page.getByRole('tab', { name: /Sandbox/ }).click();
        await wait(page, 800);
        await shot(page, 'sandbox-tab', [868, 80, 572, 400]);
    });
};

const rateLimit = async (browser) => {
    const page = await open(browser);

    await step('rate-limit-meter', async () => {
        await openRoute(page, 'rate-limit', /GET/);
        await send(page);
        await send(page);
        await page.getByTestId('rate-limit-meter').click();
        await wait(page, 700);
        await shot(page, 'rate-limit-meter', [868, 80, 572, 200]);
    });
};

const routeFilters = async (browser) => {
    const page = await open(browser);

    await step('route-filters', async () => {
        await page.getByTestId('routes-filter-toggle').click();
        await wait(page, 500);
        await page.getByTestId('routes-filters').getByText('POST', { exact: true }).click();
        await page.getByTestId('routes-filters').getByText('PUT', { exact: true }).click();
        await page.mouse.move(700, 700);
        await wait(page, 500);
        await shot(page, 'route-filters', [0, 40, 300, 380]);
    });
};

const workspace = async (browser) => {
    const page = await open(browser);
    const api = `${new URL(BASE).origin}${new URL(BASE).pathname}/api/workspace`;
    const folder = 'docs-demo';

    await step('workspace-sidebar', async () => {
        await page.getByTestId('explorer-sidebar-tabs').getByRole('tab', { name: 'Workspace' }).click();
        await wait(page, 500);

        for (const name of [folder, `${folder}/users`]) {
            await page.getByTestId('workspace-new-folder').click();
            await page.getByTestId('workspace-folder-input').fill(name);
            await page.getByTestId('workspace-folder-input').press('Enter');
            await wait(page, 500);
        }

        await page.getByTestId('explorer-sidebar-tabs').getByRole('tab', { name: 'Routes' }).click();
        await openRoute(page, 'verbs', /GET \/verbs/);
        await page.getByTestId('request-options-button').click();
        await page.getByTestId('save-request-option').click();
        await page.getByTestId('save-request-name').fill('List verbs');
        await page.getByTestId('save-request-folder').fill(`${folder}/users`);
        await page.getByTestId('save-request-submit').click();
        await wait(page, 800);

        await page.getByTestId('explorer-sidebar-tabs').getByRole('tab', { name: 'Workspace' }).click();
        await wait(page, 500);
        await page.getByTestId('endpoint-input').click();
        await page.keyboard.press('End');
        await page.keyboard.type('?page=2');
        await wait(page, 600);
        await page.mouse.move(700, 700);
        await shot(page, 'workspace-sidebar', [0, 40, 300, 420]);
    });

    const listing = await page.request.get(api).then((response) => response.json()).catch(() => ({ requests: [], folders: [] }));

    for (const request of listing.requests ?? []) {
        if (request.folder.startsWith(folder)) {
            await page.request.delete(`${api}/requests/${request.id}`);
        }
    }

    for (const name of [`${folder}/users`, folder]) {
        await page.request.delete(`${api}/folders`, { data: { folder: name } });
    }
};

const toolbox = async (browser) => {
    const page = await open(browser);

    await step('toolbox-dialog', async () => {
        await page.getByTestId('toolbox-button').click();
        await wait(page, 600);
        await page.getByTestId('toolbox-tabs').getByRole('tab', { name: 'Hash' }).click();
        await wait(page, 400);
        await page.getByTestId('hash-value').fill('secret-password');
        await page.getByTestId('hash-submit').click();
        await wait(page, 800);
        await page.getByRole('dialog').screenshot({ path: path.join(OUT, 'toolbox-dialog.png') });
    });
};

const codeExport = async (browser) => {
    const page = await open(browser);

    await step('code-export-dialog', async () => {
        await openRoute(page, 'inline-validation', /POST \/conditional/);
        await autoFill(page);
        await page.getByTestId('request-options-button').click();
        await page.getByTestId('export-code-option').click();
        await wait(page, 800);
        await page.getByTestId('export-language').click();
        await wait(page, 400);
        await page.getByRole('option').nth(1).click();
        await wait(page, 600);
        await page.getByRole('dialog').screenshot({ path: path.join(OUT, 'code-export-dialog.png') });
    });
};

const shell = async (browser) => {
    const page = await open(browser);

    await step('command-palette', async () => {
        await page.keyboard.press('ControlOrMeta+k');
        await wait(page, 700);
        await page.getByRole('dialog').screenshot({ path: path.join(OUT, 'command-palette.png') });
        await page.keyboard.press('Escape');
        await wait(page, 400);
    });

    await step('shortcuts-dialog', async () => {
        await page.getByTestId('shortcuts-button').click();
        await wait(page, 700);
        await page.getByRole('dialog').screenshot({ path: path.join(OUT, 'shortcuts-dialog.png') });
        await page.keyboard.press('Escape');
        await wait(page, 400);
    });

    await step('theme-picker', async () => {
        await page.getByRole('button', { name: 'Settings' }).click();
        await wait(page, 800);
        const cards = page.getByTestId('radio-card-sakura');
        await cards.scrollIntoViewIfNeeded();
        await wait(page, 400);
        const first = await page.getByTestId('radio-card-system').boundingBox();
        const last = await cards.boundingBox();
        await shot(page, 'theme-picker', [
            first.x - 10,
            Math.max(first.y - 80, 0),
            775,
            last.y + last.height - first.y + 100,
        ]);
    });
};

const FEATURES = {
    layout,
    schema,
    generator,
    response,
    dd,
    history,
    environments,
    'request-options': requestOptions,
    openapi,
    'request-options-menu': requestOptionsMenu,
    'existing-records': existingRecords,
    'dynamic-variables': dynamicVariables,
    authorization,
    'response-extras': responseExtras,
    insight,
    sandbox,
    'rate-limit': rateLimit,
    'route-filters': routeFilters,
    workspace,
    toolbox,
    'code-export': codeExport,
    shell,
};

const unknown = ONLY.filter((name) => !(name in FEATURES));

if (unknown.length > 0) {
    console.error(`Unknown feature(s) ${unknown.join(', ')}. Available: ${Object.keys(FEATURES).join(', ')}`);
    process.exit(1);
}

const browser = await chromium.launch();

for (const [name, run] of Object.entries(FEATURES)) {
    if (ONLY.length > 0 && !ONLY.includes(name)) {
        continue;
    }

    console.log(`\n# ${name}`);
    await run(browser);
}

await browser.close();
