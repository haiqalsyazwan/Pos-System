import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { ArrowRight, Timer } from 'lucide-react';
import { useState } from 'react';
import type { Choice, PageData, Shift } from '@/components/pos/types';
import {
    dateTime,
    Empty,
    FormErrors,
    Modal,
    PageHeading,
    Pagination,
    Status,
    Table,
    usePos,
} from '@/components/pos/ui';

function OpenShift({
    registers,
    checkout,
    close,
}: {
    registers: (Choice & { location: string | null })[];
    checkout: boolean;
    close: () => void;
}) {
    const { can } = usePos();
    const form = useForm({
        register_id: String(registers[0]?.id || ''),
        opening_cash: '0.00',
        go_to_checkout: checkout,
    });

    return (
        <Modal
            open
            close={close}
            title="Open a shift"
            description="Choose a register and count the cash already in the drawer."
        >
            {registers.length ? (
                <form
                    className="pos-form"
                    onSubmit={(event) => {
                        event.preventDefault();
                        form.post('/shifts', { onSuccess: close });
                    }}
                >
                    <label>
                        Register
                        <select
                            required
                            value={form.data.register_id}
                            onChange={(event) =>
                                form.setData('register_id', event.target.value)
                            }
                        >
                            {registers.map((register) => (
                                <option key={register.id} value={register.id}>
                                    {register.name}
                                    {register.location &&
                                        ` · ${register.location}`}
                                </option>
                            ))}
                        </select>
                    </label>
                    <label>
                        Opening cash
                        <input
                            required
                            type="number"
                            min="0"
                            step="0.01"
                            value={form.data.opening_cash}
                            onChange={(event) =>
                                form.setData('opening_cash', event.target.value)
                            }
                        />
                    </label>
                    <FormErrors errors={form.errors} />
                    <button
                        className="pos-button pos-primary"
                        disabled={form.processing}
                    >
                        Open shift
                    </button>
                </form>
            ) : (
                <div className="pos-form">
                    <p className="pos-muted">
                        There are no active, unassigned registers. Close an
                        existing shift or set up another register.
                    </p>
                    {can('view registers') && (
                        <Link className="pos-button" href="/catalog/registers">
                            View registers
                        </Link>
                    )}
                </div>
            )}
        </Modal>
    );
}

function CloseShift({ shift, close }: { shift: Shift; close: () => void }) {
    const form = useForm({ closing_cash: '', notes: '' });

    return (
        <Modal
            open
            close={close}
            title={`Close ${shift.register.name}`}
            description="Count the cash in the drawer. Expected cash is calculated from the opening float and recorded cash payments."
        >
            <form
                className="pos-form"
                onSubmit={(event) => {
                    event.preventDefault();
                    form.post(`/shifts/${shift.id}/close`, {
                        onSuccess: close,
                    });
                }}
            >
                <label>
                    Counted cash
                    <input
                        required
                        type="number"
                        min="0"
                        step="0.01"
                        value={form.data.closing_cash}
                        onChange={(event) =>
                            form.setData('closing_cash', event.target.value)
                        }
                    />
                </label>
                <label>
                    Notes
                    <textarea
                        maxLength={500}
                        value={form.data.notes}
                        onChange={(event) =>
                            form.setData('notes', event.target.value)
                        }
                    />
                </label>
                <FormErrors errors={form.errors} />
                <button
                    className="pos-button pos-primary"
                    disabled={form.processing}
                >
                    Close shift
                </button>
            </form>
        </Modal>
    );
}

export default function Shifts({
    shifts,
    current,
    registers,
}: {
    shifts: PageData<Shift>;
    current: Shift | null;
    registers: (Choice & { location: string | null })[];
}) {
    const { format, can, auth } = usePos();
    const isCheckout = new URLSearchParams(usePage().url.split('?')[1]).has(
        'checkout',
    );
    const mayOpen = !current && can('open cashier shifts');
    const [opening, setOpening] = useState(isCheckout && mayOpen);
    const [closing, setClosing] = useState<Shift | null>(null);
    const cash = (value: Shift['closing_cash']) =>
        value === null ? '—' : format(value);

    return (
        <>
            <Head title="Cashier shifts" />
            <div className="pos-content">
                <PageHeading
                    title="Cashier shifts"
                    description="Open registers, count cash, and review reconciliations."
                    action={
                        mayOpen && (
                            <button
                                type="button"
                                className="pos-button pos-primary"
                                onClick={() => setOpening(true)}
                            >
                                <Timer size={17} /> Open shift
                            </button>
                        )
                    }
                />
                {current && (
                    <section className="pos-surface">
                        <div className="pos-surface-heading">
                            <div>
                                <h2>{current.register.name}</h2>
                                <p>
                                    Opened {dateTime(current.opened_at)} ·
                                    Opening cash {format(current.opening_cash)}
                                </p>
                            </div>
                            <div className="pos-actions">
                                <Status value={current.status} />
                                {can('close cashier shifts') && (
                                    <button
                                        type="button"
                                        className="pos-button"
                                        onClick={() => setClosing(current)}
                                    >
                                        Close shift
                                    </button>
                                )}
                                {can('create sales') &&
                                    can('create payments') &&
                                    can('view products') && (
                                        <Link
                                            href="/checkout"
                                            className="pos-button pos-primary"
                                        >
                                            Go to register{' '}
                                            <ArrowRight size={16} />
                                        </Link>
                                    )}
                            </div>
                        </div>
                    </section>
                )}
                <section className="pos-surface">
                    <div className="pos-surface-heading">
                        <h2>Shift history</h2>
                    </div>
                    {shifts.data.length ? (
                        <Table
                            headers={[
                                'Register',
                                'Cashier',
                                'Opened',
                                'Status',
                                'Opening',
                                'Expected',
                                'Counted',
                                'Difference',
                                '',
                            ]}
                        >
                            {shifts.data.map((shift) => (
                                <tr key={shift.id}>
                                    <td>
                                        <strong>{shift.register.name}</strong>
                                    </td>
                                    <td>
                                        {shift.user?.name ?? auth.user?.name}
                                    </td>
                                    <td>{dateTime(shift.opened_at)}</td>
                                    <td>
                                        <Status value={shift.status} />
                                        {shift.closed_at && (
                                            <small>
                                                {dateTime(shift.closed_at)}
                                            </small>
                                        )}
                                    </td>
                                    <td>{format(shift.opening_cash)}</td>
                                    <td>{cash(shift.expected_cash)}</td>
                                    <td>{cash(shift.closing_cash)}</td>
                                    <td>{cash(shift.cash_difference)}</td>
                                    <td>
                                        {shift.status === 'open' &&
                                            shift.id !== current?.id &&
                                            can('close cashier shifts') &&
                                            (auth.roles.includes('Admin') ||
                                                auth.user?.id ===
                                                    shift.user_id) && (
                                                <button
                                                    type="button"
                                                    className="pos-button"
                                                    onClick={() =>
                                                        setClosing(shift)
                                                    }
                                                >
                                                    Close shift
                                                </button>
                                            )}
                                    </td>
                                </tr>
                            ))}
                        </Table>
                    ) : (
                        <Empty title="No shifts yet" />
                    )}
                    <Pagination data={shifts} />
                </section>
            </div>
            {opening && (
                <OpenShift
                    registers={registers}
                    checkout={isCheckout}
                    close={() => setOpening(false)}
                />
            )}
            {closing && (
                <CloseShift shift={closing} close={() => setClosing(null)} />
            )}
        </>
    );
}
