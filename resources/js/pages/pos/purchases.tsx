import { Head, Link } from '@inertiajs/react';
import { Plus } from 'lucide-react';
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
};

export default function Purchases({
    purchases,
}: {
    purchases: PageData<Purchase>;
}) {
    const { can, format } = usePos();

    return (
        <>
            <Head title="Purchases" />
            <div className="pos-content">
                <PageHeading
                    title="Purchases"
                    description="Create supplier orders and receive goods into stock."
                    action={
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
                                'Supplier',
                                'Purchase date',
                                'Status',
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
                                    <td>{purchase.supplier.name}</td>
                                    <td>
                                        {purchase.purchase_date.slice(0, 10)}
                                    </td>
                                    <td>
                                        <Status value={purchase.status} />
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
