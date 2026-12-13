import { Search, UserRound } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { Modal } from './ui';

type Contact = {
    id: number;
    name: string;
    phone: string | null;
    email: string | null;
};

type SearchResult = { term: string; contacts: Contact[] | null };

async function lookup<T>(suffix: string, signal: AbortSignal): Promise<T> {
    const response = await fetch(`/checkout/customers${suffix}`, {
        headers: { Accept: 'application/json' },
        signal,
    });

    if (!response.ok) {
        throw new Error('Customer lookup failed');
    }

    return (await response.json()) as T;
}

export default function CustomerPicker({
    customerId,
    onSelect,
}: {
    customerId: number | null;
    onSelect: (customerId: number | null) => void;
}) {
    const trigger = useRef<HTMLButtonElement>(null);
    const [open, setOpen] = useState(false);
    const [query, setQuery] = useState('');
    const [result, setResult] = useState<SearchResult | null>(null);
    const [selected, setSelected] = useState<{
        id: number;
        contact: Contact | null;
    } | null>(null);
    const stored = selected?.id === customerId ? selected : null;
    const contact = stored?.contact;
    const term = query.trim();
    const phoneSearch = /^[\d\s+().\p{Pd}]+$/u.test(term);
    const ready = phoneSearch
        ? term.replace(/\D/g, '').length >= 3
        : term.length >= 2;
    const currentResult = result?.term === term ? result : null;
    const contacts = ready ? currentResult?.contacts : undefined;

    useEffect(() => {
        if (!customerId || stored) {
            return;
        }

        const controller = new AbortController();

        void lookup<Contact>(`/${customerId}`, controller.signal)
            .then((matched) =>
                setSelected({ id: customerId, contact: matched }),
            )
            .catch(() => {
                if (!controller.signal.aborted) {
                    setSelected({ id: customerId, contact: null });
                }
            });

        return () => controller.abort();
    }, [customerId, stored]);

    useEffect(() => {
        if (!open || !ready) {
            return;
        }

        const controller = new AbortController();
        const timeout = window.setTimeout(() => {
            const search = new URLSearchParams({ q: term });
            void lookup<Contact[]>(`?${search.toString()}`, controller.signal)
                .then((matches) => setResult({ term, contacts: matches }))
                .catch(() => {
                    if (!controller.signal.aborted) {
                        setResult({ term, contacts: null });
                    }
                });
        }, 220);

        return () => {
            window.clearTimeout(timeout);
            controller.abort();
        };
    }, [open, ready, term]);

    function close() {
        setOpen(false);
        window.requestAnimationFrame(() => trigger.current?.focus());
    }

    function select(match: Contact | null) {
        setSelected(match ? { id: match.id, contact: match } : null);
        onSelect(match?.id ?? null);
        close();
    }

    return (
        <>
            <button
                ref={trigger}
                type="button"
                className="pos-customer-trigger"
                aria-haspopup="dialog"
                aria-expanded={open}
                aria-label={
                    contact
                        ? `Change order customer, ${contact.name}`
                        : 'Find order customer'
                }
                onClick={() => {
                    setQuery('');
                    setResult(null);
                    setOpen(true);
                }}
            >
                <UserRound size={17} />
                <span className="pos-customer-contact">
                    <strong>
                        {contact?.name ??
                            (customerId
                                ? 'Customer selected'
                                : 'Walk-in customer')}
                    </strong>
                    {contact?.phone && <small>{contact.phone}</small>}
                    {contact?.email && <small>{contact.email}</small>}
                    {stored && !contact && <small>Details unavailable</small>}
                </span>
                <Search size={15} />
            </button>
            <Modal
                open={open}
                close={close}
                title="Find a customer"
                description="Search by phone number or customer name."
            >
                <form
                    className="pos-search"
                    onSubmit={(event) => {
                        event.preventDefault();
                        if (contacts?.length === 1) {
                            select(contacts[0]);
                        }
                    }}
                >
                    <Search size={17} />
                    <input
                        aria-label="Search by phone number or name"
                        autoComplete="off"
                        maxLength={100}
                        type="search"
                        placeholder="Phone number or name"
                        value={query}
                        onChange={(event) => setQuery(event.target.value)}
                    />
                </form>
                <div
                    className="pos-customer-results"
                    aria-busy={ready && !currentResult}
                >
                    {!ready ? (
                        <p className="pos-muted" role="status">
                            Enter at least 3 phone digits or 2 letters of a
                            name.
                        </p>
                    ) : !currentResult ? (
                        <p className="pos-muted" role="status">
                            Searching…
                        </p>
                    ) : contacts === null ? (
                        <p className="pos-muted" role="status">
                            Couldn’t load customers. Reopen the search to try
                            again.
                        </p>
                    ) : contacts?.length ? (
                        <ul aria-label="Matching customers">
                            {contacts.map((match) => (
                                <li key={match.id}>
                                    <button
                                        type="button"
                                        onClick={() => select(match)}
                                    >
                                        <span className="pos-customer-contact">
                                            <strong>{match.name}</strong>
                                            {match.phone && (
                                                <small>{match.phone}</small>
                                            )}
                                            {match.email && (
                                                <small>{match.email}</small>
                                            )}
                                        </span>
                                    </button>
                                </li>
                            ))}
                        </ul>
                    ) : (
                        <p className="pos-muted" role="status">
                            No matching customers.
                        </p>
                    )}
                </div>
                <button
                    type="button"
                    className="pos-button"
                    onClick={() => select(null)}
                >
                    Use walk-in customer
                </button>
            </Modal>
        </>
    );
}
