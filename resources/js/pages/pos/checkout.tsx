import { Head, Link, router } from '@inertiajs/react';
import {
    ArrowRight,
    Banknote,
    Barcode,
    Check,
    ChevronDown,
    CreditCard,
    Grid2X2,
    Minus,
    Plus,
    Search,
    ShoppingBag,
    Timer,
    Trash2,
    UserRound,
    Wallet,
    X,
} from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import type { Choice, Product, Shift } from '@/components/pos/types';
import {
    cents,
    FormErrors,
    Modal,
    money,
    PageHeading,
    ProductImage,
    usePos,
} from '@/components/pos/ui';

type Props = {
    products: Product[];
    categories: Choice[];
    customers: Choice[];
    shift: Shift | null;
    taxRate: number;
};
type Draft = { quantities: Record<number, number>; customerId: number | null };
type Method = 'cash' | 'card' | 'transfer';
const methods = [
    { value: 'cash', label: 'Cash', icon: Banknote },
    { value: 'card', label: 'Card', icon: CreditCard },
    { value: 'transfer', label: 'Transfer', icon: Wallet },
] as const;
const emptyDraft: Draft = { quantities: {}, customerId: null };

function storedDraft(key: string): Draft {
    if (typeof window === 'undefined') {
        return emptyDraft;
    }

    try {
        return (
            (JSON.parse(
                sessionStorage.getItem(key) ?? 'null',
            ) as Draft | null) ?? emptyDraft
        );
    } catch {
        return emptyDraft;
    }
}

function checkoutKey(key: string, signature: string) {
    const previous = sessionStorage.getItem(key);

    if (previous) {
        const saved = JSON.parse(previous) as {
            signature: string;
            key: string;
        };

        if (saved.signature === signature) {
            return saved.key;
        }
    }

    const next = crypto.randomUUID();
    sessionStorage.setItem(key, JSON.stringify({ signature, key: next }));
    return next;
}

