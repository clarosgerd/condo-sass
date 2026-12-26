/** PV1 (ACC-20): una mascota de una vivienda. */
export type UnitPet = {
    id: number;
    unit_id: number;
    unit: string | null;
    name: string;
    species: 'dog' | 'cat' | 'other';
    species_label: string;
    description: string | null;
    photo_url: string | null;
    can: { update: boolean; delete: boolean };
};

/** PV1 (ACC-20): un vehículo de una vivienda. */
export type UnitVehicle = {
    id: number;
    unit_id: number;
    unit: string | null;
    plate: string;
    kind: 'car' | 'motorcycle' | 'other';
    kind_label: string;
    description: string | null;
    can: { update: boolean; delete: boolean };
};

/** PV1: «Se perdió» desde una mascota abre el aviso de perdidos ya cargado. */
export type LostFoundPrefill = {
    pet_id: number;
    kind: string;
    subject: string;
    title: string;
    description: string | null;
    show_unit: boolean;
    unit_id: string;
    photo_url: string | null;
};
