import { Head, Link } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import type { PageData, Sale } from '@/components/pos/types';
import {
    dateTime,
    Empty,
    PageHeading,
    Pagination,
    SearchBox,
    Status,
    Table,
    usePos,
} from '@/components/pos/ui';

export default function Sales({
    sales,
    filters,
}: {
    sales: PageData<Sale>;
    filters: { q: string };
}) {
    const { format, can, pos } = usePos();

    return (
        <>
            <Head title="Sales" />
            <div className="pos-content">
                <PageHeading
                    title="Sales"
                    description="Review completed sales, receipts, and reversals."
                    action={
                        can('create sales') &&
                        can('create payments') &&
                        can('view products') && (
                            <Link
                                href="/checkout"
                                className="pos-button pos-primary"
                            >
                                <Plus size={17} /> New sale
                            </Link>
                        )
                    }
                />
                <section className="pos-surface">
                    <div className="pos-surface-heading">
                        <SearchBox
                            url="/sales"
                            initial={filters.q}
                            placeholder="Search receipt or customer…"
                        />
                    </div>
                    {sales.data.length ? (
                        <Table
                            headers={[
                                'Receipt',
                                'Date',
                                'Cashier',
                                'Customer',
                                'Status',
                                'Total',
                            ]}
                        >
                            {sales.data.map((sale) => (
                                <tr key={sale.id}>
                                    <td>
                                        <Link
                                            href={`/sales/${sale.id}`}
                                            className="pos-text-link"
                                        >
                                            {sale.invoice_number}
                                        </Link>
                                    </td>
                                    <td>{dateTime(sale.created_at)}</td>
                                    <td>{sale.user.name}</td>
                                    <td>{sale.customer?.name || 'Walk-in'}</td>
                                    <td>
                                        <Status value={sale.status} />
                                    </td>
                                    <td>
                                        {format(
                                            sale.total_amount,
                                            sale.currency || pos.currency,
                                        )}
                                    </td>
                                </tr>
                            ))}
                        </Table>
                    ) : (
                        <Empty title="No sales found">
                            {filters.q
                                ? 'Try a different receipt number or customer name.'
                                : 'Receipts appear here after checkout.'}
                        </Empty>
                    )}
                    <Pagination data={sales} />
                </section>
            </div>
        </>
    );
}
