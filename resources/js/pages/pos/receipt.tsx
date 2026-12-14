import { Head, Link } from '@inertiajs/react';
import { ArrowLeft, Plus, Printer } from 'lucide-react';
import { useState } from 'react';
import ActionDialog from '@/components/pos/action-dialog';
import type { Amount, Payment, Sale, Shift } from '@/components/pos/types';
import {
    dateTime,
    PageHeading,
    Status,
    Table,
    titleCase,
    usePos,
} from '@/components/pos/ui';

type Item = {
    id: number;
    product_name: string | null;
    product_sku: string | null;
    product: { name: string; sku: string };
    quantity: number;
    unit_price: Amount;
    subtotal: Amount;
};
type Receipt = Sale & {
    payments: Payment[];
    items: Item[];
    shift: Shift | null;
};

export default function ReceiptPage({
    sale,
    canCancel,
    canRefund,
}: {
    sale: Receipt;
    canCancel: boolean;
    canRefund: boolean;
}) {
    const { can, pos, format } = usePos();
    const [action, setAction] = useState<'refund' | 'cancel' | null>(null);
    const currency = sale.currency || pos.currency;
    const showMoney = (value: Amount) => format(value, currency);

    return (
        <>
            <Head title="Receipt" />
            <div className="pos-content">
                <div className="pos-no-print">
                    <Link className="pos-button" href="/sales">
                        <ArrowLeft size={16} /> Sales
                    </Link>
                </div>
                <div className="pos-no-print">
                    <PageHeading
                        title="Sale receipt"
                        description={sale.invoice_number}
                        action={
                            <>
                                <button
                                    type="button"
                                    className="pos-button"
                                    onClick={() => window.print()}
                                >
                                    <Printer size={17} /> Print receipt
                                </button>
                                {can('create sales') &&
                                    can('create payments') &&
                                    can('view products') && (
                                        <Link
                                            href="/checkout"
                                            className="pos-button pos-primary"
                                        >
                                            <Plus size={17} /> New sale
                                        </Link>
                                    )}
                            </>
                        }
                    />
                </div>
                <article className="pos-surface pos-receipt">
                    <div className="pos-receipt-top">
                        <div>
                            <h2 className="text-xl font-bold">{pos.store}</h2>
                            <p className="pos-muted">{sale.invoice_number}</p>
                        </div>
                        <Status value={sale.status} />
                    </div>
                    <dl className="pos-receipt-meta">
                        <div>
                            <dt>Date</dt>
                            <dd>{dateTime(sale.created_at)}</dd>
                        </div>
                        <div>
                            <dt>Cashier</dt>
                            <dd>{sale.user.name}</dd>
                        </div>
                        <div>
                            <dt>Customer</dt>
                            <dd>{sale.customer?.name || 'Walk-in'}</dd>
                        </div>
                        {sale.shift && (
                            <div>
                                <dt>Register</dt>
                                <dd>{sale.shift.register.name}</dd>
                            </div>
                        )}
                    </dl>
                    <Table headers={['Item', 'Qty', 'Unit price', 'Amount']}>
                        {sale.items.map((item) => (
                            <tr key={item.id}>
                                <td>
                                    <strong>
                                        {item.product_name || item.product.name}
                                    </strong>
                                    <small>
                                        {item.product_sku || item.product.sku}
                                    </small>
                                </td>
                                <td>{item.quantity}</td>
                                <td>{showMoney(item.unit_price)}</td>
                                <td>{showMoney(item.subtotal)}</td>
                            </tr>
                        ))}
                    </Table>
                    <dl className="pos-receipt-totals">
                        <div>
                            <dt>Subtotal</dt>
                            <dd>{showMoney(sale.subtotal)}</dd>
                        </div>
                        {Number(sale.discount_amount) !== 0 && (
                            <div>
                                <dt>Discount</dt>
                                <dd>{showMoney(sale.discount_amount)}</dd>
                            </div>
                        )}
                        <div>
                            <dt>Tax</dt>
                            <dd>{showMoney(sale.tax_amount)}</dd>
                        </div>
                        <div>
                            <dt>Total</dt>
                            <dd>
                                <strong>{showMoney(sale.total_amount)}</strong>
                            </dd>
                        </div>
                    </dl>
                    {!!sale.payments.length && (
                        <div className="pos-note">
                            {sale.payments.map((payment) => (
                                <div key={payment.id}>
                                    <strong>
                                        {titleCase(payment.payment_method)} ·{' '}
                                        {showMoney(payment.amount)}
                                    </strong>
                                    {payment.cash_tendered !== null && (
                                        <>
                                            {' '}
                                            · Received{' '}
                                            {showMoney(payment.cash_tendered)} ·
                                            Change{' '}
                                            {showMoney(
                                                payment.change_given ?? 0,
                                            )}
                                        </>
                                    )}
                                    {payment.reference_number && (
                                        <> · Ref. {payment.reference_number}</>
                                    )}
                                </div>
                            ))}
                        </div>
                    )}
                    {sale.notes && <p className="pos-note">{sale.notes}</p>}
                    {sale.reversal_reason && (
                        <p className="pos-note">
                            {titleCase(sale.status)}{' '}
                            {dateTime(sale.reversed_at)} ·{' '}
                            {sale.reversal_reason}
                        </p>
                    )}
                </article>
                {sale.status === 'completed' && (canCancel || canRefund) && (
                    <div className="pos-actions pos-no-print">
                        {canRefund && (
                            <button
                                type="button"
                                className="pos-button"
                                onClick={() => setAction('refund')}
                            >
                                Refund sale
                            </button>
                        )}
                        {canCancel && (
                            <button
                                type="button"
                                className="pos-button pos-danger"
                                onClick={() => setAction('cancel')}
                            >
                                Cancel sale
                            </button>
                        )}
                    </div>
                )}
            </div>
            {action && (
                <ActionDialog
                    action={`/sales/${sale.id}/${action}`}
                    close={() => setAction(null)}
                    title={`${titleCase(action)} this sale?`}
                    description="This records a full payment reversal. Stock is restored for regular products. Ingredients used for prepared items stay deducted. Return the customer’s funds using the original payment method."
                    button={`${titleCase(action)} sale`}
                    reason
                    danger
                />
            )}
        </>
    );
}
