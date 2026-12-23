/** FO1: un fondo que se puede usar para pagar un egreso, con su saldo de hoy. */
export type FundOption = {
    id: number;
    name: string;
    balance: number;
    starts_on: string;
};
