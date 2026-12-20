import { Form, Head } from '@inertiajs/react';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { formatNumber } from '@/lib/format';
import { login } from '@/routes';
import { store } from '@/routes/signup';

type Plan = {
    id: number;
    name: string;
    max_units: number | null;
    price: string;
};

/** X3: una administradora se registra sola, elige el plan y después paga el primer mes. */
export default function OrganizationSignup({
    plans,
    days_to_pay,
    passwordRules,
}: {
    plans: Plan[];
    days_to_pay: number;
    passwordRules: string;
}) {
    return (
        <>
            <Head title="Registrá tu administradora" />
            <Form
                {...store.form()}
                resetOnSuccess={['password', 'password_confirmation']}
                disableWhileProcessing
                className="flex flex-col gap-6"
            >
                {({ processing, errors }) => (
                    <>
                        <fieldset className="grid gap-4">
                            <legend className="mb-2 text-sm font-medium">
                                La administradora
                            </legend>
                            <div className="grid gap-2">
                                <Label htmlFor="organization">Nombre</Label>
                                <Input
                                    id="organization"
                                    name="organization"
                                    required
                                    autoFocus
                                    maxLength={120}
                                    autoComplete="organization"
                                />
                                <InputError message={errors.organization} />
                            </div>
                            <div className="grid gap-4 sm:grid-cols-2">
                                <div className="grid gap-2">
                                    <Label htmlFor="phone">Teléfono</Label>
                                    <Input
                                        id="phone"
                                        name="phone"
                                        type="tel"
                                        required
                                        autoComplete="tel"
                                        placeholder="70012345"
                                    />
                                    <InputError message={errors.phone} />
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="tax_id">
                                        NIT (opcional)
                                    </Label>
                                    <Input
                                        id="tax_id"
                                        name="tax_id"
                                        inputMode="numeric"
                                    />
                                    <InputError message={errors.tax_id} />
                                </div>
                            </div>
                        </fieldset>

                        <fieldset className="grid gap-2">
                            <legend className="mb-2 text-sm font-medium">
                                El plan
                            </legend>
                            {plans.map((plan, index) => (
                                <label
                                    key={plan.id}
                                    className="flex cursor-pointer items-center justify-between gap-3 rounded-lg border p-3 text-sm has-[:checked]:border-primary has-[:checked]:bg-primary/5"
                                >
                                    <span className="flex items-center gap-3">
                                        <input
                                            type="radio"
                                            name="plan_id"
                                            value={plan.id}
                                            defaultChecked={index === 0}
                                            required
                                            className="accent-primary"
                                        />
                                        <span>
                                            <span className="font-medium">
                                                {plan.name}
                                            </span>
                                            <span className="block text-muted-foreground">
                                                {plan.max_units === null
                                                    ? 'Sin tope de viviendas'
                                                    : `Hasta ${formatNumber(plan.max_units)} viviendas`}
                                            </span>
                                        </span>
                                    </span>
                                    <span className="font-medium whitespace-nowrap">
                                        {plan.price}/mes
                                    </span>
                                </label>
                            ))}
                            <InputError message={errors.plan_id} />
                            <p className="text-sm text-muted-foreground">
                                Después pagás el primer mes por QR o por
                                transferencia; tenés {days_to_pay} días. Cuando
                                lo revisemos te damos el alta.
                            </p>
                        </fieldset>

                        <fieldset className="grid gap-4">
                            <legend className="mb-2 text-sm font-medium">
                                Quien responde por la administradora
                            </legend>
                            <div className="grid gap-2">
                                <Label htmlFor="name">Tu nombre</Label>
                                <Input
                                    id="name"
                                    name="name"
                                    required
                                    autoComplete="name"
                                />
                                <InputError message={errors.name} />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="email">Correo</Label>
                                <Input
                                    id="email"
                                    name="email"
                                    type="email"
                                    required
                                    autoComplete="email"
                                />
                                <InputError message={errors.email} />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="password">Contraseña</Label>
                                <PasswordInput
                                    id="password"
                                    name="password"
                                    required
                                    autoComplete="new-password"
                                    passwordrules={passwordRules}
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
                                    passwordrules={passwordRules}
                                />
                                <InputError
                                    message={errors.password_confirmation}
                                />
                            </div>
                        </fieldset>

                        <Button type="submit" className="w-full">
                            {processing && <Spinner />}
                            Registrar la administradora
                        </Button>

                        <div className="text-center text-sm text-muted-foreground">
                            ¿Ya tenés cuenta?{' '}
                            <TextLink href={login()}>Iniciá sesión</TextLink>
                        </div>
                    </>
                )}
            </Form>
        </>
    );
}

OrganizationSignup.layout = {
    title: 'Registrá tu administradora',
    description:
        'Para administradoras que llevan uno o varios condominios en Bolivia.',
};
