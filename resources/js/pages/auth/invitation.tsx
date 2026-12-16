import { Form, Head, Link } from '@inertiajs/react';
import InvitationAcceptanceController from '@/actions/App/Modules/Tenancy/Http/Controllers/InvitationAcceptanceController';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { login, logout } from '@/routes';

type Invitation = {
    token: string;
    email: string;
    condominium: string;
    role: string;
    unit: string | null;
    status: 'pending' | 'accepted' | 'expired';
    expires_at: string;
};

type Mode = 'register' | 'login' | 'accept' | 'mismatch';

export default function InvitationPage({
    invitation,
    mode,
    currentEmail,
}: {
    invitation: Invitation;
    mode: Mode;
    currentEmail: string | null;
}) {
    // Wayfinder tipa {invitationToken} como id del modelo (lo resuelve un Route::bind); en la URL
    // va el token del enlace, que es texto.
    const token = invitation.token as unknown as number;

    const as = invitation.unit
        ? `${invitation.role.toLowerCase()} de ${invitation.unit}`
        : invitation.role.toLowerCase();

    return (
        <>
            <Head title={`Invitación a ${invitation.condominium}`} />

            <div className="flex flex-col gap-6 text-center">
                <p className="text-sm text-muted-foreground">
                    Te invitaron a{' '}
                    <strong className="text-foreground">
                        {invitation.condominium}
                    </strong>{' '}
                    como <strong className="text-foreground">{as}</strong>.
                </p>

                {invitation.status === 'accepted' && (
                    <>
                        <p className="text-sm">
                            Esta invitación ya fue aceptada.
                        </p>
                        <Button asChild>
                            <Link href={login()}>Iniciar sesión</Link>
                        </Button>
                    </>
                )}

                {invitation.status === 'expired' && (
                    <p className="text-sm">
                        Esta invitación venció. Pedile a la administración que
                        te la reenvíe.
                    </p>
                )}

                {invitation.status === 'pending' && mode === 'register' && (
                    <Form
                        {...InvitationAcceptanceController.register.form(token)}
                        resetOnSuccess={['password', 'password_confirmation']}
                        className="flex flex-col gap-4 text-left"
                    >
                        {({ processing, errors }) => (
                            <>
                                <div className="grid gap-2">
                                    <Label htmlFor="email">Correo</Label>
                                    <Input
                                        id="email"
                                        value={invitation.email}
                                        disabled
                                        readOnly
                                    />
                                    <InputError message={errors.email} />
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="name">Tu nombre</Label>
                                    <Input
                                        id="name"
                                        name="name"
                                        required
                                        autoFocus
                                        autoComplete="name"
                                    />
                                    <InputError message={errors.name} />
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="password">Contraseña</Label>
                                    <PasswordInput
                                        id="password"
                                        name="password"
                                        required
                                        autoComplete="new-password"
                                    />
                                    <InputError message={errors.password} />
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="password_confirmation">
                                        Repetí la contraseña
                                    </Label>
                                    <PasswordInput
                                        id="password_confirmation"
                                        name="password_confirmation"
                                        required
                                        autoComplete="new-password"
                                    />
                                </div>
                                <InputError message={errors.invitation} />
                                <Button disabled={processing}>
                                    Crear mi cuenta y entrar
                                </Button>
                            </>
                        )}
                    </Form>
                )}

                {invitation.status === 'pending' && mode === 'login' && (
                    <>
                        <p className="text-sm">
                            Ya tenés una cuenta con{' '}
                            <strong>{invitation.email}</strong>. Iniciá sesión y
                            volvés aquí para aceptar.
                        </p>
                        <Button asChild>
                            <Link href={login()}>Iniciar sesión</Link>
                        </Button>
                    </>
                )}

                {invitation.status === 'pending' && mode === 'accept' && (
                    <Form
                        {...InvitationAcceptanceController.accept.form(token)}
                    >
                        {({ processing, errors }) => (
                            <div className="flex flex-col gap-2">
                                <Button
                                    disabled={processing}
                                    className="w-full"
                                >
                                    Aceptar la invitación
                                </Button>
                                <InputError message={errors.invitation} />
                            </div>
                        )}
                    </Form>
                )}

                {invitation.status === 'pending' && mode === 'mismatch' && (
                    <>
                        <p className="text-sm">
                            La invitación es para{' '}
                            <strong>{invitation.email}</strong>, pero entraste
                            como <strong>{currentEmail}</strong>. Cerrá sesión y
                            entrá con el correo invitado.
                        </p>
                        <Button variant="outline" asChild>
                            <Link href={logout()} method="post" as="button">
                                Cerrar sesión
                            </Link>
                        </Button>
                    </>
                )}
            </div>
        </>
    );
}

InvitationPage.layout = {
    title: 'Invitación',
    description: 'Unite a tu condominio',
};
