import { Head, Link, useForm } from '@inertiajs/react';
import { Pencil } from 'lucide-react';
import { useState } from 'react';
import type { PageData, Payment } from '@/components/pos/types';
import {
    dateTime,
    Empty,
    FormErrors,
    Modal,
    PageHeading,
    Pagination,
    Status,
    Table,
    titleCase,
    usePos,
} from '@/components/pos/ui';

function ReferenceEditor({
    payment,
    close,
}: {
    payment: Payment;
    close: () => void;
}) {
    const form = useForm({ reference_number: payment.reference_number || '' });
    return (
        <Modal open close={close} title="Edit payment reference">
            <form
                className="pos-form"
                onSubmit={(event) => {
                    event.preventDefault();
                    form.patch(`/payments/${payment.id}`, {
                        onSuccess: close,
                        preserveScroll: true,
                    });
                }}
            >
                <label>
                    Reference number
                    <input
                        maxLength={100}
                        value={form.data.reference_number}
                        onChange={(event) =>
                            form.setData('reference_number', event.target.value)
                        }
                    />
                </label>
                <FormErrors errors={form.errors} />
                <button
                    className="pos-button pos-primary"
                    disabled={form.processing}
                >
                    Save reference
                </button>
            </form>
        </Modal>
    );
}

export default function Payments({
    payments,
}: {
    payments: PageData<Payment>;
}) {
    const { format, can, pos } = usePos();
    const [editing, setEditing] = useState<Payment | null>(null);

    return (
        <>
            <Head title="Payments" />
            <div className="pos-content">
                <PageHeading
                    title="Payments"
                    description="Review recorded tenders and reversals."
                />
                <section className="pos-surface">
                    {payments.data.length ? (
                        <Table
                            headers={[
                                'Receipt',
                                'Paid at',
                                'Method',
                                'Reference',
                                'Status',
                                'Amount',
                                '',
                            ]}
                        >
                            {payments.data.map((payment) => (
                                <tr key={payment.id}>
                                    <td>
                                        {payment.sale && can('view sales') ? (
                                            <Link
                                                className="pos-text-link"
                                                href={`/sales/${payment.sale.id}`}
                                            >
                                                {payment.sale.invoice_number}
                                            </Link>
                                        ) : (
                                            payment.sale?.invoice_number
                                        )}
                                    </td>
                                    <td>{dateTime(payment.paid_at)}</td>
                                    <td>{titleCase(payment.payment_method)}</td>
                                    <td>{payment.reference_number || '—'}</td>
                                    <td>
                                        <Status value={payment.status} />
                                    </td>
                                    <td>
                                        {format(
                                            payment.amount,
                                            payment.sale?.currency ||
                                                pos.currency,
                                        )}
                                    </td>
                                    <td>
                                        {can('manage payments') && (
                                            <button
                                                type="button"
                                                className="pos-icon-button"
                                                aria-label="Edit payment reference"
                                                onClick={() =>
                                                    setEditing(payment)
                                                }
                                            >
                                                <Pencil size={15} />
                                            </button>
                                        )}
                                    </td>
                                </tr>
                            ))}
                        </Table>
                    ) : (
                        <Empty title="No payments recorded" />
                    )}
                    <Pagination data={payments} />
                </section>
            </div>
            {editing && (
                <ReferenceEditor
                    payment={editing}
                    close={() => setEditing(null)}
                />
            )}
        </>
    );
}
