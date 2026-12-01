import { singletonPersistenceKey } from '@/utils/stores/uniquePersistenceKey';

const COOKIES_DECRYPTED_KEY_PREFIX = 'response-viewer-cookies-decrypted-';

/**
 * The persistence key that holds the decrypted cookies toggle of a tab.
 */
export const cookiesDecryptedKey = (tabId: string | undefined): string => {
    return singletonPersistenceKey(COOKIES_DECRYPTED_KEY_PREFIX + tabId);
};

/**
 * Removes the stored state of every tab that is not in the given list.
 */
export const pruneTabStorage = (liveTabIds: string[]): void => {
    const livePrefixes = liveTabIds.map(id => cookiesDecryptedKey(id));
    const prefix = singletonPersistenceKey(COOKIES_DECRYPTED_KEY_PREFIX);

    try {
        const storage = window.localStorage;

        Object.keys(storage)
            .filter(key => key.startsWith(prefix) && !livePrefixes.includes(key))
            .forEach(key => storage.removeItem(key));
    } catch {
        // The storage can be blocked, and then there is nothing to clean up.
    }
};
