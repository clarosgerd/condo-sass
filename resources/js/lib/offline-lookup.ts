/**
 * Z4 (ACC-15, ACC-11): reconocer sin conexión, con el paquete del teléfono, lo mismo que portería le
 * pregunta al servidor: la invitación que presenta la visita y si un CI es de una visita frecuente.
 *
 * El servidor vuelve a verificar todo al sincronizar (Z1): si la invitación ya no dejaba entrar, el
 * ingreso se guarda igual como visita común y el guardia ve el aviso.
 */
import { formatDateTime, localDayAndTime } from '@/lib/format';
import type { OfflinePackage, QueuedItem } from '@/lib/offline-gate';

export type OfflineInvitation = {
    code: string;
    name: string;
    type: string;
    document: string | null;
    plate: string | null;
    unit_id: number;
    unit: string | null;
    host: string;
    instructions: string | null;
    max_uses: number;
    uses: number;
    valid_until: string;
};

export type OfflineFrequent = {
    name: string;
    plate: string | null;
    unit_id: number;
    type_label: string;
    schedule: string;
    status: 'expected' | 'off_schedule' | 'paused';
};

const TOKEN = /(?:^|\/visita\/)([A-Za-z0-9_-]{43})(?:$|[?#/])/;

/** El código sin guion ni espacios, en mayúsculas: ABCD-2345, abcd 2345… */
const compactCode = (value: string) =>
    value.replace(/[^A-Za-z0-9]+/g, '').toUpperCase();

export async function sha256(text: string): Promise<string | null> {
    // Sin HTTPS no hay crypto.subtle: queda el código escrito.
    if (!globalThis.crypto?.subtle) {
        return null;
    }

    const digest = await crypto.subtle.digest(
        'SHA-256',
        new TextEncoder().encode(text),
    );

    return Array.from(new Uint8Array(digest), (byte) =>
        byte.toString(16).padStart(2, '0'),
    ).join('');
}

export async function findOfflineInvitation(
    presented: string,
    pkg: OfflinePackage | null,
    queued: QueuedItem[],
): Promise<{ invitation: OfflineInvitation } | { error: string }> {
    if (pkg === null) {
        return {
            error: 'Sin conexión y este teléfono no tiene la lista de invitaciones. Registrá el ingreso a mano.',
        };
    }

    if (Date.now() > Date.parse(pkg.expires_at)) {
        return {
            error: 'Sin conexión y la lista de invitaciones es de otro día. Registrá el ingreso a mano.',
        };
    }

    const token = presented.trim().match(TOKEN)?.[1] ?? null;
    let found: OfflinePackage['invitations'][number] | undefined;

    if (token !== null) {
        const hash = await sha256(token);

        if (hash === null) {
            return {
                error: 'Sin conexión el QR no se puede leer en este teléfono. Pedí el código de 8 caracteres.',
            };
        }

        found = pkg.invitations.find(
            (invitation) => invitation.token_hash === hash,
        );
    } else {
        const code = compactCode(presented);
        found =
            code.length === 8
                ? pkg.invitations.find(
                      (invitation) => compactCode(invitation.code) === code,
                  )
                : undefined;
    }

    if (found === undefined) {
        return {
            error: 'No está en la lista de invitaciones de hoy de este teléfono. Registrá el ingreso a mano.',
        };
    }

    // Los usos que ya gastó este teléfono sin conexión también cuentan.
    const usedHere = queued.filter(
        (item) =>
            item.kind === 'entry' &&
            item.invitation !== null &&
            compactCode(item.invitation) === compactCode(found.code),
    ).length;
    const uses = found.uses + usedHere;
    const now = Date.now();

    if (uses >= found.max_uses) {
        return { error: `La invitación de ${found.name} ya se usó.` };
    }

    if (now > Date.parse(found.valid_until)) {
        return {
            error: `La invitación de ${found.name} venció el ${formatDateTime(found.valid_until, pkg.timezone)}.`,
        };
    }

    if (now < Date.parse(found.valid_from)) {
        return {
            error: `La invitación de ${found.name} empieza el ${formatDateTime(found.valid_from, pkg.timezone)}.`,
        };
    }

    return {
        invitation: {
            code: found.code,
            name: found.name,
            type: found.type,
            document: found.document,
            plate: found.plate,
            unit_id: found.unit_id,
            unit:
                pkg.units.find((unit) => unit.id === found.unit_id)?.code ??
                null,
            host: found.host,
            instructions: found.instructions,
            max_uses: found.max_uses,
            uses,
            valid_until: found.valid_until,
        },
    };
}

/** Igual que AuthorizedVisitor::isExpectedAt: un turno que cruza la medianoche es del día en que empieza. */
function expectedAt(
    visitor: OfflinePackage['frequent'][number],
    at: Date,
    timezone: string,
): boolean {
    const { day, time } = localDayAndTime(at, timezone);
    const today = visitor.days.includes(day);
    const { starts_at: start, ends_at: end } = visitor;

    if (start === null || end === null) {
        return today;
    }

    if (start < end) {
        return today && time >= start && time <= end;
    }

    const yesterday = localDayAndTime(
        new Date(at.getTime() - 24 * 60 * 60 * 1000),
        timezone,
    ).day;

    return (
        (today && time >= start) ||
        (visitor.days.includes(yesterday) && time <= end)
    );
}

const ORDER = { expected: 0, off_schedule: 1, paused: 2 } as const;

/** Igual que FindAuthorizedVisitors: una por unidad, la mejor, y primero las que esperan. */
export function findOfflineFrequent(
    document: string,
    pkg: OfflinePackage | null,
    at = new Date(),
): OfflineFrequent[] {
    if (pkg === null || document === '') {
        return [];
    }

    const best = new Map<number, OfflineFrequent>();

    pkg.frequent
        .filter((visitor) => visitor.document === document)
        .forEach((visitor) => {
            const status: OfflineFrequent['status'] = !visitor.is_active
                ? 'paused'
                : expectedAt(visitor, at, pkg.timezone)
                  ? 'expected'
                  : 'off_schedule';
            const current = best.get(visitor.unit_id);

            if (
                current === undefined ||
                ORDER[status] < ORDER[current.status]
            ) {
                best.set(visitor.unit_id, {
                    name: visitor.name,
                    plate: visitor.plate,
                    unit_id: visitor.unit_id,
                    type_label: visitor.type_label,
                    schedule: visitor.schedule,
                    status,
                });
            }
        });

    return [...best.values()].sort((a, b) => ORDER[a.status] - ORDER[b.status]);
}
