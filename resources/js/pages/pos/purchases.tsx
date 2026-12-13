import { Head, Link } from '@inertiajs/react';
import { ArrowLeft, Plus } from 'lucide-react';
import type { Amount, Choice, PageData } from '@/components/pos/types';
import {
    Empty,
    PageHeading,
    Pagination,
    Status,
    Table,
    usePos,
} from '@/components/pos/ui';

type Purchase = {
    id: number;
    purchase_number: string;
    purchase_date: string;
    status: string;
    supplier: Choice;
    total_amount: Amount;
    ordered_units: number | null;
    received_units: number | null;
};

export default function Purchases({
    purchases,
    supplier,
}: {
    purchases: PageData<Purchase>;
    supplier: (Choice & { company_name: string | null }) | null;
}) {
    const { can, format } = usePos();
    const title = supplier?.name ?? 'Purchases';

    return (
        <>
            <Head title={supplier ? `${title} · Order history` : title} />
            <div className="pos-content">
                {supplier && (
                    <div>
                        <Link href="/catalog/suppliers" className="pos-button">
                            <ArrowLeft size={16} /> Suppliers
                        </Link>
                    </div>
                )}
                <PageHeading
                    title={title}
                    description={
                        supplier
                            ? [supplier.company_name, 'Purchase order history']
                                  .filter(Boolean)
                                  .join(' · ')
                            : 'Create supplier orders and receive goods into stock.'
                    }
                    action={
                        !supplier &&
                        can('create purchases') && (
                            <Link
                                href="/purchases/create"
                                className="pos-button pos-primary"
                            >
                                <Plus size={17} /> New purchase
                            </Link>
                        )
                    }
                />
                <section className="pos-surface">
                    {purchases.data.length ? (
                        <Table
                            headers={[
                                'Order',
                                ...(supplier ? [] : ['Supplier']),
                                'Purchase date',
                                'Status',
                                'Ordered',
                                'Received',
                                'Outstanding',
                                'Total',
                            ]}
                        >
                            {purchases.data.map((purchase) => (
                                <tr key={purchase.id}>
                                    <td>
                                        <Link
                                            href={`/purchases/${purchase.id}`}
                                            className="pos-text-link"
                                        >
                                            {purchase.purchase_number}
                                        </Link>
                                    </td>
                                    {!supplier && (
                                        <td>
                                            {can('view suppliers') ? (
                                                <Link
                                                    href={`/catalog/suppliers/${purchase.supplier.id}/purchases`}
                                                    className="pos-text-link"
                                                >
                                                    {purchase.supplier.name}
                                                </Link>
                                            ) : (
                                                purchase.supplier.name
                                            )}
                                        </td>
                                    )}
                                    <td>
                                        {purchase.purchase_date.slice(0, 10)}
                                    </td>
                                    <td>
                                        <Status value={purchase.status} />
                                    </td>
                                    <td>{purchase.ordered_units ?? 0}</td>
                                    <td>{purchase.received_units ?? 0}</td>
                                    <td>
                                        {(purchase.ordered_units ?? 0) -
                                            (purchase.received_units ?? 0)}
                                    </td>
                                    <td>{format(purchase.total_amount)}</td>
                                </tr>
                            ))}
                        </Table>
                    ) : (
                        <Empty title="No purchase orders" />
                    )}
                    <Pagination data={purchases} />
                </section>
            </div>
        </>
    );
}
