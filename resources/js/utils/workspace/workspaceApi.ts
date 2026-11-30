import type {
    StoredWorkspaceRequest,
    WorkspaceListing,
    WorkspaceRequestPayload,
} from '@/interfaces/workspace';
import axios from 'axios';

const url = (path = '') => `${window.Nimbus?.basePath ?? ''}/api/workspace${path}`;

export interface FetchWorkspaceRequestOptions {
    readonly id: string;
}

export interface SaveWorkspaceRequestOptions {
    readonly id: string;
    readonly payload: WorkspaceRequestPayload;
    /** Null for a new file. */
    readonly hash: string | null;
    readonly folder?: string;
}

export interface DeleteWorkspaceRequestOptions {
    readonly id: string;
}

export interface CreateWorkspaceFolderOptions {
    readonly folder: string;
}

export interface ReorderWorkspaceFoldersOptions {
    readonly folders: string[];
}

export interface ReorderWorkspaceRequestsOptions {
    readonly folder: string;
    readonly requests: string[];
}

export interface RenameWorkspaceFolderOptions {
    readonly folder: string;
    readonly name: string;
}

export interface DeleteWorkspaceFolderOptions {
    readonly folder: string;
}

export interface MoveWorkspaceRequestOptions {
    readonly id: string;
    readonly changes: { folder?: string; name?: string };
    readonly hash: string;
}

export const fetchWorkspace = async (): Promise<WorkspaceListing> =>
    (await axios.get<WorkspaceListing>(url())).data;

export const fetchWorkspaceRequest = async (
    options: FetchWorkspaceRequestOptions,
): Promise<StoredWorkspaceRequest> => {
    const { id } = options;

    return (await axios.get<StoredWorkspaceRequest>(url(`/requests/${id}`))).data;
};

/**
 * Creates or updates a request file. The hash is null for a new file.
 */
export const saveWorkspaceRequest = async (
    options: SaveWorkspaceRequestOptions,
): Promise<StoredWorkspaceRequest> => {
    const { id, payload, hash, folder } = options;

    const response = await axios.put<StoredWorkspaceRequest>(url(`/requests/${id}`), {
        ...payload,
        folder: folder,
        hash: hash,
    });

    return response.data;
};

export const deleteWorkspaceRequest = async (
    options: DeleteWorkspaceRequestOptions,
): Promise<void> => {
    const { id } = options;

    await axios.delete(url(`/requests/${id}`));
};

/**
 * Creates a folder and returns its normalized path.
 */
export const createWorkspaceFolder = async (
    options: CreateWorkspaceFolderOptions,
): Promise<string> => {
    const { folder } = options;

    const response = await axios.post<{ folder: string }>(url('/folders'), {
        folder: folder,
    });

    return response.data.folder;
};

/**
 * Saves the order the folders are listed in.
 */
export const reorderWorkspaceFolders = async (
    options: ReorderWorkspaceFoldersOptions,
): Promise<void> => {
    const { folders } = options;

    await axios.put(url('/folders/order'), { folders: folders });
};

/**
 * Saves the order of the requests in a folder. An empty folder is the root.
 */
export const reorderWorkspaceRequests = async (
    options: ReorderWorkspaceRequestsOptions,
): Promise<void> => {
    const { folder, requests } = options;

    await axios.put(url('/requests/order'), { folder: folder, requests: requests });
};

/**
 * Renames a folder and returns its new path.
 */
export const renameWorkspaceFolder = async (
    options: RenameWorkspaceFolderOptions,
): Promise<string> => {
    const { folder, name } = options;

    const response = await axios.patch<{ folder: string }>(url('/folders'), {
        folder: folder,
        name: name,
    });

    return response.data.folder;
};

/**
 * Deletes a folder with every request inside it.
 */
export const deleteWorkspaceFolder = async (
    options: DeleteWorkspaceFolderOptions,
): Promise<void> => {
    const { folder } = options;

    await axios.delete(url('/folders'), { params: { folder: folder } });
};

/**
 * Moves a request to another folder, renames it, or both.
 */
export const moveWorkspaceRequest = async (
    options: MoveWorkspaceRequestOptions,
): Promise<StoredWorkspaceRequest> => {
    const { id, changes, hash } = options;

    const response = await axios.put<StoredWorkspaceRequest>(
        url(`/requests/${id}/location`),
        { ...changes, hash: hash },
    );

    return response.data;
};

/**
 * Tells whether the file changed or disappeared since the tab loaded it.
 */
export const isWorkspaceConflict = (error: unknown): boolean =>
    axios.isAxiosError(error) && error.response?.status === 409;

/**
 * Reads the message of a failed workspace call.
 */
export const workspaceErrorMessage = (error: unknown): string => {
    if (!axios.isAxiosError(error)) {
        return error instanceof Error ? error.message : 'Something went wrong.';
    }

    if (error.response?.status === 409) {
        return 'The file changed on disk. Open it again from the Workspace tab, then save.';
    }

    const errors = error.response?.data?.errors as Record<string, string[]> | undefined;

    return (
        Object.values(errors ?? {})[0]?.[0] ??
        error.response?.data?.message ??
        error.message
    );
};
