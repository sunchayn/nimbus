import type { AuthorizationContract } from '@/interfaces/auth/authorization';
import { AuthorizationType } from '@/interfaces/generated';
import type { PendingRequest, RequestBodyTypeEnum } from '@/interfaces/http';
import type { ParameterContract } from '@/interfaces/ui';

/**
 * Returns shallow copies of the parameters so edits do not leak between requests.
 */
export const cloneParameters = (parameters: ParameterContract[]): ParameterContract[] =>
    parameters.map(parameter => ({ ...parameter }));

/**
 * Returns a copy of the body map with the content placed in the method and type slot.
 */
export const restoreResponseBody = (
    currentBody: PendingRequest['body'],
    method: string,
    payloadType: RequestBodyTypeEnum,
    newBodyContent: FormData | string | null,
): PendingRequest['body'] => {
    const body = { ...currentBody };

    body[method] = {
        ...(body[method] ?? {}),
        [payloadType]: newBodyContent,
    };

    return body;
};

/**
 * Builds the authorization a new request starts with for the given default type.
 */
export const createDefaultAuthorization = (
    defaultType: AuthorizationType,
): AuthorizationContract => {
    switch (defaultType) {
        case AuthorizationType.CurrentUser:
            return { type: AuthorizationType.CurrentUser };
        case AuthorizationType.Impersonate:
            return { type: AuthorizationType.Impersonate, value: 1 };
        case AuthorizationType.Token:
            return { type: AuthorizationType.Token, value: 1, abilities: '*' };
        case AuthorizationType.Bearer:
            return { type: AuthorizationType.Bearer, value: '' };
        case AuthorizationType.Basic:
            return {
                type: AuthorizationType.Basic,
                value: { username: '', password: '' },
            };
        default:
            return { type: AuthorizationType.None };
    }
};
