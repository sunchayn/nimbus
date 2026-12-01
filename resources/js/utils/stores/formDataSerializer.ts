import { RequestBodyTypeEnum } from '@/interfaces/http';
import type { StateTree } from 'pinia';

const FORM_DATA_TAG = '__formData';

// Stored response bodies are cut to this length so one large response cannot fill the storage.
export const STORED_BODY_MAX_CHARS = 262_144;

type StoredEntry = string | { file: string };

/**
 * A JSON replacer that tags FormData, because JSON turns it into an empty object.
 * File contents are not kept, only the file names.
 */
export const tagFormData = (_key: string, value: unknown): unknown => {
    if (!(value instanceof FormData)) {
        return value;
    }

    const entries: [string, StoredEntry][] = Array.from(value.entries()).map(
        ([key, entry]) => [key, entry instanceof File ? { file: entry.name } : entry],
    );

    return { [FORM_DATA_TAG]: entries };
};

/**
 * Rebuilds a tagged FormData value, with an empty file for each file name.
 */
export const reviveFormData = (value: unknown): unknown => {
    if (value === null || typeof value !== 'object' || !(FORM_DATA_TAG in value)) {
        return value;
    }

    const formData = new FormData();

    (value[FORM_DATA_TAG] as [string, StoredEntry][]).forEach(([name, entry]) => {
        formData.append(
            name,
            typeof entry === 'string' ? entry : new File([], entry.file),
        );
    });

    return formData;
};

const revive = (key: string, value: unknown): unknown => {
    const revived = reviveFormData(value);

    // Older versions saved form data as an empty object.
    const isLegacyFormData =
        key === RequestBodyTypeEnum.FORM_DATA &&
        revived !== null &&
        typeof revived === 'object' &&
        !(revived instanceof FormData) &&
        !Array.isArray(revived);

    return isLegacyFormData ? null : revived;
};

/**
 * Persists a store state as JSON while keeping FormData values.
 */
export const formDataSerializer = {
    serialize: (state: unknown): string =>
        JSON.stringify(state, (_key, value) => {
            if (
                value !== null &&
                typeof value === 'object' &&
                typeof value.statusCode === 'number' &&
                typeof value.body === 'string' &&
                value.body.length > STORED_BODY_MAX_CHARS
            ) {
                return {
                    ...value,
                    body: value.body.slice(0, STORED_BODY_MAX_CHARS),
                    bodyTruncated: true,
                };
            }

            return tagFormData(_key, value);
        }),

    deserialize: (raw: string): StateTree => {
        try {
            return JSON.parse(raw, revive);
        } catch {
            // State that cannot be restored is dropped, so a broken save never breaks the app.
            return {};
        }
    },
};
