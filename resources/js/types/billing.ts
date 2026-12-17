/** E1: cuenta de cobranza (EXPEN, EXTRA, AGUA…). */
export type Account = {
    id: number;
    code: string;
    name: string;
    type: 'income' | 'expense';
    type_label: string;
    is_system: boolean;
    is_active: boolean;
};
