import { Head, Link, router, useForm } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import Heading from '@/components/heading';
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
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useTenant } from '@/hooks/use-tenant';
import { formatDateTime } from '@/lib/format';
import {
    destroy,
    index,
    resolve,
    store,
} from '@/routes/condominium/lost-found';
import type { LostFoundPost, LostFoundPrefill, Option } from '@/types';

const TEXTAREA =
    'w-full rounded-md border border-input bg-transparent px-3 py-2 text-base shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 md:text-sm';

/**
 * LF1 (ACC-19): perdidos y encontrados. El contacto es por portería: quien publicó no se muestra a
 * los vecinos.
 */
export default function LostFoundIndex({
    posts,
    kind,
    kinds,
    subjects,
    units,
    resolved_days,
    photo_max_kb,
    prefill,
    can,
}: {
    posts: LostFoundPost[];
    kind: string | null;
    kinds: Option[];
    subjects: Option[];
    units: Option[];
    resolved_days: number;
    photo_max_kb: number;
    prefill: LostFoundPrefill | null;
    can: { create: boolean };
}) {
    const [resolving, setResolving] = useState<LostFoundPost | null>(null);
    const tabs = [{ value: null, label: 'Todos' }, ...kinds];

    return (
        <>
            <Head title="Perdidos y encontrados" />

            <div className="max-w-5xl space-y-6 p-4">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <Heading
                        title="Perdidos y encontrados"
                        description={`Lo que se perdió o se encontró en el condominio. Si algo es tuyo o sabés algo, avisá en portería. Lo resuelto queda ${resolved_days} días.`}
                    />
                    {can.create && (
                        <PostDialog
                            // PV1: se arma de nuevo cuando cambia la mascota (o deja de haberla).
                            key={prefill?.pet_id ?? 'new'}
                            prefill={prefill}
                            kinds={kinds}
                            subjects={subjects}
                            units={units}
                            photoMaxKb={photo_max_kb}
                        />
                    )}
                </div>

                <nav className="flex flex-wrap gap-2" aria-label="Tipo">
                    {tabs.map((tab) => (
                        <Button
                            key={tab.value ?? 'all'}
                            variant={kind === tab.value ? 'default' : 'outline'}
                            size="sm"
                            asChild
                        >
                            <Link
                                href={index({
                                    query: tab.value ? { tipo: tab.value } : {},
                                })}
                                preserveScroll
                            >
                                {tab.label}
                            </Link>
                        </Button>
                    ))}
                </nav>

                {posts.length === 0 ? (
                    <p className="text-muted-foreground">
                        No hay avisos para mostrar.
                    </p>
                ) : (
                    <ul className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                        {posts.map((post) => (
                            <PostCard
                                key={post.id}
                                post={post}
                                onResolve={() => setResolving(post)}
                            />
                        ))}
                    </ul>
                )}
            </div>

            <ResolveDialog
                post={resolving}
                onClose={() => setResolving(null)}
            />
        </>
    );
}

function PostCard({
    post,
    onResolve,
}: {
    post: LostFoundPost;
    onResolve: () => void;
}) {
    const { timezone } = useTenant();
    const resolved = post.status === 'resolved';

    return (
        <li
            data-post={post.kind}
            data-status={post.status}
            className={`flex flex-col overflow-hidden rounded-xl border ${resolved ? 'opacity-70' : ''} ${post.subject === 'child' && !resolved ? 'border-2 border-destructive' : ''}`}
        >
            {post.photo_url && (
                <img
                    src={post.photo_url}
                    alt={post.title}
                    className="aspect-video w-full bg-muted object-cover"
                    loading="lazy"
                />
            )}
            <div className="flex flex-1 flex-col gap-2 p-4">
                <div className="flex flex-wrap gap-2">
                    <Badge
                        variant={
                            post.kind === 'lost' ? 'destructive' : 'secondary'
                        }
                    >
                        {post.kind_label}
                    </Badge>
                    <Badge variant="outline">{post.subject_label}</Badge>
                    {resolved && <Badge variant="outline">Resuelto</Badge>}
                    {post.mine && <Badge variant="outline">Tuyo</Badge>}
                </div>
                <p className="font-semibold">{post.title}</p>
                {post.description && (
                    <p className="text-sm whitespace-pre-line">
                        {post.description}
                    </p>
                )}
                <p className="text-sm text-muted-foreground">
                    {[
                        post.place,
                        post.unit ? `Vivienda ${post.unit}` : null,
                        formatDateTime(post.created_at, timezone),
                        post.user ? `publicó ${post.user}` : null,
                    ]
                        .filter(Boolean)
                        .join(' · ')}
                </p>
                {resolved ? (
                    post.resolution && (
                        <p className="text-sm">{post.resolution}</p>
                    )
                ) : (
                    <p className="text-sm font-medium">
                        ¿Es tuyo o sabés algo? Avisá en portería.
                    </p>
                )}
                {(post.can.resolve || post.can.remove) && (
                    <div className="mt-auto flex flex-wrap gap-2 pt-2">
                        {post.can.resolve && (
                            <Button size="sm" onClick={onResolve}>
                                Resuelto
                            </Button>
                        )}
                        {post.can.remove && (
                            <Button
                                size="sm"
                                variant="outline"
                                onClick={() => {
                                    if (
                                        confirm(
                                            `¿Sacar «${post.title}» del tablón?`,
                                        )
                                    ) {
                                        router.delete(destroy(post.id).url, {
                                            preserveScroll: true,
                                        });
                                    }
                                }}
                            >
                                Sacar
                            </Button>
                        )}
                    </div>
                )}
            </div>
        </li>
    );
}

