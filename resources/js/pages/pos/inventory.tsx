import { Head, useForm } from '@inertiajs/react';
import { SlidersHorizontal } from 'lucide-react';
import { useState } from 'react';
import type { Choice, PageData, Product } from '@/components/pos/types';
import {
    dateTime,
    Empty,
    FormErrors,
    Modal,
    PageHeading,
    Pagination,
    SearchBox,
    Status,
    Table,
    titleCase,
    usePos,
} from '@/components/pos/ui';

type Movement = {
    id: number;
    type: string;
    quantity: number;
    stock_before: number;
    stock_after: number;
    created_at: string;
    notes: string | null;
    product: Choice;
    user: Choice;
};

function Adjustment({
    product,
    close,
}: {
    product: Product;
    close: () => void;
}) {
    const form = useForm({ quantity: '', reason: '' });

    return (
        <Modal
            open
            close={close}
            title={`Adjust ${product.name}`}
            description={`${product.stock_quantity} currently on hand. Enter a positive number to add stock or a negative number to remove it.`}
        >
            <form
                className="pos-form"
                onSubmit={(event) => {
                    event.preventDefault();
                    form.post(`/inventory/${product.id}/adjust`, {
                        onSuccess: close,
                        preserveScroll: true,
                    });
                }}
            >
                <label>
                    Quantity change
                    <input
                        required
                        type="number"
                        step="1"
                        value={form.data.quantity}
                        onChange={(event) =>
                            form.setData('quantity', event.target.value)
                        }
                    />
                </label>
                <label>
                    Reason
                    <textarea
                        required
                        maxLength={500}
                        value={form.data.reason}
                        onChange={(event) =>
                            form.setData('reason', event.target.value)
                        }
                    />
                </label>
                <FormErrors errors={form.errors} />
                <button
                    className="pos-button pos-primary"
                    disabled={form.processing}
                >
                    Record adjustment
                </button>
            </form>
        </Modal>
    );
}

export default function Inventory({
    products,
    activity,
    filters,
}: {
    products: PageData<Product>;
    activity: PageData<Movement>;
    filters: { q: string };
}) {
    const { can } = usePos();
    const [selected, setSelected] = useState<Product | null>(null);

    return (
        <>
            <Head title="Inventory" />
            <div className="pos-content">
                <PageHeading
                    title="Inventory"
                    description="View on-hand quantities and audit every stock change."
                />
                <section className="pos-surface">
                    <div className="pos-surface-heading">
                        <h2>Stock levels</h2>
                        <SearchBox
                            url="/inventory"
                            initial={filters.q}
                            placeholder="Search product or SKU…"
                        />
                    </div>
                    {products.data.length ? (
                        <Table
                            headers={[
                                'Product',
                                'SKU',
                                'On hand',
                                'Minimum',
                                'Status',
                                '',
                            ]}
                        >
                            {products.data.map((product) => (
                                <tr key={product.id}>
                                    <td>
                                        <strong>{product.name}</strong>
                                    </td>
                                    <td>{product.sku}</td>
                                    <td>{product.stock_quantity}</td>
                                    <td>{product.minimum_stock}</td>
                                    <td>
                                        <Status
                                            value={
                                                product.stock_quantity <=
                                                product.minimum_stock
                                                    ? 'low stock'
                                                    : 'in stock'
                                            }
                                        />
                                    </td>
                                    <td>
                                        {can('adjust inventory') && (
                                            <button
                                                type="button"
                                                className="pos-button"
                                                onClick={() =>
                                                    setSelected(product)
                                                }
                                            >
                                                <SlidersHorizontal size={15} />{' '}
                                                Adjust
                                            </button>
                                        )}
                                    </td>
                                </tr>
                            ))}
                        </Table>
                    ) : (
                        <Empty title="No matching products" />
                    )}
                    <Pagination data={products} />
                </section>
                <section className="pos-surface">
                    <div className="pos-surface-heading">
                        <h2>Stock movements</h2>
                    </div>
                    {activity.data.length ? (
                        <Table
                            headers={[
                                'Date',
                                'Product',
                                'Movement',
                                'Qty',
                                'Before',
                                'After',
                                'Staff',
                            ]}
                        >
                            {activity.data.map((item) => (
                                <tr key={item.id}>
                                    <td>{dateTime(item.created_at)}</td>
                                    <td>
                                        <strong>{item.product.name}</strong>
                                        {item.notes && (
                                            <small>{item.notes}</small>
                                        )}
                                    </td>
                                    <td>{titleCase(item.type)}</td>
                                    <td>
                                        {item.quantity > 0 ? '+' : ''}
                                        {item.quantity}
                                    </td>
                                    <td>{item.stock_before}</td>
                                    <td>{item.stock_after}</td>
                                    <td>{item.user.name}</td>
                                </tr>
                            ))}
                        </Table>
                    ) : (
                        <Empty title="No stock movements recorded" />
                    )}
                    <Pagination data={activity} />
                </section>
            </div>
            {selected && (
                <Adjustment
                    product={selected}
                    close={() => setSelected(null)}
                />
            )}
        </>
    );
}
