import { Head, router, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { ChevronDown, ShieldAlert, Ticket, UserCheck } from 'lucide-react';
import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { EditNotes } from '@/components/access/edit-notes';
import { InvitationScanner } from '@/components/access/invitation-scanner';
import type { PresentedInvitation } from '@/components/access/invitation-scanner';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Field } from '@/components/tenancy/field';
import { NativeSelect } from '@/components/tenancy/native-select';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { useTenant } from '@/hooks/use-tenant';
import { formatDateTime, formatNumber, formatTime } from '@/lib/format';
import { cn } from '@/lib/utils';
import { gate } from '@/routes/condominium/access';
import { exits, store, suggestions } from '@/routes/condominium/access/visits';

type Option = { value: number | string; label: string };

type GateVisit = {
    id: number;
    name: string | null;
    document: string | null;
    plate: string | null;
    type: string;
    type_label: string;
    unit: string | null;
    access_point: string;
    entered_at: string;
    entered_today: boolean;
    exited_at: string | null;
    notes: string | null;
    restricted: boolean;
    invited: boolean;
    frequent: boolean;
    off_schedule: boolean;
};

type Restriction = {
    document: string;
    name: string | null;
    reason: string;
    unit_id: number | null;
};

type Suggestion = {
    document: string;
    name: string | null;
    plate: string | null;
    type: string;
    unit_id: number | null;
    last_at: string;
};

/** P2: una visita frecuente con ese CI, y si la esperan ahora. */
type FrequentMatch = {
    name: string;
    plate: string | null;
    unit_id: number;
    type_label: string;
    schedule: string;
    status: 'expected' | 'off_schedule' | 'paused';
};

type Lookup = { suggestions: Suggestion[]; frequent: FrequentMatch[] };

const NOTHING_FOUND: Lookup = { suggestions: [], frequent: [] };

/** Desde cuántos caracteres se buscan visitantes anteriores (como SuggestVisitors). */
const SUGGEST_FROM = 3;

/**
 * L2 (ACC-05): visitantes anteriores cuyo CI empieza con lo escrito. Espera a que el guardia
 * deje de tipear y descarta las respuestas viejas; si falla la red, simplemente no sugiere. P2: con
 * el CI completo vienen también las visitas frecuentes.
 */
function useVisitorLookup(ci: string): Lookup {
    const [found, setFound] = useState<{ query: string; result: Lookup }>({
        query: '',
        result: NOTHING_FOUND,
    });

    useEffect(() => {
        if (ci.length < SUGGEST_FROM) {
            return;
        }

        const controller = new AbortController();
        const timer = window.setTimeout(() => {
            fetch(suggestions.url({ query: { ci } }), {
                headers: { Accept: 'application/json' },
                signal: controller.signal,
            })
                .then((response) => (response.ok ? response.json() : null))
                .then((body: Lookup | null) =>
                    setFound({
                        query: ci,
                        result: body ?? NOTHING_FOUND,
                    }),
                )
                .catch(() => undefined);
        }, 250);

        return () => {
            window.clearTimeout(timer);
            controller.abort();
        };
    }, [ci]);

    return ci.length >= SUGGEST_FROM && found.query === ci
        ? found.result
        : NOTHING_FOUND;
}

/** Igual que el servidor: el CI se compara en mayúsculas y sin espacios. */
const normalizeDocument = (value: string) =>
    value.replace(/\s+/g, '').toUpperCase();

/** El último punto de acceso que usó este teléfono, por condominio. */
const pointKey = (condominiumId: number) => `porteria.punto.${condominiumId}`;