function PostDialog({
    prefill,
    kinds,
    subjects,
    units,
    photoMaxKb,
}: {
    prefill: LostFoundPrefill | null;
    kinds: Option[];
    subjects: Option[];
    units: Option[];
    photoMaxKb: number;
}) {
    // PV1: desde una mascota, el aviso se abre ya cargado.
    const [open, setOpen] = useState(prefill !== null);
    const form = useForm<{
        kind: string;
        subject: string;
        title: string;
        description: string;
        place: string;
        show_unit: boolean;
        unit_id: string;
        photo: File | null;
        pet_id: number | null;
    }>({
        kind: prefill?.kind ?? 'lost',
        subject: prefill?.subject ?? 'pet',
        title: prefill?.title ?? '',
        description: prefill?.description ?? '',
        place: '',
        show_unit: prefill?.show_unit ?? false,
        unit_id: prefill?.show_unit
            ? prefill.unit_id
            : units.length === 1
              ? units[0].value
              : '',
        photo: null,
        pet_id: prefill?.pet_id ?? null,
    });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(store().url, {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                form.reset();
                setOpen(false);
            },
        });
    };

    return (
        <Dialog
            open={open}
            onOpenChange={(next) => {
                setOpen(next);

                if (!next) {
                    form.clearErrors();
                }
            }}
        >
            <DialogTrigger asChild>
                <Button>
                    <Plus />
                    Publicar
                </Button>
            </DialogTrigger>
            <DialogContent className="max-h-[90svh] overflow-y-auto">
                <form onSubmit={submit} className="space-y-4">
                    <DialogHeader>
                        <DialogTitle>Publicar un aviso</DialogTitle>
                        <DialogDescription>
                            Lo ven todos los vecinos. Tu nombre no aparece: el
                            contacto es por portería.
                        </DialogDescription>
                    </DialogHeader>

                    <div className="grid gap-4 sm:grid-cols-2">
                        <Field
                            id="kind"
                            label="Qué pasó"
                            error={form.errors.kind}
                        >
                            <NativeSelect
                                id="kind"
                                value={form.data.kind}
                                onChange={(event) =>
                                    form.setData('kind', event.target.value)
                                }
                            >
                                {kinds.map((item) => (
                                    <option key={item.value} value={item.value}>
                                        {item.label}
                                    </option>
                                ))}
                            </NativeSelect>
                        </Field>
                        <Field
                            id="subject"
                            label="Qué es"
                            error={form.errors.subject}
                        >
                            <NativeSelect
                                id="subject"
                                value={form.data.subject}
                                onChange={(event) =>
                                    form.setData('subject', event.target.value)
                                }
                            >
                                {subjects.map((item) => (
                                    <option key={item.value} value={item.value}>
                                        {item.label}
                                    </option>
                                ))}
                            </NativeSelect>
                        </Field>
                    </div>

                    {form.data.subject === 'child' && (
                        <p className="rounded-md border border-destructive/40 bg-destructive/5 p-3 text-sm">
                            Con un menor se le avisa al instante a todo el
                            condominio. Si es una emergencia, activá también la
                            alarma.
                        </p>
                    )}

                    <Field id="title" label="Título" error={form.errors.title}>
                        <Input
                            id="title"
                            value={form.data.title}
                            onChange={(event) =>
                                form.setData('title', event.target.value)
                            }
                            maxLength={80}
                            placeholder="Perro salchicha marrón, con collar rojo"
                            autoComplete="off"
                            required
                        />
                    </Field>
                    <Field
                        id="description"
                        label="Descripción (opcional)"
                        error={form.errors.description}
                    >
                        <textarea
                            id="description"
                            value={form.data.description}
                            onChange={(event) =>
                                form.setData('description', event.target.value)
                            }
                            rows={3}
                            maxLength={500}
                            className={TEXTAREA}
                        />
                    </Field>
                    <Field
                        id="place"
                        label="Dónde (opcional)"
                        error={form.errors.place}
                    >
                        <Input
                            id="place"
                            value={form.data.place}
                            onChange={(event) =>
                                form.setData('place', event.target.value)
                            }
                            maxLength={120}
                            placeholder="Jardín del bloque B"
                            autoComplete="off"
                        />
                    </Field>
                    <Field
                        id="photo"
                        label="Foto (opcional)"
                        error={form.errors.photo}
                        hint={`JPG, PNG o WebP, hasta ${Math.round(photoMaxKb / 1024)} MB.`}
                    >
                        {prefill?.photo_url && form.data.photo === null && (
                            <div className="flex items-center gap-3">
                                <img
                                    src={prefill.photo_url}
                                    alt=""
                                    className="size-14 rounded-md object-cover"
                                />
                                <p className="text-sm text-muted-foreground">
                                    Va la foto de la mascota. Podés elegir otra.
                                </p>
                            </div>
                        )}
                        <Input
                            id="photo"
                            type="file"
                            accept="image/jpeg,image/png,image/webp"
                            onChange={(event) =>
                                form.setData(
                                    'photo',
                                    event.target.files?.[0] ?? null,
                                )
                            }
                        />
                    </Field>

                    {units.length > 0 && (
                        <div className="space-y-3">
                            <div className="flex items-center gap-2">
                                <Checkbox
                                    id="show_unit"
                                    checked={form.data.show_unit}
                                    onCheckedChange={(checked) =>
                                        form.setData(
                                            'show_unit',
                                            checked === true,
                                        )
                                    }
                                />
                                <Label htmlFor="show_unit">
                                    Mostrar mi vivienda
                                </Label>
                            </div>
                            {form.data.show_unit && units.length > 1 && (
                                <Field
                                    id="unit_id"
                                    label="Vivienda"
                                    error={form.errors.unit_id}
                                >
                                    <NativeSelect
                                        id="unit_id"
                                        value={form.data.unit_id}
                                        onChange={(event) =>
                                            form.setData(
                                                'unit_id',
                                                event.target.value,
                                            )
                                        }
                                    >
                                        <option value="">Elegí una</option>
                                        {units.map((unit) => (
                                            <option
                                                key={unit.value}
                                                value={unit.value}
                                            >
                                                {unit.label}
                                            </option>
                                        ))}
                                    </NativeSelect>
                                </Field>
                            )}
                            {form.errors.unit_id && units.length === 1 && (
                                <p className="text-sm text-destructive">
                                    {form.errors.unit_id}
                                </p>
                            )}
                        </div>
                    )}

                    <DialogFooter>
                        <Button type="submit" disabled={form.processing}>
                            Publicar
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

function ResolveDialog({
    post,
    onClose,
}: {
    post: LostFoundPost | null;
    onClose: () => void;
}) {
    const form = useForm({ resolution: '' });

    const submit = (event: FormEvent) => {
        event.preventDefault();

        if (post === null) {
            return;
        }

        form.post(resolve(post.id).url, {
            preserveScroll: true,
            onSuccess: () => {
                form.reset();
                onClose();
            },
        });
    };

    return (
        <Dialog
            open={post !== null}
            onOpenChange={(next) => {
                if (!next) {
                    form.clearErrors();
                    onClose();
                }
            }}
        >
            <DialogContent>
                <form onSubmit={submit} className="space-y-4">
                    <DialogHeader>
                        <DialogTitle>Marcar como resuelto</DialogTitle>
                        <DialogDescription>
                            {post?.title}. Queda unos días en el tablón como
                            resuelto.
                        </DialogDescription>
                    </DialogHeader>
                    <Field
                        id="resolution"
                        label="Qué pasó (opcional)"
                        error={form.errors.resolution}
                    >
                        <Input
                            id="resolution"
                            value={form.data.resolution}
                            onChange={(event) =>
                                form.setData('resolution', event.target.value)
                            }
                            maxLength={200}
                            placeholder="Lo retiró su dueño en portería"
                            autoComplete="off"
                        />
                    </Field>
                    <DialogFooter>
                        <Button type="submit" disabled={form.processing}>
                            Marcar resuelto
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

LostFoundIndex.layout = {
    breadcrumbs: [{ title: 'Perdidos y encontrados', href: index() }],
};
