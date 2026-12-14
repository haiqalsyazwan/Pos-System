import { Head, Link } from '@inertiajs/react';
import { ArrowLeft, Download } from 'lucide-react';
import ReportDates from '@/components/pos/report-dates';
import type { PageData } from '@/components/pos/types';
import {
    Empty,
    money,
    PageHeading,
    Pagination,
    Table,
    usePos,
} from '@/components/pos/ui';

type ProductSalesRow = {
    product_id: number;
    name: string;
    sku: string;
    currency: string;
    units: number;
    reversed_units: number;
    revenue_cents: number;
    cost_cents: number | null;
    profit_cents: number | null;
};

export default function ProductSales({
    from,
    to,
    products,
}: {
    from: string;
    to: string;
    products: PageData<ProductSalesRow>;
}) {
    const { can } = usePos();
    const params = new URLSearchParams({ from, to });

    return (
        <>
            <Head title="Product sales & profit" />
            <div className="pos-content">
                <div>
                    <Link
                        href="/reports"
                        data={{ from, to }}
                        className="pos-button"
                    >
                        <ArrowLeft size={16} /> Sales reports
                    </Link>
                </div>
                <PageHeading
                    title="Product sales & profit"
                    description="Products ranked by units sold. Sales are after discounts and before tax."
                    action={
                        can('export reports') && (
                            <a
                                href={`/reports/products/export?${params}`}
                                className="pos-button"
                            >
                                <Download size={17} /> Export product CSV
                            </a>
                        )
                    }
                />
                <ReportDates path="/reports/products" from={from} to={to} />
                <section className="pos-surface">
                    {products.data.length ? (
                        <>
                            <Table
                                headers={[
                                    'Product',
                                    'Units sold',
                                    'Units reversed',
                                    'Net sales',
                                    'Product cost',
                                    'Gross profit',
                                    'Margin',
                                ]}
                            >
                                {products.data.map((row) => (
                                    <tr
                                        key={`${row.product_id}-${row.currency}`}
                                    >
                                        <td>
                                            <strong>{row.name}</strong>
                                            <small>{row.sku}</small>
                                        </td>
                                        <td>{row.units}</td>
                                        <td>{row.reversed_units}</td>
                                        <td>
                                            {money(
                                                row.revenue_cents,
                                                row.currency,
                                            )}
                                        </td>
                                        <td>
                                            {row.cost_cents === null
                                                ? 'Unavailable'
                                                : money(
                                                      row.cost_cents,
                                                      row.currency,
                                                  )}
                                        </td>
                                        <td>
                                            <strong>
                                                {row.profit_cents === null
                                                    ? 'Unavailable'
                                                    : money(
                                                          row.profit_cents,
                                                          row.currency,
                                                      )}
                                            </strong>
                                        </td>
                                        <td>
                                            {row.profit_cents !== null &&
                                            row.revenue_cents > 0
                                                ? `${((row.profit_cents / row.revenue_cents) * 100).toFixed(1)}%`
                                                : '—'}
                                        </td>
                                    </tr>
                                ))}
                            </Table>
                            <Pagination data={products} />
                        </>
                    ) : (
                        <Empty title="No product sales in this period" />
                    )}
                </section>
                <p className="pos-muted">
                    Product cost uses the recipe or unit cost saved at checkout.
                    Gross profit excludes operating expenses and waste. Costs
                    are unavailable for older sales or sales made before costs
                    were set. Refunds and cancellations are applied to the
                    original sale date, and used ingredients stay included in
                    cost.
                </p>
            </div>
        </>
    );
}