export default function Gate({
    units,
    points,
    types,
    inside,
    inside_total,
    exited_today,
    restricted,
    client_uuid,
}: {
    units: Option[];
    points: Option[];
    types: Option[];
    inside: GateVisit[];
    inside_total: number;
    exited_today: GateVisit[];
    restricted: Restriction[];
    client_uuid: string;
}) {
    const { tenant, UnitLabel, timezone } = useTenant();
    const documentRef = useRef<HTMLInputElement>(null);

    const rememberedPoint = () => {
        const saved = tenant ? localStorage.getItem(pointKey(tenant.id)) : null;

        return points.some((point) => String(point.value) === saved)
            ? (saved as string)
            : String(points[0]?.value ?? '');
    };

    const form = useForm({
        client_uuid,
        document: '',
        name: '',
        type: 'person',
        unit_id: '',
        plate: '',
        access_point_id: rememberedPoint(),
        notes: '',
        invitation: '',
    });

    // O1: la invitación que se leyó; el formulario queda completo y el guardia confirma.
    const [invitation, setInvitation] = useState<PresentedInvitation | null>(
        null,
    );
    const { setData, clearErrors } = form;
    const applyInvitation = useCallback(
        (found: PresentedInvitation) => {
            setInvitation(found);
            clearErrors();
            setData((data) => ({
                ...data,
                invitation: found.code,
                document: found.document ?? '',
                name: found.name,
                type: found.type,
                unit_id: String(found.unit_id),
                plate: found.plate ?? '',
            }));
        },
        [setData, clearErrors],
    );
    const clearForm = () => {
        setInvitation(null);
        form.reset(
            'document',
            'name',
            'type',
            'unit_id',
            'plate',
            'notes',
            'invitation',
        );
    };

    const [more, setMore] = useState(false);
    // Se abre solo si hay un error ahí, para que no quede escondido.
    const showMore =
        more ||
        Boolean(
            form.errors.plate ||
            form.errors.access_point_id ||
            form.errors.notes,
        );
    const currentPoint = points.find(
        (point) => String(point.value) === form.data.access_point_id,
    )?.label;

    // L1: la alerta sale mientras se escribe, sin esperar al servidor. Una restricción de todo el
    // condominio salta con el CI; la de un solo lugar, cuando se elige ese lugar.
    const alerts = useMemo(() => {
        const document = normalizeDocument(form.data.document);

        if (document === '') {
            return [];
        }

        return restricted.filter(
            (restriction) =>
                restriction.document === document &&
                (restriction.unit_id === null ||
                    String(restriction.unit_id) === form.data.unit_id),
        );
    }, [restricted, form.data.document, form.data.unit_id]);

    // L2: sugerencias por CI. Se esconden cuando el guardia ya eligió una para este CI.
    const typedDocument = normalizeDocument(form.data.document);
    const found = useVisitorLookup(typedDocument);
    const [picked, setPicked] = useState<string | null>(null);
    // Con invitación la vivienda y el nombre ya vienen: una sugerencia los pisaría.
    const shownSuggestions =
        invitation !== null || picked === typedDocument
            ? []
            : found.suggestions.filter(
                  // Si es una visita frecuente, ya sale en su propio aviso.
                  (suggestion) =>
                      found.frequent.length === 0 ||
                      suggestion.document !== typedDocument,
              );
    // P2: el aviso sigue a la vista después de elegir, para que se lea el horario.
    const frequent = invitation === null ? found.frequent : [];

    const pickFrequent = (match: FrequentMatch) => {
        form.setData({
            ...form.data,
            name: match.name,
            plate: match.plate ?? '',
            unit_id: String(match.unit_id),
        });
        setPicked(typedDocument);
    };

    const pick = (suggestion: Suggestion) => {
        const unitAvailable = units.some(
            (unit) => String(unit.value) === String(suggestion.unit_id),
        );

        form.setData({
            ...form.data,
            document: suggestion.document,
            name: suggestion.name ?? '',
            plate: suggestion.plate ?? '',
            type: types.some((type) => type.value === suggestion.type)
                ? suggestion.type
                : form.data.type,
            unit_id: unitAvailable ? String(suggestion.unit_id) : '',
        });
        setPicked(suggestion.document);
    };

    // Cada ingreso guardado trae un uuid nuevo del servidor.
    useEffect(() => {
        form.setData('client_uuid', client_uuid);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [client_uuid]);

    const submit = (event: FormEvent) => {
        event.preventDefault();

        if (tenant) {
            localStorage.setItem(
                pointKey(tenant.id),
                form.data.access_point_id,
            );
        }

        form.post(store().url, {
            preserveScroll: true,
            onSuccess: () => {
                clearForm();
                documentRef.current?.focus();
            },
        });
    };

    return (
        <>
            <Head title="Portería" />

            <div className="mx-auto w-full max-w-2xl space-y-6 p-4">
                <div className="flex items-start justify-between gap-3">
                    <Heading
                        title="Registrar ingreso"
                        description="Anotá el CI o el nombre. La hora la pone el sistema."
                    />
                    <a
                        href="#adentro"
                        className="shrink-0 rounded-md border px-3 py-2 text-sm font-medium"
                    >
                        Adentro: {inside_total}
                    </a>
                </div>

                <form
                    onSubmit={submit}
                    className="space-y-4 rounded-xl border p-4"
                    data-form="visit"
                >
                    {invitation === null ? (
                        <InvitationScanner onFound={applyInvitation} />
                    ) : (
                        <div
                            data-invitation
                            className="space-y-1 rounded-md border border-primary/50 bg-primary/5 p-3 text-sm"
                        >
                            <div className="flex items-start justify-between gap-3">
                                <p className="flex items-center gap-2 font-semibold">
                                    <Ticket className="size-5 shrink-0" />
                                    Invitación vigente
                                </p>
                                <button
                                    type="button"
                                    onClick={() => {
                                        clearForm();
                                        form.clearErrors();
                                    }}
                                    className="shrink-0 underline"
                                >
                                    Quitar
                                </button>
                            </div>
                            <p>
                                Invita {invitation.host}
                                {invitation.unit && ` · ${invitation.unit}`}
                            </p>
                            {invitation.max_uses > 1 && (
                                <p>
                                    {invitation.name}: entraron{' '}
                                    {formatNumber(invitation.uses)} de{' '}
                                    {formatNumber(invitation.max_uses)}
                                </p>
                            )}
                            {invitation.instructions && (
                                <p className="whitespace-pre-line">
                                    {invitation.instructions}
                                </p>
                            )}
                            <p className="text-muted-foreground">
                                Anotá el CI si falta y confirmá el ingreso.
                            </p>
                        </div>
                    )}
                    <InputError message={form.errors.invitation} />

                    <Field
                        id="document"
                        label="CI"
                        error={form.errors.document}
                    >
                        <Input
                            id="document"
                            ref={documentRef}
                            value={form.data.document}
                            onChange={(event) =>
                                form.setData('document', event.target.value)
                            }
                            inputMode="numeric"
                            autoComplete="off"
                            maxLength={20}
                            autoFocus
                            className="h-12 text-lg"
                        />
                    </Field>

                    {frequent.length > 0 && (
                        <FrequentMatches
                            matches={frequent}
                            units={units}
                            unitId={form.data.unit_id}
                            onPick={pickFrequent}
                        />
                    )}

                    {shownSuggestions.length > 0 && (
                        <div className="space-y-1" data-suggestions>
                            <p className="text-sm text-muted-foreground">
                                Vinieron antes. Tocá uno para completar:
                            </p>
                            <ul className="divide-y rounded-md border">
                                {shownSuggestions.map((suggestion) => (
                                    <li key={suggestion.document}>
                                        <button
                                            type="button"
                                            onClick={() => pick(suggestion)}
                                            className="w-full px-3 py-2 text-left hover:bg-muted"
                                        >
                                            <span className="font-medium">
                                                {suggestion.document}
                                            </span>
                                            {suggestion.name && (
                                                <span>
                                                    {' · '}
                                                    {suggestion.name}
                                                </span>
                                            )}
                                            <span className="block text-sm text-muted-foreground">
                                                {[
                                                    units.find(
                                                        (unit) =>
                                                            String(
                                                                unit.value,
                                                            ) ===
                                                            String(
                                                                suggestion.unit_id,
                                                            ),
                                                    )?.label,
                                                    suggestion.plate,
                                                    `última vez ${formatDateTime(suggestion.last_at, timezone)}`,
                                                ]
                                                    .filter(Boolean)
                                                    .join(' · ')}
                                            </span>
                                        </button>
                                    </li>
                                ))}
                            </ul>
                        </div>
                    )}

                    {alerts.length > 0 && (
                        <div
                            role="alert"
                            data-alert="restricted"
                            className="flex gap-3 rounded-md border border-destructive/50 bg-destructive/10 p-3 text-sm text-destructive"
                        >
                            <ShieldAlert className="mt-0.5 size-5 shrink-0" />
                            <div className="space-y-1">
                                <p className="font-semibold">
                                    Persona restringida
                                    {alerts[0].name
                                        ? `: ${alerts[0].name}`
                                        : ''}
                                </p>
                                {alerts.map((alert, index) => (
                                    <p key={index}>{alert.reason}</p>
                                ))}
                                <p className="text-destructive/80">
                                    Consultá antes de dejar pasar. Si pasa, el
                                    ingreso queda marcado.
                                </p>
                            </div>
                        </div>
                    )}

                    <Field
                        id="name"
                        label="Nombre"
                        error={
                            // "Anotá el CI o el nombre" ya sale bajo el CI.
                            form.errors.name === form.errors.document
                                ? undefined
                                : form.errors.name
                        }
                    >
                        <Input
                            id="name"
                            value={form.data.name}
                            onChange={(event) =>
                                form.setData('name', event.target.value)
                            }
                            autoComplete="off"
                            autoCapitalize="words"
                            maxLength={120}
                            className="h-12"
                        />
                    </Field>

                    <div className="grid gap-2">
                        <span className="text-sm font-medium">Tipo</span>
                        <div
                            className="grid grid-cols-3 gap-2"
                            role="radiogroup"
                        >
                            {types.map((type) => (
                                <button
                                    key={type.value}
                                    type="button"
                                    role="radio"
                                    aria-checked={form.data.type === type.value}
                                    onClick={() =>
                                        form.setData('type', String(type.value))
                                    }
                                    className={cn(
                                        'h-11 rounded-md border text-sm font-medium transition-colors',
                                        form.data.type === type.value
                                            ? 'border-primary bg-primary text-primary-foreground'
                                            : 'bg-transparent hover:bg-muted',
                                    )}
                                >
                                    {type.label}
                                </button>
                            ))}
                        </div>
                    </div>

                    <Field
                        id="unit_id"
                        label={UnitLabel}
                        error={form.errors.unit_id}
                    >
                        <NativeSelect
                            id="unit_id"
                            value={form.data.unit_id}
                            onChange={(event) =>
                                form.setData('unit_id', event.target.value)
                            }
                            disabled={invitation !== null}
                            className="h-12"
                        >
                            <option value="">
                                Sin {UnitLabel.toLowerCase()}
                            </option>
                            {units.map((unit) => (
                                <option key={unit.value} value={unit.value}>
                                    {unit.label}
                                </option>
                            ))}
                        </NativeSelect>
                    </Field>

                    {/* Placa, punto y observaciones casi no se usan: van plegados para que el botón quede a mano. */}
                    <button
                        type="button"
                        onClick={() => setMore(!showMore)}
                        aria-expanded={showMore}
                        className="flex w-full items-center justify-between gap-3 rounded-md py-1 text-left text-sm text-muted-foreground"
                    >
                        <span>
                            Más datos: placa
                            {points.length > 1 ? ', punto de acceso' : ''} y
                            observaciones
                        </span>
                        <span className="flex items-center gap-1">
                            {points.length > 1 && currentPoint}
                            <ChevronDown
                                className={cn(
                                    'size-4 transition-transform',
                                    showMore && 'rotate-180',
                                )}
                            />
                        </span>
                    </button>

                    {showMore && (
                        <div className="space-y-4">
                            <Field
                                id="plate"
                                label="Placa"
                                error={form.errors.plate}
                            >
                                <Input
                                    id="plate"
                                    value={form.data.plate}
                                    onChange={(event) =>
                                        form.setData(
                                            'plate',
                                            event.target.value,
                                        )
                                    }
                                    autoComplete="off"
                                    autoCapitalize="characters"
                                    maxLength={12}
                                    className="h-12 uppercase"
                                />
                            </Field>

                            {points.length > 1 && (
                                <Field
                                    id="access_point_id"
                                    label="Punto de acceso"
                                    error={form.errors.access_point_id}
                                >
                                    <NativeSelect
                                        id="access_point_id"
                                        value={form.data.access_point_id}
                                        onChange={(event) =>
                                            form.setData(
                                                'access_point_id',
                                                event.target.value,
                                            )
                                        }
                                        className="h-12"
                                    >
                                        {points.map((point) => (
                                            <option
                                                key={point.value}
                                                value={point.value}
                                            >
                                                {point.label}
                                            </option>
                                        ))}
                                    </NativeSelect>
                                </Field>
                            )}

                            <Field
                                id="notes"
                                label="Observaciones"
                                error={form.errors.notes}
                            >
                                <textarea
                                    id="notes"
                                    value={form.data.notes}
                                    onChange={(event) =>
                                        form.setData(
                                            'notes',
                                            event.target.value,
                                        )
                                    }
                                    rows={2}
                                    maxLength={500}
                                    className="w-full rounded-md border border-input bg-transparent px-3 py-2 text-base shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 md:text-sm"
                                />
                            </Field>
                        </div>
                    )}

                    <Button
                        type="submit"
                        disabled={form.processing}
                        variant={alerts.length > 0 ? 'destructive' : 'default'}
                        className="h-12 w-full text-base"
                    >
                        {alerts.length > 0
                            ? 'Registrar igual'
                            : 'Registrar ingreso'}
                    </Button>
                </form>

                <Inside
                    visits={inside}
                    total={inside_total}
                    timezone={timezone}
                    showPoint={points.length > 1}
                />

                <section className="space-y-3">
                    <Heading variant="small" title="Salieron hoy" />
                    {exited_today.length === 0 ? (
                        <p className="text-sm text-muted-foreground">
                            Todavía no salió nadie hoy.
                        </p>
                    ) : (
                        <ul className="divide-y rounded-xl border">
                            {exited_today.map((visit) => (
                                <li
                                    key={visit.id}
                                    className="flex items-start justify-between gap-3 p-3"
                                >
                                    <VisitSummary
                                        visit={visit}
                                        showPoint={points.length > 1}
                                    />
                                    <EditNotes
                                        visit={visit}
                                        className="ml-auto size-11"
                                    />
                                    <div className="shrink-0 text-right text-sm text-muted-foreground tabular-nums">
                                        <div>
                                            Entró{' '}
                                            {formatTime(
                                                visit.entered_at,
                                                timezone,
                                            )}
                                        </div>
                                        <div>
                                            Salió{' '}
                                            {formatTime(
                                                visit.exited_at,
                                                timezone,
                                            )}
                                        </div>
                                    </div>
                                </li>
                            ))}
                        </ul>
                    )}
                </section>
            </div>
        </>
    );
}

Gate.layout = {
    breadcrumbs: [{ title: 'Portería', href: gate() }],
};

const FREQUENT_STATUS = {
    expected: { label: 'La esperan', variant: 'default' },
    off_schedule: { label: 'Fuera de horario', variant: 'destructive' },
    paused: { label: 'Pausada', variant: 'destructive' },
} as const;

/**
 * P2 (ACC-11): quién es y a dónde va, con su horario. Tocarla completa el formulario. Fuera de
 * horario o pausada avisa y no bloquea: decide el guardia.
 */
function FrequentMatches({
    matches,
    units,
    unitId,
    onPick,
}: {
    matches: FrequentMatch[];
    units: Option[];
    unitId: string;
    onPick: (match: FrequentMatch) => void;
}) {
    const warn = matches.every((match) => match.status !== 'expected');

    return (
        <div className="space-y-1" data-frequent>
            <p className="flex items-center gap-2 text-sm font-medium">
                <UserCheck className="size-4 shrink-0" />
                Visita frecuente. Tocala para completar:
            </p>
            <ul className="divide-y rounded-md border">
                {matches.map((match) => {
                    const status = FREQUENT_STATUS[match.status];
                    const chosen = String(match.unit_id) === unitId;

                    return (
                        <li key={match.unit_id}>
                            <button
                                type="button"
                                aria-pressed={chosen}
                                onClick={() => onPick(match)}
                                className={cn(
                                    'w-full space-y-1 px-3 py-2 text-left hover:bg-muted',
                                    chosen && 'bg-muted',
                                )}
                            >
                                <span className="flex items-start justify-between gap-3">
                                    <span className="font-medium">
                                        {match.name}
                                    </span>
                                    <Badge
                                        variant={status.variant}
                                        className="shrink-0"
                                    >
                                        {status.label}
                                    </Badge>
                                </span>
                                <span className="block text-sm text-muted-foreground">
                                    {[
                                        units.find(
                                            (unit) =>
                                                String(unit.value) ===
                                                String(match.unit_id),
                                        )?.label,
                                        match.type_label,
                                    ]
                                        .filter(Boolean)
                                        .join(' · ')}
                                </span>
                                <span className="block text-sm text-muted-foreground">
                                    {match.schedule}
                                </span>
                            </button>
                        </li>
                    );
                })}
            </ul>
            {warn && (
                <p className="text-sm text-destructive">
                    Consultá antes de dejar pasar.
                </p>
            )}
        </div>
    );
}

function VisitSummary({
    visit,
    showPoint,
}: {
    visit: GateVisit;
    showPoint: boolean;
}) {
    return (
        <div className="min-w-0">
            <div className="flex flex-wrap items-center gap-x-2 gap-y-1">
                <span className="font-medium break-words">
                    {visit.name ?? visit.document}
                </span>
                {visit.restricted && (
                    <Badge variant="destructive" className="shrink-0">
                        Restringido
                    </Badge>
                )}
                {visit.invited && (
                    <Badge variant="secondary" className="shrink-0">
                        Invitado
                    </Badge>
                )}
                {visit.off_schedule ? (
                    <Badge variant="outline" className="shrink-0">
                        Fuera de horario
                    </Badge>
                ) : (
                    visit.frequent && (
                        <Badge variant="secondary" className="shrink-0">
                            Frecuente
                        </Badge>
                    )
                )}
            </div>
            <div className="text-sm text-muted-foreground">
                {[
                    visit.name ? visit.document : null,
                    visit.unit,
                    visit.type_label,
                    visit.plate,
                    showPoint ? visit.access_point : null,
                ]
                    .filter(Boolean)
                    .join(' · ')}
            </div>
            {visit.notes && (
                <div className="text-sm text-muted-foreground">
                    {visit.notes}
                </div>
            )}
        </div>
    );
}

/**
 * K3 (ACC-03, ACC-08): quién está adentro, con la salida de una o de varias a la vez. Una visita
 * de otro día que quedó sin salida muestra la fecha, para que se note.
 */
function Inside({
    visits,
    total,
    timezone,
    showPoint,
}: {
    visits: GateVisit[];
    total: number;
    timezone: string;
    showPoint: boolean;
}) {
    const { unitLabel } = useTenant();
    const [search, setSearch] = useState('');
    const [selected, setSelected] = useState<number[]>([]);
    const [confirming, setConfirming] = useState(false);
    const [processing, setProcessing] = useState(false);

    const shown = useMemo(() => {
        const term = search.trim().toLowerCase();

        return term === ''
            ? visits
            : visits.filter((visit) =>
                  [visit.name, visit.document, visit.unit, visit.plate].some(
                      (value) => value?.toLowerCase().includes(term),
                  ),
              );
    }, [visits, search]);

    // Lo elegido que ya no está adentro (salió desde otro teléfono) se descarta.
    const chosen = selected.filter((id) =>
        visits.some((visit) => visit.id === id),
    );
    const allShown =
        shown.length > 0 && shown.every((visit) => chosen.includes(visit.id));

    const toggle = (id: number, on: boolean) =>
        setSelected((current) =>
            on ? [...current, id] : current.filter((value) => value !== id),
        );

    const exit = (ids: number[]) => {
        router.post(
            exits().url,
            { visit_ids: ids },
            {
                preserveScroll: true,
                onStart: () => setProcessing(true),
                onFinish: () => setProcessing(false),
                onSuccess: () => {
                    setSelected((current) =>
                        current.filter((id) => !ids.includes(id)),
                    );
                    setConfirming(false);
                },
            },
        );
    };

    return (
        <section id="adentro" className="scroll-mt-4 space-y-3">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <Heading variant="small" title={`Adentro ahora (${total})`} />
                {chosen.length > 0 && (
                    <Button
                        variant="destructive"
                        onClick={() => setConfirming(true)}
                        disabled={processing}
                    >
                        Registrar salidas ({chosen.length})
                    </Button>
                )}
            </div>

            {visits.length === 0 ? (
                <p className="text-sm text-muted-foreground">
                    No hay nadie adentro.
                </p>
            ) : (
                <>
                    <div className="flex items-center gap-3">
                        <Input
                            value={search}
                            onChange={(event) => setSearch(event.target.value)}
                            placeholder={`Buscar por CI, nombre, ${unitLabel} o placa`}
                            className="h-11"
                        />
                        <label className="flex shrink-0 items-center gap-2 text-sm">
                            <Checkbox
                                checked={allShown}
                                onCheckedChange={(checked) =>
                                    setSelected(
                                        checked === true
                                            ? [
                                                  ...new Set([
                                                      ...chosen,
                                                      ...shown.map(
                                                          (visit) => visit.id,
                                                      ),
                                                  ]),
                                              ]
                                            : chosen.filter(
                                                  (id) =>
                                                      !shown.some(
                                                          (visit) =>
                                                              visit.id === id,
                                                      ),
                                              ),
                                    )
                                }
                                aria-label="Elegir todas"
                            />
                            Todas
                        </label>
                    </div>

                    {total > visits.length && (
                        <p className="text-xs text-muted-foreground">
                            Se muestran las {visits.length} más recientes de{' '}
                            {total}.
                        </p>
                    )}

                    <ul className="divide-y rounded-xl border">
                        {shown.map((visit) => (
                            <li
                                key={visit.id}
                                className="flex items-center gap-3 p-3"
                            >
                                <Checkbox
                                    checked={chosen.includes(visit.id)}
                                    onCheckedChange={(checked) =>
                                        toggle(visit.id, checked === true)
                                    }
                                    aria-label={`Elegir ${visit.name ?? visit.document}`}
                                    className="size-5"
                                />
                                <div className="min-w-0 flex-1">
                                    <VisitSummary
                                        visit={visit}
                                        showPoint={showPoint}
                                    />
                                    <div
                                        className={cn(
                                            'text-sm tabular-nums',
                                            visit.entered_today
                                                ? 'text-muted-foreground'
                                                : 'font-medium text-amber-700 dark:text-amber-400',
                                        )}
                                    >
                                        Entró{' '}
                                        {visit.entered_today
                                            ? formatTime(
                                                  visit.entered_at,
                                                  timezone,
                                              )
                                            : formatDateTime(
                                                  visit.entered_at,
                                                  timezone,
                                              )}
                                    </div>
                                </div>
                                <EditNotes visit={visit} className="size-11" />
                                <Button
                                    variant="outline"
                                    className="h-11 shrink-0"
                                    disabled={processing}
                                    onClick={() => exit([visit.id])}
                                >
                                    Salió
                                </Button>
                            </li>
                        ))}
                    </ul>
                </>
            )}

            <Dialog open={confirming} onOpenChange={setConfirming}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>
                            ¿Registrar {chosen.length}{' '}
                            {chosen.length === 1 ? 'salida' : 'salidas'}?
                        </DialogTitle>
                        <DialogDescription>
                            Se marcan con la hora de ahora. No se puede deshacer
                            desde portería.
                        </DialogDescription>
                    </DialogHeader>
                    <DialogFooter>
                        <Button
                            variant="outline"
                            onClick={() => setConfirming(false)}
                        >
                            Cancelar
                        </Button>
                        <Button
                            variant="destructive"
                            disabled={processing}
                            onClick={() => exit(chosen)}
                        >
                            Registrar salidas
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </section>
    );
}
