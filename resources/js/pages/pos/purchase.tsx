import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft, PackageCheck, Plus, Trash2 } from 'lucide-react';
import { useState } from 'react';
import ActionDialog from '@/components/pos/action-dialog';
import type { Amount, Choice, PageData } from '@/components/pos/types';
import {
    cents,
    dateTime,
    FormErrors,
    Modal,
    money,
    PageHeading,
    Pagination,
    Status,
    Table,
    usePos,
} from '@/components/pos/ui';

type Item = {
    id: number;
    product_id: number;
    product: Choice & { sku: string; ingredient_unit: string | null };
    quantity: number;
    quantity_received: number;
    unit_cost: Amount;
    subtotal: Amount;
};
type Purchase = {
    id: number;
    purchase_number: string;
    purchase_date: string;
    status: string;
    supplier: Choice;
    supplier_id: number;
    notes: string | null;
    items: Item[];
    total_amount: Amount;
};
type Option = Choice & {
    sku: string;
    cost_price: Amount;
    ingredient_unit: string | null;
};
type Receipt = {
    id: number;
    product: Choice & { sku: string; ingredient_unit: string | null };
    user: Choice;
    quantity: number;
    created_at: string;
};
type Line = {
    key: number;
    product_id: string;
    quantity: string;
    unit_cost: string;
};

function ReceiveDelivery({
    purchase,
    close,
}: {
    purchase: Purchase;
    close: () => void;
}) {
    const [outstanding] = useState(() =>
        purchase.items.filter((item) => item.quantity > item.quantity_received),
    );
    const form = useForm({
        items: outstanding.map((item) => ({
            id: item.id,
            expected_received: item.quantity_received,
            quantity: '',
        })),
    });
    const hasQuantity = form.data.items.some(
        (line) => Number(line.quantity) > 0,
    );

    return (
        <Modal
            open
            close={close}
            title="Receive delivery"
            description="Enter the quantities that arrived. Leave other items blank."
        >
            <form
                className="pos-form"
                onSubmit={(event) => {
                    event.preventDefault();
                    form.transform((data) => ({
                        items: data.items.filter(
                            (line) => Number(line.quantity) > 0,
                        ),
                    }));
                    form.post(`/purchases/${purchase.id}/receive`, {
                        preserveScroll: true,
                        onSuccess: close,
                    });
                }}
            >
                <Table headers={['Product', 'Outstanding', 'Arrived']}>
                    {outstanding.map((item, index) => {
                        const remaining =
                            item.quantity - item.quantity_received;

                        return (
                            <tr key={item.id}>
                                <td>
                                    {item.product.name}
                                    {item.product.ingredient_unit
                                        ? ` (${item.product.ingredient_unit})`
                                        : ''}
                                </td>
                                <td>{remaining}</td>
                                <td>
                                    <input
                                        aria-label={`Arrived for ${item.product.name} (${item.product.sku})`}
                                        className="w-24"
                                        type="number"
                                        min="0"
                                        max={remaining}
                                        step="1"
                                        value={form.data.items[index].quantity}
                                        onChange={(event) =>
                                            form.setData(
                                                'items',
                                                form.data.items.map((entry) =>
                                                    entry.id === item.id
                                                        ? {
                                                              ...entry,
                                                              quantity:
                                                                  event.target
                                                                      .value,
                                                          }
                                                        : entry,
                                                ),
                                            )
                                        }
                                    />
                                </td>
                            </tr>
                        );
                    })}
                </Table>
                <FormErrors errors={form.errors} />
                <div className="pos-form-footer">
                    <button
                        type="button"
                        className="pos-button"
                        onClick={close}
                    >
                        Cancel
                    </button>
                    <button
                        className="pos-button pos-primary"
                        disabled={form.processing || !hasQuantity}
                    >
                        Record delivery
                    </button>
                </div>
            </form>
        </Modal>
    );
}

