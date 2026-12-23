import { Head, Link, router, useForm } from '@inertiajs/react';
import { Download, Pencil, Trash2, UserRound } from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import Heading from '@/components/heading';
import { AssignmentShifts } from '@/components/staff/assignment-shifts';
import { MemberCredential } from '@/components/staff/member-credential';
import type { MemberAbsence } from '@/components/staff/member-absences';
import { MemberAbsences } from '@/components/staff/member-absences';
import { NativeSelect } from '@/components/tenancy/native-select';
import { Field } from '@/components/tenancy/field';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { formatDate, formatFileSize } from '@/lib/format';
import { edit, show, start } from '@/routes/organization/staff';
import {
    destroy as destroyAssignment,
    store as storeAssignment,
    update as updateAssignment,
} from '@/routes/organization/staff/assignments';
import {
    destroy as destroyDocument,
    show as downloadDocument,
    store as storeDocument,
} from '@/routes/organization/staff/documents';
import type {
    StaffFileLimits,
    StaffMember,
    StaffOption,
    StaffShift,
} from '@/types';

type Document = {
    id: number;
    kind_label: string;
    title: string;
    expires_on: string | null;
    expiry: 'expiring' | 'expired' | null;
    file_name: string;
    file_size: number;
};

type Assignment = {
    id: number;
    condominium_id: number;
    condominium: string;
    position: string;
    position_label: string;
    starts_on: string;
    ends_on: string | null;
    notes: string | null;
    state: 'current' | 'upcoming' | 'ended';
    shifts: StaffShift[];
};

const STATE_LABEL: Record<Assignment['state'], string> = {
    current: 'Vigente',
    upcoming: 'Por empezar',
    ended: 'Terminada',
};