export default function Checkout({
    products,
    categories,
    customers,
    shift,
    taxRate,
}: Props) {
    const { pos, auth, errors, can } = usePos();
    const draftKey = `counterline:basket:${auth.user?.id}`;
    const [draft, setDraft] = useState(() => storedDraft(draftKey));
    const [search, setSearch] = useState('');
    const [category, setCategory] = useState<number | null>(null);
    const [paying, setPaying] = useState(false);
    const [processing, setProcessing] = useState(false);
    const [method, setMethod] = useState<Method>('cash');
    const [tendered, setTendered] = useState('');
    const [reference, setReference] = useState('');
    const [notes, setNotes] = useState('');
    const [discountInput, setDiscountInput] = useState('');
    const [orderVisible, setOrderVisible] = useState(false);
    const searchInput = useRef<HTMLInputElement>(null);
    const orderPanel = useRef<HTMLElement>(null);
    const currency = pos.currency;
    const display = (value: number) => money(value, currency);
    const lines = products.flatMap((product) =>
        draft.quantities[product.id]
            ? [
                  {
                      product,
                      quantity: draft.quantities[product.id],
                      unit: cents(product.selling_price),
                  },
              ]
            : [],
    );
    const count = lines.reduce((total, line) => total + line.quantity, 0);
    const subtotal = lines.reduce(
        (total, line) => total + line.unit * line.quantity,
        0,
    );
    const requestedDiscount = can('manage payments') ? cents(discountInput) : 0;
    const discount = Math.max(0, Math.min(requestedDiscount, subtotal));
    const invalidDiscount =
        requestedDiscount < 0 || requestedDiscount > subtotal;
    const tax = Math.floor(((subtotal - discount) * taxRate + 5000) / 10000);
    const total = subtotal - discount + tax;
    const customerId = customers.some(
        (customer) => customer.id === draft.customerId,
    )
        ? draft.customerId
        : null;
    const hasUnavailable = lines.some(
        ({ product, quantity }) => quantity > product.stock_quantity,
    );
    const cashReceived = cents(tendered);
    const keyword = search.trim().toLocaleLowerCase();
    const visible = products.filter(
        (product) =>
            (!category || category === product.category_id) &&
            (!keyword ||
                [product.name, product.sku, product.barcode].some((value) =>
                    value?.toLocaleLowerCase().includes(keyword),
                )),
    );

    useEffect(() => {
        const panel = orderPanel.current;
        if (!panel) {
            return;
        }

        const observer = new IntersectionObserver(
            ([entry]) => setOrderVisible(entry.isIntersecting),
            { threshold: 0.3 },
        );
        observer.observe(panel);
        return () => observer.disconnect();
    }, []);

    useEffect(() => {
        sessionStorage.setItem(draftKey, JSON.stringify(draft));
    }, [draft, draftKey]);

    useEffect(() => {
        function onKey(event: KeyboardEvent) {
            const target = event.target;
            const typing =
                target instanceof HTMLElement &&
                ['INPUT', 'TEXTAREA', 'SELECT'].includes(target.tagName);

            if (
                !paying &&
                ((event.key.toLowerCase() === 'k' &&
                    (event.ctrlKey || event.metaKey)) ||
                    (event.key === '/' && !typing))
            ) {
                event.preventDefault();
                searchInput.current?.focus();
            }
        }

        window.addEventListener('keydown', onKey);
        return () => window.removeEventListener('keydown', onKey);
    }, [paying]);

    function setQuantity(product: Product, difference: number) {
        setDraft((current) => {
            const existing = current.quantities[product.id] ?? 0;
            const next = Math.max(
                0,
                Math.min(
                    existing + difference,
                    difference > 0
                        ? Math.min(product.stock_quantity, 999)
                        : existing,
                ),
            );
            const quantities = { ...current.quantities };

            if (next) {
                quantities[product.id] = next;
            } else {
                delete quantities[product.id];
            }

            return { ...current, quantities };
        });
    }

    function scan() {
        const exact = products.find((product) =>
            [product.sku, product.barcode].some(
                (value) => value?.toLocaleLowerCase() === keyword,
            ),
        );
        if (exact?.stock_quantity) {
            setQuantity(exact, 1);
            setSearch('');
            setCategory(null);
        }
    }

    function pay() {
        if (
            !shift ||
            !lines.length ||
            processing ||
            hasUnavailable ||
            invalidDiscount ||
            (method === 'cash' && cashReceived < total)
        ) {
            return;
        }

        const payload = {
            shift_id: shift.id,
            customer_id: customerId,
            items: lines.map(({ product, quantity, unit }) => ({
                product_id: product.id,
                quantity,
                unit_cents: unit,
            })),
            total_cents: total,
            discount_cents: discount,
            notes: notes.trim() || null,
            payment_method: method,
            tendered_cents: method === 'cash' ? cashReceived : null,
            reference: method === 'cash' ? null : reference.trim() || null,
        };

        router.post(
            '/checkout',
            {
                ...payload,
                checkout_key: checkoutKey(
                    `${draftKey}:submit`,
                    JSON.stringify(payload),
                ),
            },
            {
                preserveScroll: true,
                onStart: () => setProcessing(true),
                onFinish: () => setProcessing(false),
                onSuccess: () => {
                    sessionStorage.removeItem(draftKey);
                    sessionStorage.removeItem(`${draftKey}:submit`);
                },
            },
        );
    }

    return (
        <>
            <Head title="Register" />
            <div className="pos-checkout">
                <section className="pos-checkout-products">
                    <PageHeading
                        title="New sale"
                        description="Select products or scan a barcode to start an order."
                        action={
                            <Link
                                className="pos-shift-indicator"
                                href="/shifts"
                            >
                                <span className={shift ? 'pos-shift-live' : ''}>
                                    <Timer size={17} />
                                </span>
                                <span>
                                    <strong>
                                        {shift?.register.name ||
                                            'No shift open'}
                                    </strong>
                                    <small>
                                        {shift
                                            ? 'Shift open'
                                            : 'Open a shift to take payment'}
                                    </small>
                                </span>
                                <ChevronDown size={14} />
                            </Link>
                        }
                    />
                    <form
                        className="pos-search pos-register-search"
                        role="search"
                        onSubmit={(event) => {
                            event.preventDefault();
                            scan();
                        }}
                    >
                        <Search size={20} />
                        <input
                            ref={searchInput}
                            type="search"
                            value={search}
                            aria-label="Search products or scan barcode"
                            placeholder="Search products or scan barcode…"
                            onChange={(event) => setSearch(event.target.value)}
                        />
                        {search ? (
                            <button
                                className="pos-icon-button"
                                type="button"
                                aria-label="Clear search"
                                onClick={() => setSearch('')}
                            >
                                <X size={16} />
                            </button>
                        ) : (
                            <>
                                <kbd>/</kbd>
                                <span className="pos-barcode">
                                    <Barcode size={20} />
                                </span>
                            </>
                        )}
                    </form>
                    <div
                        className="pos-category-tabs"
                        aria-label="Product categories"
                    >
                        <button
                            type="button"
                            aria-pressed={category === null}
                            onClick={() => setCategory(null)}
                        >
                            <Grid2X2 size={15} /> All products
                        </button>
                        {categories.map((item) => (
                            <button
                                type="button"
                                key={item.id}
                                aria-pressed={category === item.id}
                                onClick={() => setCategory(item.id)}
                            >
                                {item.name}
                            </button>
                        ))}
                    </div>
                    <div className="pos-product-heading">
                        <h2>
                            {category === null
                                ? 'Products'
                                : categories.find(
                                      (item) => item.id === category,
                                  )?.name}
                        </h2>
                        <span>
                            {visible.length}{' '}
                            {visible.length === 1 ? 'item' : 'items'}
                        </span>
                    </div>
                    {visible.length ? (
                        <div className="pos-product-grid">
                            {visible.map((product) => {
                                const quantity =
                                    draft.quantities[product.id] ?? 0;
                                return (
                                    <button
                                        type="button"
                                        className="pos-product-card"
                                        key={product.id}
                                        disabled={
                                            product.stock_quantity <= quantity
                                        }
                                        onClick={() => setQuantity(product, 1)}
                                        aria-label={`Add ${product.name}, ${display(cents(product.selling_price))}`}
                                    >
                                        <div className="pos-card-visual">
                                            <ProductImage
                                                image={product.image_key}
                                            />
                                            {!product.stock_quantity && (
                                                <span className="pos-card-stock">
                                                    Sold out
                                                </span>
                                            )}
                                            {quantity > 0 && (
                                                <span className="pos-card-quantity">
                                                    {quantity} in order
                                                </span>
                                            )}
                                        </div>
                                        <div className="pos-card-info">
                                            <strong>{product.name}</strong>
                                            <div>
                                                <span>
                                                    {display(
                                                        cents(
                                                            product.selling_price,
                                                        ),
                                                    )}
                                                </span>
                                                <span className="pos-card-plus">
                                                    <Plus size={17} />
                                                </span>
                                            </div>
                                        </div>
                                    </button>
                                );
                            })}
                        </div>
                    ) : (
                        <div className="pos-surface pos-empty">
                            <span>
                                <Search size={22} />
                            </span>
                            <strong>No products found</strong>
                            <p>
                                {search
                                    ? 'Try a different product name, SKU, or barcode.'
                                    : 'Products appear here when they and their categories are active.'}
                            </p>
                        </div>
                    )}
                </section>
                <aside
                    id="current-order"
                    ref={orderPanel}
                    className="pos-order"
                    aria-label="Current order"
                >
                    <div className="pos-order-header">
                        <div>
                            <h2>Current order</h2>
                            <p>
                                {count} {count === 1 ? 'item' : 'items'}
                            </p>
                        </div>
                        <button
                            type="button"
                            className="pos-icon-button"
                            disabled={!count}
                            aria-label="Clear order"
                            onClick={() => {
                                setDraft(emptyDraft);
                                setDiscountInput('');
                                setNotes('');
                            }}
                        >
                            <Trash2 size={18} />
                        </button>
                    </div>
                    <div className="pos-order-customer">
                        <label>
                            <UserRound size={17} />
                            <select
                                aria-label="Order customer"
                                value={customerId ?? ''}
                                onChange={(event) =>
                                    setDraft({
                                        ...draft,
                                        customerId:
                                            Number(event.target.value) || null,
                                    })
                                }
                            >
                                <option value="">Walk-in customer</option>
                                {customers.map((customer) => (
                                    <option
                                        key={customer.id}
                                        value={customer.id}
                                    >
                                        {customer.name}
                                    </option>
                                ))}
                            </select>
                            <ChevronDown size={15} />
                        </label>
                        {can('create customers') && (
                            <Link
                                href="/catalog/customers?new=1"
                                aria-label="Add customer"
                                className="pos-icon-button"
                            >
                                <Plus size={17} />
                            </Link>
                        )}
                    </div>
                    <div className="pos-order-body">
                        {lines.length ? (
                            <ul className="pos-order-lines">
                                {lines.map(({ product, unit, quantity }) => (
                                    <li key={product.id}>
                                        <ProductImage
                                            image={product.image_key}
                                        />
                                        <div className="pos-order-line-detail">
                                            <strong>{product.name}</strong>
                                            <span>{display(unit)} each</span>
                                            {quantity >
                                                product.stock_quantity && (
                                                <small>
                                                    Only{' '}
                                                    {product.stock_quantity}{' '}
                                                    available
                                                </small>
                                            )}
                                            <div className="pos-stepper">
                                                <button
                                                    type="button"
                                                    aria-label={`Remove one ${product.name}`}
                                                    onClick={() =>
                                                        setQuantity(product, -1)
                                                    }
                                                >
                                                    <Minus size={13} />
                                                </button>
                                                <span>{quantity}</span>
                                                <button
                                                    type="button"
                                                    aria-label={`Add one ${product.name}`}
                                                    disabled={
                                                        quantity >=
                                                        Math.min(
                                                            product.stock_quantity,
                                                            999,
                                                        )
                                                    }
                                                    onClick={() =>
                                                        setQuantity(product, 1)
                                                    }
                                                >
                                                    <Plus size={13} />
                                                </button>
                                            </div>
                                        </div>
                                        <strong>
                                            {display(unit * quantity)}
                                        </strong>
                                    </li>
                                ))}
                            </ul>
                        ) : (
                            <div className="pos-order-empty">
                                <span>
                                    <ShoppingBag size={29} strokeWidth={1.55} />
                                </span>
                                <strong>Your order is empty</strong>
                                <p>
                                    Add an item from the product list to get
                                    started.
                                </p>
                            </div>
                        )}
                    </div>
                    <div className="pos-order-summary">
                        <dl>
                            <div>
                                <dt>Subtotal</dt>
                                <dd>{display(subtotal)}</dd>
                            </div>
                            {discount > 0 && (
                                <div>
                                    <dt>Discount</dt>
                                    <dd>−{display(discount)}</dd>
                                </div>
                            )}
                            <div>
                                <dt>
                                    {taxRate
                                        ? `Tax (${taxRate / 100}%)`
                                        : 'Tax'}
                                </dt>
                                <dd>{display(tax)}</dd>
                            </div>
                            <div className="pos-order-total">
                                <dt>Total</dt>
                                <dd>{display(total)}</dd>
                            </div>
                        </dl>
                        {shift ? (
                            <button
                                type="button"
                                className="pos-button pos-primary pos-pay-button"
                                disabled={!count || hasUnavailable}
                                onClick={() => {
                                    setTendered((total / 100).toFixed(2));
                                    setReference('');
                                    setPaying(true);
                                }}
                            >
                                <CreditCard size={19} /> Take payment{' '}
                                <ArrowRight size={18} />
                            </button>
                        ) : (
                            <Link
                                className="pos-button pos-primary pos-pay-button"
                                href="/shifts?checkout=1"
                            >
                                <Timer size={19} /> Open a shift{' '}
                                <ArrowRight size={18} />
                            </Link>
                        )}
                        <span className="pos-tender-label">
                            <Banknote size={15} />
                            <CreditCard size={14} /> Cash, card &amp; transfer
                        </span>
                    </div>
                </aside>
            </div>
            {count > 0 && !orderVisible && (
                <a
                    href="#current-order"
                    className="pos-mobile-basket pos-button pos-primary"
                >
                    <ShoppingBag size={17} /> {count}{' '}
                    {count === 1 ? 'item' : 'items'} · {display(total)}{' '}
                    <ArrowRight size={17} />
                </a>
            )}
            <Modal
                open={paying}
                close={() => {
                    if (!processing) {
                        setPaying(false);
                    }
                }}
                title="Take payment"
                description="Select how the customer paid."
            >
                <form
                    className="pos-form"
                    onSubmit={(event) => {
                        event.preventDefault();
                        pay();
                    }}
                >
                    <div className="pos-payment-total">
                        <span>Amount due</span>
                        <strong>{display(total)}</strong>
                    </div>
                    <div className="pos-tender-options">
                        {methods.map(({ value, label, icon: Icon }) => (
                            <button
                                key={value}
                                type="button"
                                aria-pressed={method === value}
                                onClick={() => setMethod(value)}
                            >
                                <Icon size={19} />
                                {label}
                            </button>
                        ))}
                    </div>
                    {method === 'cash' ? (
                        <>
                            <label>
                                Cash received ({currency})
                                <input
                                    required
                                    type="number"
                                    min="0"
                                    max="99999999.99"
                                    step="0.01"
                                    value={tendered}
                                    onChange={(event) =>
                                        setTendered(event.target.value)
                                    }
                                />
                            </label>
                            <div className="pos-cash-shortcuts">
                                <button
                                    type="button"
                                    className="pos-button"
                                    onClick={() =>
                                        setTendered((total / 100).toFixed(2))
                                    }
                                >
                                    Exact
                                </button>
                                {[10, 20, 50, 100]
                                    .filter((amount) => amount * 100 > total)
                                    .slice(0, 3)
                                    .map((amount) => (
                                        <button
                                            type="button"
                                            className="pos-button"
                                            key={amount}
                                            onClick={() =>
                                                setTendered(String(amount))
                                            }
                                        >
                                            {display(amount * 100)}
                                        </button>
                                    ))}
                            </div>
                            <div className="pos-change">
                                <span>Change due</span>
                                <strong>
                                    {display(Math.max(0, cashReceived - total))}
                                </strong>
                            </div>
                        </>
                    ) : (
                        <label>
                            Payment reference <span>(optional)</span>
                            <input
                                maxLength={100}
                                placeholder={
                                    method === 'card'
                                        ? 'Terminal receipt reference'
                                        : 'Transfer reference'
                                }
                                value={reference}
                                onChange={(event) =>
                                    setReference(event.target.value)
                                }
                            />
                        </label>
                    )}
                    {method !== 'cash' && (
                        <p className="pos-muted">
                            Confirm the payment on your terminal or banking app
                            before recording it here.
                        </p>
                    )}
                    <details className="pos-payment-details">
                        <summary>
                            {can('manage payments')
                                ? 'Order note or discount'
                                : 'Add order note'}
                        </summary>
                        <div className="pos-form">
                            {can('manage payments') && (
                                <label>
                                    Order discount ({currency})
                                    <input
                                        type="number"
                                        min="0"
                                        max={subtotal / 100}
                                        step="0.01"
                                        value={discountInput}
                                        onChange={(event) => {
                                            const value = event.target.value;
                                            const net =
                                                subtotal -
                                                Math.max(
                                                    0,
                                                    Math.min(
                                                        cents(value),
                                                        subtotal,
                                                    ),
                                                );
                                            if (cashReceived === total) {
                                                setTendered(
                                                    (
                                                        (net +
                                                            Math.floor(
                                                                (net * taxRate +
                                                                    5000) /
                                                                    10000,
                                                            )) /
                                                        100
                                                    ).toFixed(2),
                                                );
                                            }
                                            setDiscountInput(value);
                                        }}
                                    />
                                </label>
                            )}
                            <label>
                                Order note
                                <textarea
                                    maxLength={500}
                                    value={notes}
                                    onChange={(event) =>
                                        setNotes(event.target.value)
                                    }
                                />
                            </label>
                        </div>
                    </details>
                    <FormErrors errors={errors} />
                    <button
                        className="pos-button pos-primary"
                        disabled={
                            processing ||
                            hasUnavailable ||
                            invalidDiscount ||
                            (method === 'cash' &&
                                (!tendered || cashReceived < total))
                        }
                    >
                        <Check size={18} />
                        {processing ? 'Recording…' : 'Record payment'}
                    </button>
                </form>
            </Modal>
        </>
    );
}
