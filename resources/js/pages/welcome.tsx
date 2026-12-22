import { Head, Link, usePage } from '@inertiajs/react';
import AppLogoIcon from '@/components/app-logo-icon';
import { Button } from '@/components/ui/button';
import { dashboard, login } from '@/routes';
import { create as signup } from '@/routes/signup';

/**
 * D1: portada provisional, con la marca propia. La página comercial llega más adelante.
 */
export default function Welcome() {
    const { auth, name } = usePage().props;

    return (
        <>
            <Head title="Inicio" />
            <div className="flex min-h-screen flex-col bg-background text-foreground">
                <header className="flex items-center justify-between px-6 py-4">
                    <div className="flex items-center gap-2 font-semibold">
                        <span className="flex size-8 items-center justify-center rounded-md bg-primary text-primary-foreground">
                            <AppLogoIcon className="size-5 fill-current" />
                        </span>
                        {name}
                    </div>
                    <nav className="flex gap-2">
                        {auth.user ? (
                            <Button asChild>
                                <Link href={dashboard()}>Entrar al panel</Link>
                            </Button>
                        ) : (
                            <>
                                <Button variant="ghost" asChild>
                                    <Link href={login()}>Ingresar</Link>
                                </Button>
                                <Button asChild>
                                    <Link href={signup()}>
                                        Registrá tu administradora
                                    </Link>
                                </Button>
                            </>
                        )}
                    </nav>
                </header>

                <main className="mx-auto flex w-full max-w-3xl flex-1 flex-col justify-center gap-6 px-6 py-16">
                    <h1 className="text-4xl font-semibold tracking-tight text-balance">
                        La administración de tus condominios, en un solo lugar.
                    </h1>
                    <p className="text-lg text-muted-foreground">
                        Viviendas, residentes, cobranza de expensas, accesos y
                        reservas para administradoras que llevan varios
                        condominios.
                    </p>
                    <div>
                        <Button size="lg" asChild>
                            <Link href={auth.user ? dashboard() : login()}>
                                {auth.user ? 'Entrar al panel' : 'Ingresar'}
                            </Link>
                        </Button>
                    </div>
                </main>
            </div>
        </>
    );
}