/** PE1: la ficha de una persona, con sus documentos y sus asignaciones a los condominios. */
export default function StaffShow({
    organization,
    member,
    documents,
    assignments,
    condominiums,
    today,
    positions,
    kinds,
    limits,
    absences,
    absence_kinds,
    credential,
    account,
}: {
    organization: { id: number; name: string };
    member: StaffMember;
    documents: Document[];
    assignments: Assignment[];
    condominiums: { id: number; name: string }[];
    today: string;
    positions: StaffOption[];
    kinds: StaffOption[];
    limits: StaffFileLimits;
    absences: MemberAbsence[];
    absence_kinds: StaffOption[];
    credential: { issued_at: string | null };
    account: { email: string | null } | null;
}) {
    const key: [number, number] = [organization.id, member.id];
    const [editing, setEditing] = useState<number | null>(null);

    const remove = (url: string, question: string) => {
        if (confirm(question)) {
            router.delete(url, { preserveScroll: true });
        }
    };

    return (
        <>
            <Head title={member.name} />

            <div className="max-w-4xl space-y-8 p-4">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <div className="flex items-center gap-4">
                        {member.photo_url ? (
                            <img
                                src={member.photo_url}
                                alt={`Foto de ${member.name}`}
                                className="size-16 rounded-full object-cover"
                            />
                        ) : (
                            <span className="flex size-16 items-center justify-center rounded-full bg-muted text-muted-foreground">
                                <UserRound />
                            </span>
                        )}
                        <div className="space-y-1">
                            <Heading
                                title={member.name}
                                description={member.position_label}
                            />
                            {!member.is_active && (
                                <Badge variant="outline">Desactivada</Badge>
                            )}
                        </div>
                    </div>
                    <Button variant="outline" asChild>
                        <Link href={edit(key)}>
                            <Pencil />
                            Editar ficha
                        </Link>
                    </Button>
                </div>

                <dl className="grid gap-4 text-sm sm:grid-cols-3">
                    <div>
                        <dt className="text-muted-foreground">CI</dt>
                        <dd>{member.document_number ?? '—'}</dd>
                    </div>
                    <div>
                        <dt className="text-muted-foreground">Teléfono</dt>
                        <dd>{member.phone ?? '—'}</dd>
                    </div>
                    <div>
                        <dt className="text-muted-foreground">Ingreso</dt>
                        <dd>
                            {member.hired_on
                                ? formatDate(member.hired_on)
                                : '—'}
                        </dd>
                    </div>
                    {member.notes && (
                        <div className="sm:col-span-3">
                            <dt className="text-muted-foreground">Notas</dt>
                            <dd className="whitespace-pre-line">
                                {member.notes}
                            </dd>
                        </div>
                    )}
                </dl>

                <MemberCredential
                    memberKey={key}
                    credential={credential}
                    account={account}
                    active={member.is_active}
                />

                <section className="space-y-3">
                    <h2 className="font-medium">Condominios</h2>
                    {assignments.length === 0 && (
                        <p className="text-sm text-muted-foreground">
                            Todavía no trabaja en ningún condominio.
                        </p>
                    )}
                    {assignments.length > 0 && (
                        <ul className="divide-y rounded-lg border text-sm">
                            {assignments.map((assignment) =>
                                editing === assignment.id ? (
                                    <li key={assignment.id} className="p-4">
                                        <AssignmentForm
                                            url={
                                                updateAssignment([
                                                    ...key,
                                                    assignment.id,
                                                ]).url
                                            }
                                            method="put"
                                            assignment={assignment}
                                            positions={positions}
                                            condominiums={condominiums}
                                            today={today}
                                            onDone={() => setEditing(null)}
                                        />
                                    </li>
                                ) : (
                                    <li
                                        key={assignment.id}
                                        className="flex flex-wrap items-center justify-between gap-3 px-4 py-3"
                                        data-assignment={assignment.condominium}
                                    >
                                        <div className="space-y-1">
                                            <p className="font-medium">
                                                {assignment.condominium}
                                                <span className="font-normal text-muted-foreground">
                                                    {' '}
                                                    ·{' '}
                                                    {assignment.position_label}
                                                </span>
                                            </p>
                                            <p className="text-muted-foreground">
                                                Desde{' '}
                                                {formatDate(
                                                    assignment.starts_on,
                                                )}
                                                {assignment.ends_on &&
                                                    ` hasta ${formatDate(assignment.ends_on)}`}
                                                {assignment.notes &&
                                                    ` · ${assignment.notes}`}
                                            </p>
                                        </div>
                                        <div className="flex items-center gap-2">
                                            <Badge
                                                variant={
                                                    assignment.state ===
                                                    'current'
                                                        ? 'default'
                                                        : 'outline'
                                                }
                                                data-state={assignment.state}
                                            >
                                                {STATE_LABEL[assignment.state]}
                                            </Badge>
                                            <Button
                                                size="icon"
                                                variant="ghost"
                                                onClick={() =>
                                                    setEditing(assignment.id)
                                                }
                                                aria-label={`Editar la asignación a ${assignment.condominium}`}
                                            >
                                                <Pencil />
                                            </Button>
                                            <Button
                                                size="icon"
                                                variant="ghost"
                                                onClick={() =>
                                                    remove(
                                                        destroyAssignment([
                                                            ...key,
                                                            assignment.id,
                                                        ]).url,
                                                        `¿Borrar la asignación a ${assignment.condominium}? Si dejó de trabajar ahí, mejor ponele fecha de fin.`,
                                                    )
                                                }
                                                aria-label={`Borrar la asignación a ${assignment.condominium}`}
                                            >
                                                <Trash2 />
                                            </Button>
                                        </div>
                                        <AssignmentShifts
                                            organizationId={organization.id}
                                            memberId={member.id}
                                            assignmentId={assignment.id}
                                            shifts={assignment.shifts}
                                            ended={assignment.state === 'ended'}
                                        />
                                    </li>
                                ),
                            )}
                        </ul>
                    )}
                    {member.is_active ? (
                        <details className="rounded-lg border p-4">
                            <summary className="cursor-pointer text-sm font-medium">
                                Asignar a un condominio
                            </summary>
                            <div className="pt-4">
                                <AssignmentForm
                                    url={storeAssignment(key).url}
                                    method="post"
                                    assignment={null}
                                    positions={positions}
                                    condominiums={condominiums}
                                    today={today}
                                    defaultPosition={member.position}
                                />
                            </div>
                        </details>
                    ) : (
                        <p className="text-sm text-muted-foreground">
                            Para asignarla, activala desde «Editar ficha».
                        </p>
                    )}
                </section>

                <MemberAbsences
                    organizationId={organization.id}
                    memberId={member.id}
                    active={member.is_active}
                    absences={absences}
                    kinds={absence_kinds}
                    today={today}
                />

                <section className="space-y-3">
                    <h2 className="font-medium">Documentos</h2>
                    {documents.length === 0 ? (
                        <p className="text-sm text-muted-foreground">
                            Sin documentos: contrato, antecedentes o
                            certificados.
                        </p>
                    ) : (
                        <ul className="divide-y rounded-lg border text-sm">
                            {documents.map((document) => (
                                <li
                                    key={document.id}
                                    className="flex flex-wrap items-center justify-between gap-3 px-4 py-3"
                                    data-document={document.title}
                                >
                                    <div className="space-y-1">
                                        <p className="font-medium">
                                            {document.title}
                                            <span className="font-normal text-muted-foreground">
                                                {' '}
                                                · {document.kind_label}
                                            </span>
                                        </p>
                                        <p className="text-muted-foreground">
                                            {document.file_name} ·{' '}
                                            {formatFileSize(document.file_size)}
                                            {document.expires_on &&
                                                ` · vence el ${formatDate(document.expires_on)}`}
                                        </p>
                                    </div>
                                    <div className="flex items-center gap-2">
                                        {document.expiry && (
                                            <Badge
                                                variant="destructive"
                                                data-expiry={document.expiry}
                                            >
                                                {document.expiry === 'expired'
                                                    ? 'Vencido'
                                                    : 'Vence pronto'}
                                            </Badge>
                                        )}
                                        <Button
                                            size="icon"
                                            variant="ghost"
                                            asChild
                                        >
                                            <a
                                                href={
                                                    downloadDocument([
                                                        ...key,
                                                        document.id,
                                                    ]).url
                                                }
                                                aria-label={`Bajar ${document.title}`}
                                            >
                                                <Download />
                                            </a>
                                        </Button>
                                        <Button
                                            size="icon"
                                            variant="ghost"
                                            onClick={() =>
                                                remove(
                                                    destroyDocument([
                                                        ...key,
                                                        document.id,
                                                    ]).url,
                                                    `¿Quitar «${document.title}»? Se borra el archivo.`,
                                                )
                                            }
                                            aria-label={`Quitar ${document.title}`}
                                        >
                                            <Trash2 />
                                        </Button>
                                    </div>
                                </li>
                            ))}
                        </ul>
                    )}
                    <details className="rounded-lg border p-4">
                        <summary className="cursor-pointer text-sm font-medium">
                            Agregar un documento
                        </summary>
                        <div className="pt-4">
                            <DocumentForm
                                url={storeDocument(key).url}
                                kinds={kinds}
                                limits={limits}
                            />
                        </div>
                    </details>
                </section>
            </div>
        </>
    );
}

