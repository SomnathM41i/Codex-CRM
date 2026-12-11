export type User = {
    id: number;
    name: string;
    email: string;
    phone?: string | null;
    avatar?: string;
    email_verified_at: string | null;
    two_factor_enabled?: boolean;
    created_at: string;
    updated_at: string;
    [key: string]: unknown;
};

/** 'platform' = Codex staff (/platform), 'organization' = client staff. */
export type AccountKind = 'platform' | 'organization';

/**
 * Shared on every page. Permissions only decide what the UI shows:
 * the server authorizes every route and record on its own.
 */
export type Auth = {
    user: User;
    kind: AccountKind;
    roles: string[];
    permissions: string[];
    platformAbilities: string[];
};

export type CurrentOrganization = {
    id: number;
    name: string;
    code: string;
    timezone: string;
};

export type FlashMessages = {
    success: string | null;
    error: string | null;
    warning: string | null;
};

export type TwoFactorSetupData = {
    svg: string;
    url: string;
};

export type TwoFactorSecretKey = {
    secretKey: string;
};