export default function PurchasePage({
    purchase,
    receipts,
    products,
    suppliers,
    today,
}: {
    purchase: Purchase | null;
    receipts: PageData<Receipt> | null;
    products: Option[];
    suppliers: Choice[];
    today: string;
}) {
    const { can, pos, format } = usePos();
    const pending = !purchase || purchase.status === 'pending';
    const editable =
        pending && can(purchase ? 'edit purchases' : 'create purchases');
    const [action, setAction] = useState<'receive' | 'delete' | null>(null);
    const [nextKey, setNextKey] = useState((purchase?.items.length ?? 1) + 1);
    const form = useForm({
        supplier_id: String(purchase?.supplier_id ?? ''),
        purchase_date: purchase?.purchase_date.slice(0, 10) || today,
        notes: purchase?.notes ?? '',
        items: purchase?.items.map((item, index) => ({
            key: index,
            product_id: String(item.product_id),
            quantity: String(item.quantity),
            unit_cost: String(item.unit_cost),
        })) ?? [{ key: 0, product_id: '', quantity: '1', unit_cost: '0.00' }],
    });
    const total = form.data.items.reduce(
        (sum, line) => sum + cents(line.unit_cost) * Number(line.quantity),
        0,
    );

    function changeLine(key: number, update: Partial<Line>) {
        form.setData(
            'items',
            form.data.items.map((line) =>
                line.key === key ? { ...line, ...update } : line,
            ),
        );
    }

    return (
        <>
            <Head title={purchase ? 'Purchase order' : 'New purchase'} />
            <div className="pos-content">
                <div className="pos-actions">
                    <Link href="/purchases" className="pos-button">
                        <ArrowLeft size={16} /> Purchases
                    </Link>
                    {purchase &&
                        can('view suppliers') &&
                        can('view purchases') && (
                            <Link
                                href={`/catalog/suppliers/${purchase.supplier_id}/purchases`}
                                className="pos-button"
                            >
                                Supplier order history
                            </Link>
                        )}
                </div>
                <PageHeading
                    title={purchase ? 'Purchase order' : 'New purchase'}
                    description={purchase?.purchase_number}
                    action={
                        purchase && (
                            <>
                                <Status value={purchase.status} />
                                {purchase.status !== 'received' &&
                                    purchase.items.some(
                                        (item) =>
                                            item.quantity >
                                            item.quantity_received,
                                    ) &&
                                    can('receive purchases') && (
                                        <button
                                            type="button"
                                            className="pos-button pos-primary"
                                            onClick={() => setAction('receive')}
                                        >
                                            <PackageCheck size={17} /> Receive
                                            delivery
                                        </button>
                                    )}
                                {pending && can('delete purchases') && (
                                    <button
                                        type="button"
                                        className="pos-button pos-danger"
                                        onClick={() => setAction('delete')}
                                    >
                                        Delete
                                    </button>
                                )}
                            </>
                        )
                    }
                />
                {editable ? (
                    <section className="pos-surface pos-detail-card">
                        <form
                            className="pos-form"
                            onSubmit={(event) => {
                                event.preventDefault();
                                form.transform((data) => ({
                                    ...data,
                                    items: data.items.map(
                                        ({
                                            product_id,
                                            quantity,
                                            unit_cost,
                                        }) => ({
                                            product_id,
                                            quantity,
                                            unit_cost,
                                        }),
                                    ),
                                }));
                                if (purchase) {
                                    form.put(`/purchases/${purchase.id}`);
                                } else {
                                    form.post('/purchases');
                                }
                            }}
                        >
                            <div className="pos-field-grid">
                                <label>
                                    Supplier
                                    <select
                                        required
                                        value={form.data.supplier_id}
                                        onChange={(event) =>
                                            form.setData(
                                                'supplier_id',
                                                event.target.value,
                                            )
                                        }
                                    >
                                        <option value="">
                                            Select supplier
                                        </option>
                                        {purchase &&
                                            !suppliers.some(
                                                (supplier) =>
                                                    supplier.id ===
                                                    purchase.supplier_id,
                                            ) && (
                                                <option
                                                    value={purchase.supplier_id}
                                                >
                                                    {purchase.supplier.name}
                                                </option>
                                            )}
                                        {suppliers.map((supplier) => (
                                            <option
                                                key={supplier.id}
                                                value={supplier.id}
                                            >
                                                {supplier.name}
                                            </option>
                                        ))}
                                    </select>
                                </label>
                                <label>
                                    Purchase date
                                    <input
                                        type="date"
                                        required
                                        value={form.data.purchase_date}
                                        onChange={(event) =>
                                            form.setData(
                                                'purchase_date',
                                                event.target.value,
                                            )
                                        }
                                    />
                                </label>
                            </div>
                            {form.data.items.map((item) => (
                                <div
                                    key={item.key}
                                    className="pos-purchase-line"
                                >
                                    <label>
                                        Product
                                        <select
                                            required
                                            value={item.product_id}
                                            onChange={(event) => {
                                                const product = products.find(
                                                    (option) =>
                                                        option.id ===
                                                        Number(
                                                            event.target.value,
                                                        ),
                                                );
                                                changeLine(item.key, {
                                                    product_id:
                                                        event.target.value,
                                                    unit_cost: product
                                                        ? String(
                                                              product.cost_price,
                                                          )
                                                        : '0.00',
                                                });
                                            }}
                                        >
                                            <option value="">
                                                Select product
                                            </option>
                                            {purchase?.items
                                                .filter(
                                                    (previous) =>
                                                        !products.some(
                                                            (option) =>
                                                                option.id ===
                                                                previous.product_id,
                                                        ),
                                                )
                                                .map((previous) => (
                                                    <option
                                                        key={
                                                            previous.product_id
                                                        }
                                                        value={
                                                            previous.product_id
                                                        }
                                                    >
                                                        {previous.product.name}
                                                    </option>
                                                ))}
                                            {products.map((product) => (
                                                <option
                                                    value={product.id}
                                                    key={product.id}
                                                >
                                                    {product.name} ·{' '}
                                                    {product.sku}
                                                    {product.ingredient_unit
                                                        ? ` · ${product.ingredient_unit}`
                                                        : ''}
                                                </option>
                                            ))}
                                        </select>
                                    </label>
                                    <label>
                                        Quantity
                                        <input
                                            required
                                            type="number"
                                            min="1"
                                            max="99999"
                                            step="1"
                                            value={item.quantity}
                                            onChange={(event) =>
                                                changeLine(item.key, {
                                                    quantity:
                                                        event.target.value,
                                                })
                                            }
                                        />
                                    </label>
                                    <label>
                                        Unit cost
                                        <input
                                            required
                                            type="number"
                                            min="0"
                                            max="999999.99"
                                            step="0.01"
                                            value={item.unit_cost}
                                            onChange={(event) =>
                                                changeLine(item.key, {
                                                    unit_cost:
                                                        event.target.value,
                                                })
                                            }
                                        />
                                    </label>
                                    <button
                                        type="button"
                                        aria-label="Remove purchase line"
                                        className="pos-icon-button"
                                        disabled={form.data.items.length === 1}
                                        onClick={() =>
                                            form.setData(
                                                'items',
                                                form.data.items.filter(
                                                    (line) =>
                                                        line.key !== item.key,
                                                ),
                                            )
                                        }
                                    >
                                        <Trash2 size={16} />
                                    </button>
                                </div>
                            ))}
                            <div>
                                <button
                                    type="button"
                                    className="pos-button"
                                    disabled={form.data.items.length >= 100}
                                    onClick={() => {
                                        form.setData('items', [
                                            ...form.data.items,
                                            {
                                                key: nextKey,
                                                product_id: '',
                                                quantity: '1',
                                                unit_cost: '0.00',
                                            },
                                        ]);
                                        setNextKey(nextKey + 1);
                                    }}
                                >
                                    <Plus size={16} /> Add line
                                </button>
                            </div>
                            <label>
                                Notes
                                <textarea
                                    maxLength={500}
                                    value={form.data.notes}
                                    onChange={(event) =>
                                        form.setData(
                                            'notes',
                                            event.target.value,
                                        )
                                    }
                                />
                            </label>
                            <div className="pos-change">
                                <span>Order total</span>
                                <strong>{money(total, pos.currency)}</strong>
                            </div>
                            <FormErrors errors={form.errors} />
                            <div className="pos-form-footer">
                                <button
                                    className="pos-button pos-primary"
                                    disabled={form.processing}
                                >
                                    Save purchase
                                </button>
                            </div>
                        </form>
                    </section>
                ) : (
                    purchase && (
                        <section className="pos-surface">
                            <div className="pos-surface-heading">
                                <div>
                                    <h2>{purchase.supplier.name}</h2>
                                    <p>{purchase.purchase_date.slice(0, 10)}</p>
                                </div>
                                <strong>{format(purchase.total_amount)}</strong>
                            </div>
                            <Table
                                headers={[
                                    'Product',
                                    'Ordered',
                                    'Received',
                                    'Outstanding',
                                    'Unit cost',
                                    'Amount',
                                ]}
                            >
                                {purchase.items.map((item) => (
                                    <tr key={item.id}>
                                        <td>
                                            {item.product.name}
                                            {item.product.ingredient_unit
                                                ? ` (${item.product.ingredient_unit})`
                                                : ''}
                                        </td>
                                        <td>{item.quantity}</td>
                                        <td>{item.quantity_received}</td>
                                        <td>
                                            {item.quantity -
                                                item.quantity_received}
                                        </td>
                                        <td>{format(item.unit_cost)}</td>
                                        <td>{format(item.subtotal)}</td>
                                    </tr>
                                ))}
                            </Table>
                            {purchase.notes && (
                                <p className="pos-note">{purchase.notes}</p>
                            )}
                        </section>
                    )
                )}
                {!!receipts?.data.length && (
                    <section className="pos-surface">
                        <div className="pos-surface-heading">
                            <h2>Delivery history</h2>
                        </div>
                        <Table
                            headers={[
                                'Recorded at',
                                'Product',
                                'Arrived',
                                'Received by',
                            ]}
                        >
                            {receipts.data.map((receipt) => (
                                <tr key={receipt.id}>
                                    <td>{dateTime(receipt.created_at)}</td>
                                    <td>
                                        {receipt.product.name} ·{' '}
                                        {receipt.product.sku}
                                    </td>
                                    <td>{receipt.quantity}</td>
                                    <td>{receipt.user.name}</td>
                                </tr>
                            ))}
                        </Table>
                        <Pagination data={receipts} />
                    </section>
                )}
            </div>
            {purchase && action === 'receive' && (
                <ReceiveDelivery
                    purchase={purchase}
                    close={() => setAction(null)}
                />
            )}
            {purchase && action === 'delete' && (
                <ActionDialog
                    action={`/purchases/${purchase.id}`}
                    close={() => setAction(null)}
                    title="Delete purchase order?"
                    description="The pending order and its lines will be removed."
                    button="Delete order"
                    method="delete"
                    danger
                />
            )}
        </>
    );
}