function AssignmentForm({
    url,
    method,
    assignment,
    positions,
    condominiums,
    today,
    defaultPosition,
    onDone,
}: {
    url: string;
    method: 'post' | 'put';
    assignment: Assignment | null;
    positions: StaffOption[];
    condominiums: { id: number; name: string }[];
    today: string;
    defaultPosition?: string;
    onDone?: () => void;
}) {
    const form = useForm({
        condominium_id: String(
            assignment?.condominium_id ?? condominiums[0]?.id ?? '',
        ),
        position:
            assignment?.position ??
            defaultPosition ??
            positions[0]?.value ??
            '',
        starts_on: assignment?.starts_on ?? today,
        ends_on: assignment?.ends_on ?? '',
        notes: assignment?.notes ?? '',
    });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.submit(method, url, {
            preserveScroll: true,
            onSuccess: () => {
                if (assignment === null) {
                    form.reset();
                }

                onDone?.();
            },
        });
    };

    return (
        <form onSubmit={submit} className="space-y-4">
            <div className="grid items-start gap-4 sm:grid-cols-2">
                <Field
                    id={`condominium_${assignment?.id ?? 'new'}`}
                    label="Condominio"
                    error={form.errors.condominium_id}
                >
                    {assignment === null ? (
                        <NativeSelect
                            id="condominium_new"
                            value={form.data.condominium_id}
                            onChange={(event) =>
                                form.setData(
                                    'condominium_id',
                                    event.target.value,
                                )
                            }
                        >
                            {condominiums.map((option) => (
                                <option key={option.id} value={option.id}>
                                    {option.name}
                                </option>
                            ))}
                        </NativeSelect>
                    ) : (
                        <p className="py-2 text-sm">{assignment.condominium}</p>
                    )}
                </Field>
                <Field
                    id={`position_${assignment?.id ?? 'new'}`}
                    label="Puesto"
                    error={form.errors.position}
                >
                    <NativeSelect
                        id={`position_${assignment?.id ?? 'new'}`}
                        value={form.data.position}
                        onChange={(event) =>
                            form.setData('position', event.target.value)
                        }
                    >
                        {positions.map((option) => (
                            <option key={option.value} value={option.value}>
                                {option.label}
                            </option>
                        ))}
                    </NativeSelect>
                </Field>
                <Field
                    id={`starts_on_${assignment?.id ?? 'new'}`}
                    label="Desde"
                    error={form.errors.starts_on}
                >
                    <Input
                        id={`starts_on_${assignment?.id ?? 'new'}`}
                        type="date"
                        value={form.data.starts_on}
                        onChange={(event) =>
                            form.setData('starts_on', event.target.value)
                        }
                        required
                    />
                </Field>
                <Field
                    id={`ends_on_${assignment?.id ?? 'new'}`}
                    label="Hasta"
                    hint="Vacío mientras siga trabajando ahí."
                    error={form.errors.ends_on}
                >
                    <Input
                        id={`ends_on_${assignment?.id ?? 'new'}`}
                        type="date"
                        min={form.data.starts_on}
                        value={form.data.ends_on}
                        onChange={(event) =>
                            form.setData('ends_on', event.target.value)
                        }
                    />
                </Field>
            </div>
            <Field
                id={`notes_${assignment?.id ?? 'new'}`}
                label="Notas"
                hint="Por ejemplo: turno noche, o a quién reemplaza."
                error={form.errors.notes}
            >
                <Input
                    id={`notes_${assignment?.id ?? 'new'}`}
                    value={form.data.notes}
                    onChange={(event) =>
                        form.setData('notes', event.target.value)
                    }
                    maxLength={255}
                />
            </Field>
            <div className="flex gap-3">
                <Button type="submit" disabled={form.processing}>
                    {assignment === null ? 'Asignar' : 'Guardar'}
                </Button>
                {onDone && (
                    <Button type="button" variant="outline" onClick={onDone}>
                        Cancelar
                    </Button>
                )}
            </div>
        </form>
    );
}

