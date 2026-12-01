import { existsSync, readFileSync, readdirSync, statSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import path from 'node:path';

const root = fileURLToPath(new URL('../..', import.meta.url));
const hotFile = path.join(root, 'vendor/orchestra/testbench-core/laravel/public/vendor/nimbus/hot');
const manifest = path.join(root, 'resources/dist/manifest.json');

const newestModification = (directory: string): number => {
    let newest = 0;

    for (const entry of readdirSync(directory, { withFileTypes: true })) {
        const entryPath = path.join(directory, entry.name);

        newest = Math.max(newest, entry.isDirectory() ? newestModification(entryPath) : statSync(entryPath).mtimeMs);
    }

    return newest;
};

const isViteServerRunning = async (): Promise<boolean> => {
    if (!existsSync(hotFile)) {
        return false;
    }

    try {
        await fetch(readFileSync(hotFile, 'utf8').trim(), { signal: AbortSignal.timeout(2_000) });

        return true;
    } catch {
        return false;
    }
};

/**
 * The workbench serves the Vite dev server when the hot file points to a live one, and resources/dist otherwise.
 * A stale build would make the tests run against old code, so the run stops with the fix.
 */
export default async function globalSetup(): Promise<void> {
    // CI builds the frontend before the tests run.
    if (process.env.CI) {
        return;
    }

    if (await isViteServerRunning()) {
        return;
    }

    const builtAt = existsSync(manifest) ? statSync(manifest).mtimeMs : 0;
    const changedAt = Math.max(
        newestModification(path.join(root, 'resources/js')),
        newestModification(path.join(root, 'resources/css')),
    );

    if (builtAt >= changedAt) {
        return;
    }

    throw new Error(
        'No Vite dev server answers at the URL in the hot file, and resources/dist is older than resources/js or resources/css. '
            + 'The tests would run against old code. Run `npm run dev` in another terminal and start the tests again.',
    );
}
