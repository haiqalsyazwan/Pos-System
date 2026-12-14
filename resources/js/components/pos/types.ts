import type { User } from '@/types/auth';

export type Amount = string | number;
export type Choice = { id: number; name: string };
export type PageData<T> = {
    data: T[];
    current_page: number;
    last_page: number;
    total: number;
    from: number | null;
    to: number | null;
    prev_page_url: string | null;
    next_page_url: string | null;
};
export type Product = Choice & {
    sku: string;
    barcode: string | null;
    image_key: string | null;
    image_url: string | null;
    category_id: number;
    selling_price: Amount;
    cost_price?: Amount;
    stock_quantity: number;
    minimum_stock: number;
    ingredient_unit?: string | null;
    is_active: boolean;
};
export type Shift = {
    id: number;
    status: string;
    opened_at: string;
    closed_at: string | null;
    opening_cash: Amount;
    closing_cash: Amount | null;
    expected_cash: Amount | null;
    cash_difference: Amount | null;
    register: Choice;
    user?: Choice;
    user_id: number;
};
export type Sale = {
    id: number;
    invoice_number: string;
    status: string;
    created_at: string;
    subtotal: Amount;
    discount_amount: Amount;
    tax_amount: Amount;
    total_amount: Amount;
    currency: string | null;
    customer: Choice | null;
    user: Choice;
    notes: string | null;
    reversal_reason: string | null;
    reversed_at: string | null;
};
export type Payment = {
    id: number;
    payment_method: string;
    paid_at: string | null;
    status: string;
    amount: Amount;
    cash_tendered: Amount | null;
    change_given: Amount | null;
    reference_number: string | null;
    sale?: Pick<Sale, 'id' | 'invoice_number' | 'currency'>;
};
export type PosPage = {
    auth: { user: User | null; roles: string[]; permissions: string[] };
    pos: { store: string; currency: string };
    notice: string | null;
    registrationUrl: string | null;
};
