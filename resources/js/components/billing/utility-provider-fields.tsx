import { CheckboxField } from '@/components/tenancy/checkbox-field';
import { Field } from '@/components/tenancy/field';
import { NativeSelect } from '@/components/tenancy/native-select';
import { Input } from '@/components/ui/input';
import type {
    UtilityProviderOptions,
    UtilityProviderRow,
} from '@/types/utilities';

/** SC2 (doc 23): los datos de una empresa del catálogo, para crearla o editarla. */
export function UtilityProviderFields({
    provider,
    options,
    errors,
}: {
    provider?: UtilityProviderRow;
    options: UtilityProviderOptions;
    errors: Partial<Record<string, string>>;
}) {
    return (
        <>
            <div className="grid gap-6 sm:grid-cols-2">
                <Field
                    id="name"
                    label="Nombre corto"
                    hint="El que se ve en Medidores, por ejemplo CRE o ELAPAS."
                    error={errors.name}
                >
                    <Input
                        id="name"
                        name="name"
                        defaultValue={provider?.name}
                        required
                        maxLength={60}
                    />
                </Field>

                <Field id="nit" label="NIT" hint="Opcional." error={errors.nit}>
                    <Input
                        id="nit"
                        name="nit"
                        inputMode="numeric"
                        defaultValue={provider?.nit ?? ''}
                        maxLength={20}
                    />
                </Field>
            </div>

            <Field
                id="legal_name"
                label="Razón social"
                error={errors.legal_name}
            >
                <Input
                    id="legal_name"
                    name="legal_name"
                    defaultValue={provider?.legal_name}
                    required
                    maxLength={150}
                />
            </Field>

            <div className="grid gap-6 sm:grid-cols-2">
                <Field id="city" label="Ciudad" error={errors.city}>
                    <NativeSelect
                        id="city"
                        name="city"
                        defaultValue={provider?.city ?? ''}
                        required
                    >
                        <option value="" disabled>
                            Elegí la ciudad
                        </option>
                        {options.cities.map((city) => (
                            <option key={city.value} value={city.value}>
                                {city.label}
                            </option>
                        ))}
                    </NativeSelect>
                </Field>

                <Field
                    id="service_type"
                    label="Servicio"
                    hint="La unidad sale del servicio: kWh para la luz, m³ para el agua y el gas."
                    error={errors.service_type}
                >
                    <NativeSelect
                        id="service_type"
                        name="service_type"
                        defaultValue={provider?.service_type ?? ''}
                        required
                    >
                        <option value="" disabled>
                            Elegí el servicio
                        </option>
                        {options.services.map((service) => (
                            <option key={service.value} value={service.value}>
                                {service.label}
                            </option>
                        ))}
                    </NativeSelect>
                </Field>
            </div>

            <Field
                id="supply_label"
                label="Nombre del número de suministro"
                hint="Como figura en la factura: NUS, Código fijo, Nro. de cuenta…"
                error={errors.supply_label}
            >
                <Input
                    id="supply_label"
                    name="supply_label"
                    defaultValue={provider?.supply_label}
                    required
                    maxLength={60}
                />
            </Field>

            <Field
                id="keywords"
                label="Palabras clave"
                hint="Una por línea. Sirven para reconocer la factura cuando no trae el NIT. El nombre va siempre; si lo dejás vacío, se usan el nombre y la razón social."
                error={errors.keywords}
            >
                <textarea
                    id="keywords"
                    name="keywords"
                    rows={3}
                    defaultValue={provider?.keywords.join('\n') ?? ''}
                    maxLength={600}
                    className="w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs"
                />
            </Field>

            <CheckboxField
                id="is_active"
                label="Activa"
                hint="Una desactivada no se ofrece en Medidores; los medidores que ya la tienen la conservan."
                defaultChecked={provider?.is_active ?? true}
            />
        </>
    );
}
