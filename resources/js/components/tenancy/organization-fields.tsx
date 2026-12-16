import { Input } from '@/components/ui/input';
import { Field } from '@/components/tenancy/field';
import { NativeSelect } from '@/components/tenancy/native-select';
import { formatNumber } from '@/lib/format';
import type { Organization, PlanOption } from '@/types';

export function OrganizationFields({
    organization,
    plans,
    errors,
}: {
    organization?: Organization;
    plans: PlanOption[];
    errors: Partial<Record<string, string>>;
}) {
    return (
        <>
            <Field id="name" label="Nombre" error={errors.name}>
                <Input
                    id="name"
                    name="name"
                    defaultValue={organization?.name}
                    required
                    maxLength={120}
                />
            </Field>

            <div className="grid gap-6 sm:grid-cols-2">
                <Field
                    id="country"
                    label="País (código ISO)"
                    error={errors.country}
                >
                    <Input
                        id="country"
                        name="country"
                        defaultValue={organization?.country ?? 'BO'}
                        required
                        minLength={2}
                        maxLength={2}
                        className="uppercase"
                    />
                </Field>

                <Field id="plan_id" label="Plan" error={errors.plan_id}>
                    <NativeSelect
                        id="plan_id"
                        name="plan_id"
                        defaultValue={organization?.plan_id ?? ''}
                    >
                        <option value="">Sin plan</option>
                        {plans.map((plan) => (
                            <option key={plan.id} value={plan.id}>
                                {plan.name} ·{' '}
                                {plan.max_units === null
                                    ? 'sin tope'
                                    : `hasta ${formatNumber(plan.max_units)} viviendas`}
                                {plan.is_active ? '' : ' (desactivado)'}
                            </option>
                        ))}
                    </NativeSelect>
                </Field>
            </div>

            <Field
                id="contact_email"
                label="Correo de contacto"
                error={errors.contact_email}
            >
                <Input
                    id="contact_email"
                    name="contact_email"
                    type="email"
                    defaultValue={organization?.contact_email ?? ''}
                />
            </Field>
        </>
    );
}
