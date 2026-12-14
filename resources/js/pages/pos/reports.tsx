import { Head, Link } from '@inertiajs/react';
import { Download } from 'lucide-react';
import ReportDates from '@/components/pos/report-dates';
import type { Amount } from '@/components/pos/types';
import {
    Empty,
    money,
    PageHeading,
    Table,
    titleCase,
    usePos,
} from '@/components/pos/ui';

type Entry = { total: Amount; entries: number };
type Props = {
    from: string;
    to: string;
    methods: (Entry & { payment_method: string })[];
    daily: (Entry & { day: string })[];
    net: number;
    gross: number;
    reversed: number;
};

export default function Reports({
    from,
    to,
    methods,
    daily,
    net,
    gross,
    reversed,
}: Props) {
    const { pos, can, format } = usePos();
    const params = new URLSearchParams({ from, to });

    return (
        <>
            <Head title="Reports" />
            <div className="pos-content">
                <PageHeading
                    title="Sales reports"
                    description="Payment totals by date and method. Reversals appear on the day they were recorded."
                    action={
                        <>
                            <Link
                                href="/reports/products"
                                data={{ from, to }}
                                className="pos-button pos-primary"
                            >
                                Product sales &amp; profit
                            </Link>
                            {can('export reports') && (
                                <a
                                    href={`/reports/export?${params.toString()}`}
                                    className="pos-button"
                                >
                                    <Download size={17} /> Export payments CSV
                                </a>
                            )}
                        </>
                    }
                />
                <ReportDates path="/reports" from={from} to={to} />
                <section className="pos-metrics" aria-label="Payment totals">
                    {[
                        ['Gross payments', gross],
                        ['Reversals', reversed],
                        ['Net takings', net],
                    ].map(([title, amount]) => (
                        <div className="pos-surface pos-metric" key={title}>
                            <span>{title}</span>
                            <strong>
                                {money(Number(amount), pos.currency)}
                            </strong>
                        </div>
                    ))}
                </section>
                <div className="pos-dashboard-grid">
                    <section className="pos-surface">
                        <div className="pos-surface-heading">
                            <h2>Daily totals</h2>
                        </div>
                        {daily.length ? (
                            <Table headers={['Date', 'Entries', 'Net']}>
                                {daily.map((entry) => (
                                    <tr key={entry.day}>
                                        <td>{entry.day}</td>
                                        <td>{entry.entries}</td>
                                        <td>{format(entry.total)}</td>
                                    </tr>
                                ))}
                            </Table>
                        ) : (
                            <Empty title="No payments in this period" />
                        )}
                    </section>
                    <section className="pos-surface">
                        <div className="pos-surface-heading">
                            <h2>By payment method</h2>
                        </div>
                        {methods.length ? (
                            <Table headers={['Method', 'Entries', 'Net']}>
                                {methods.map((entry) => (
                                    <tr key={entry.payment_method}>
                                        <td>
                                            {titleCase(entry.payment_method)}
                                        </td>
                                        <td>{entry.entries}</td>
                                        <td>{format(entry.total)}</td>
                                    </tr>
                                ))}
                            </Table>
                        ) : (
                            <Empty title="No payments in this period" />
                        )}
                    </section>
                </div>
            </div>
        </>
    );
}
