import { Head, Link } from '@inertiajs/react';
import {
    ArrowRight,
    Banknote,
    Package,
    ReceiptText,
    ScanLine,
    Wallet,
} from 'lucide-react';
import type { Product, Sale, Shift } from '@/components/pos/types';
import {
    dateTime,
    Empty,
    money,
    PageHeading,
    Status,
    Table,
    usePos,
} from '@/components/pos/ui';

type Props = {
    date: string;
    stats: { net: number; sales: number; cash: number; low: number | null };
    trend: { day: string; amount: number }[];
    recent: Sale[];
    lowStock: Product[] | null;
    shift: Shift | null;
};

export default function Dashboard({
    date,
    stats,
    trend,
    recent,
    lowStock,
    shift,
}: Props) {
    const { can, pos, format } = usePos();
    const maximum = Math.max(
        1,
        ...trend.map((entry) => Math.abs(entry.amount)),
    );
    const metrics = [
        ...(can('view payments')
            ? [
                  {
                      title: 'Net takings today',
                      value: money(stats.net, pos.currency),
                      icon: Wallet,
                  },
                  {
                      title: 'Net cash today',
                      value: money(stats.cash, pos.currency),
                      icon: Banknote,
                  },
              ]
            : []),
        ...(can('view sales')
            ? [
                  {
                      title: 'Completed sales today',
                      value: stats.sales,
                      icon: ReceiptText,
                  },
              ]
            : []),
        ...(stats.low !== null
            ? [{ title: 'Low-stock products', value: stats.low, icon: Package }]
            : []),
    ];

    return (
        <>
            <Head title="Overview" />
            <div className="pos-content">
                <PageHeading
                    title="Store overview"
                    description={date}
                    action={
                        can('create sales') &&
                        can('create payments') &&
                        can('view products') ? (
                            <Link
                                className="pos-button pos-primary"
                                href="/checkout"
                            >
                                <ScanLine size={17} /> New sale
                            </Link>
                        ) : undefined
                    }
                />
                {metrics.length > 0 && (
                    <section className="pos-metrics" aria-label="Store metrics">
                        {metrics.map(({ title, value, icon: Icon }) => (
                            <article
                                className="pos-metric pos-surface"
                                key={title}
                            >
                                <span>
                                    {title}
                                    <Icon size={17} />
                                </span>
                                <strong>{value}</strong>
                            </article>
                        ))}
                    </section>
                )}
                <div className="pos-dashboard-grid">
                    {can('view payments') && (
                        <section className="pos-surface">
                            <div className="pos-surface-heading">
                                <div>
                                    <h2>Net takings</h2>
                                    <p>Last seven days</p>
                                </div>
                                {can('view reports') && (
                                    <Link
                                        className="pos-button"
                                        href="/reports"
                                    >
                                        Reports <ArrowRight size={15} />
                                    </Link>
                                )}
                            </div>
                            <div
                                className="pos-chart"
                                aria-label="Net takings over the last seven days"
                            >
                                {trend.map(({ day, amount }) => (
                                    <div className="pos-chart-column" key={day}>
                                        <div
                                            className="pos-chart-track"
                                            aria-hidden="true"
                                        >
                                            <span
                                                className={
                                                    amount < 0
                                                        ? 'pos-chart-negative'
                                                        : undefined
                                                }
                                                style={{
                                                    height: `${(Math.abs(amount) / maximum) * 100}%`,
                                                }}
                                            />
                                        </div>
                                        <strong>
                                            {money(amount, pos.currency)}
                                        </strong>
                                        <span>{day}</span>
                                    </div>
                                ))}
                            </div>
                        </section>
                    )}
                    {can('view cashier shifts') && (
                        <section className="pos-surface">
                            <div className="pos-surface-heading">
                                <div>
                                    <h2>Your register</h2>
                                    <p>
                                        {shift
                                            ? shift.register.name
                                            : 'You have no open shift'}
                                    </p>
                                </div>
                                <Status value={shift ? 'open' : 'closed'} />
                            </div>
                            <ul className="pos-simple-list">
                                {shift && (
                                    <>
                                        <li>
                                            <span>Opened</span>
                                            <strong>
                                                {dateTime(shift.opened_at)}
                                            </strong>
                                        </li>
                                        <li>
                                            <span>Opening cash</span>
                                            <strong>
                                                {format(shift.opening_cash)}
                                            </strong>
                                        </li>
                                    </>
                                )}
                                <li>
                                    <Link className="pos-button" href="/shifts">
                                        {shift ? 'View shifts' : 'Go to shifts'}
                                        <ArrowRight size={15} />
                                    </Link>
                                </li>
                            </ul>
                        </section>
                    )}
                </div>
                {can('view sales') && (
                    <section className="pos-surface">
                        <div className="pos-surface-heading">
                            <h2>Recent sales</h2>
                            <Link href="/sales" className="pos-button">
                                All sales
                                <ArrowRight size={15} />
                            </Link>
                        </div>
                        {recent.length ? (
                            <Table
                                headers={[
                                    'Receipt',
                                    'Customer',
                                    'Date',
                                    'Status',
                                    'Total',
                                ]}
                            >
                                {recent.map((sale) => (
                                    <tr key={sale.id}>
                                        <td>
                                            <Link
                                                href={`/sales/${sale.id}`}
                                                className="pos-text-link"
                                            >
                                                {sale.invoice_number}
                                            </Link>
                                        </td>
                                        <td>
                                            {sale.customer?.name || 'Walk-in'}
                                        </td>
                                        <td>{dateTime(sale.created_at)}</td>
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
                            <Empty title="No sales yet">
                                Completed orders appear here after payment.
                            </Empty>
                        )}
                    </section>
                )}
                {lowStock && (
                    <section className="pos-surface">
                        <div className="pos-surface-heading">
                            <h2>Stock watch</h2>
                            <Link href="/inventory" className="pos-button">
                                Inventory
                                <ArrowRight size={15} />
                            </Link>
                        </div>
                        {lowStock.length ? (
                            <ul className="pos-simple-list">
                                {lowStock.map((product) => (
                                    <li key={product.id}>
                                        <div>
                                            <strong>{product.name}</strong>
                                            <small>{product.sku}</small>
                                        </div>
                                        <Status value="low stock" />
                                        <span>
                                            {product.stock_quantity} left
                                        </span>
                                    </li>
                                ))}
                            </ul>
                        ) : (
                            <Empty title="Stock is above minimum" />
                        )}
                    </section>
                )}
            </div>
        </>
    );
}
