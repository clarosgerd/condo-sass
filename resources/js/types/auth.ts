export type User = {
    id: number;
    name: string;
    email: string;
    /** WP1: con el código de país, "+59171234567". */
    phone?: string | null;
    avatar?: string;
    email_verified_at: string | null;
    two_factor_enabled?: boolean;
    created_at: string;
    updated_at: string;
    [key: string]: unknown;
};

export type Auth = {
    user: User;
    isSuperadmin: boolean;
};

/** Condominio activo y permisos del usuario en él; nulo fuera de un condominio. */
export type Tenant = {
    id: number;
    name: string;
    unitLabel: string;
    unitLabelPlural: string;
    timezone: string;
    currency: string;
    /** SP3: la administradora Demo, que se reinicia todos los días (LP2). */
    isDemo: boolean;
    /** SP4: las funciones del plan de la administradora (p. ej. `utilities`). */
    features: string[];
    permissions: string[];
} | null;

/** Condominios a los que el usuario puede cambiar (selector del menú). */
export type CondominiumChoice = {
    id: number;
    name: string;
    organization: string;
};

export type Passkey = {
    id: number;
    name: string;
    authenticator: string | null;
    created_at_diff: string;
    last_used_at_diff: string | null;
};

export type TwoFactorSetupData = {
    svg: string;
    url: string;
};

export type TwoFactorSecretKey = {
    secretKey: string;
};
