export type User = {
    id: number;
    name: string;
    email: string;
    avatar?: string;
    emailVerifiedAt: string | null;
    locale: string | null;
    timezone: string;
    isAdmin: boolean;
    [key: string]: unknown;
};

export type Auth = {
    user: User;
};

export type Passkey = {
    id: number;
    name: string;
    authenticator: string | null;
    createdAtDiff: string;
    lastUsedAtDiff: string | null;
};

export type TwoFactorConfigContent = {
    title: string;
    description: string;
    buttonText: string;
};