function DocumentForm({
    url,
    kinds,
    limits,
}: {
    url: string;
    kinds: StaffOption[];
    limits: StaffFileLimits;
}) {
    const form = useForm({
        kind: kinds[0]?.value ?? '',
        title: '',
        expires_on: '',
        file: null as File | null,
    });
    // El campo de archivo no se vacía solo: se vuelve a montar después de agregar.
    const [round, setRound] = useState(0);

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(url, {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                form.reset();
                setRound((value) => value + 1);
            },
        });
    };

    return (
        <form onSubmit={submit} className="space-y-4">
            <div className="grid items-start gap-4 sm:grid-cols-2">
                <Field id="kind" label="Tipo" error={form.errors.kind}>
                    <NativeSelect
                        id="kind"
                        value={form.data.kind}
                        onChange={(event) =>
                            form.setData('kind', event.target.value)
                        }
                    >
                        {kinds.map((option) => (
                            <option key={option.value} value={option.value}>
                                {option.label}
                            </option>
                        ))}
                    </NativeSelect>
                </Field>
                <Field id="title" label="Título" error={form.errors.title}>
                    <Input
                        id="title"
                        value={form.data.title}
                        onChange={(event) =>
                            form.setData('title', event.target.value)
                        }
                        maxLength={120}
                        placeholder="Contrato 2026"
                        required
                    />
                </Field>
                <Field
                    id="expires_on"
                    label="Vence"
                    hint="Si vence, la ficha avisa 30 días antes."
                    error={form.errors.expires_on}
                >
                    <Input
                        id="expires_on"
                        type="date"
                        value={form.data.expires_on}
                        onChange={(event) =>
                            form.setData('expires_on', event.target.value)
                        }
                    />
                </Field>
                <Field
                    id="file"
                    label="Archivo"
                    hint={`PDF o imagen, hasta ${limits.document_max_kb / 1024} MB.`}
                    error={form.errors.file}
                >
                    <Input
                        key={round}
                        id="file"
                        type="file"
                        accept={limits.document_mimes
                            .split(',')
                            .map((ext) => `.${ext}`)
                            .join(',')}
                        onChange={(event) =>
                            form.setData(
                                'file',
                                event.target.files?.[0] ?? null,
                            )
                        }
                        required
                    />
                </Field>
            </div>
            <Button type="submit" disabled={form.processing}>
                Agregar
            </Button>
        </form>
    );
}

StaffShow.layout = (props: {
    member: StaffMember;
    organization: { id: number };
}) => ({
    breadcrumbs: [
        { title: 'Personal', href: start() },
        {
            title: props.member.name,
            href: show([props.organization.id, props.member.id]),
        },
    ],
});
