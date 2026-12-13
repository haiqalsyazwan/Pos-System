import { Link, router, usePage } from '@inertiajs/react';
import {
    ArrowLeft,
    ArrowRight,
    CircleAlert,
    Package,
    Search,
} from 'lucide-react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import type { Amount, PageData, PosPage } from './types';

export const cents = (amount: Amount) => Math.round(Number(amount) * 100);
export const titleCase = (text: string) =>
    text.replace(
        /(^|[ _-])(\w)/g,
        (_, separator: string, character: string) =>
            (separator ? ' ' : '') + character.toUpperCase(),
    );

export function money(value: number, currency: string) {
    return new Intl.NumberFormat(undefined, {
        style: 'currency',
        currency,
    }).format(value / 100);
}

export function dateTime(value: string | null) {
    if (!value) {
        return '—';
    }

    return new Intl.DateTimeFormat(undefined, {
        dateStyle: 'medium',
        timeStyle: 'short',
    }).format(new Date(value));
}

export function usePos() {
    const { auth, pos, notice, errors, registrationUrl } =
        usePage<PosPage>().props;
    return {
        auth,
        pos,
        notice,
        errors,
        registrationUrl,
        can: (permission: string) => auth.permissions.includes(permission),
        format: (amount: Amount, currency = pos.currency) =>
            money(cents(amount), currency),
    };
}

export function Brand() {
    return (
        <span className="pos-brand">
            <img
                src="/images/counterline-logo.webp"
                alt="Counterline"
                width={640}
                height={120}
            />
        </span>
    );
}

export function PageHeading({
    title,
    description,
    action,
}: {
    title: string;
    description?: string;
    action?: ReactNode;
}) {
    return (
        <header className="pos-page-heading">
            <div>
                <h1>{title}</h1>
                {description && <p>{description}</p>}
            </div>
            {action && <div className="pos-page-actions">{action}</div>}
        </header>
    );
}

export function Status({ value }: { value: string }) {
    const tone = [
        'active',
        'completed',
        'received',
        'open',
        'in stock',
    ].includes(value)
        ? 'green'
        : ['pending', 'partially received', 'low stock', 'refunded'].includes(
                value,
            )
          ? 'amber'
          : 'neutral';

    return (
        <span className={`pos-status pos-status-${tone}`}>
            <i />
            {titleCase(value)}
        </span>
    );
}

export function Empty({
    title,
    children,
}: {
    title: string;
    children?: ReactNode;
}) {
    return (
        <div className="pos-empty">
            <span>
                <Package size={23} strokeWidth={1.5} />
            </span>
            <strong>{title}</strong>
            {children && <p>{children}</p>}
        </div>
    );
}

export function SearchBox({
    url,
    initial = '',
    placeholder = 'Search…',
}: {
    url: string;
    initial?: string;
    placeholder?: string;
}) {
    const [value, setValue] = useState(initial);
    return (
        <form
            className="pos-search"
            role="search"
            onSubmit={(event) => {
                event.preventDefault();
                router.get(url, value.trim() ? { q: value.trim() } : {}, {
                    preserveState: true,
                    replace: true,
                });
            }}
        >
            <Search size={18} />
            <input
                aria-label={placeholder}
                placeholder={placeholder}
                value={value}
                onChange={(event) => setValue(event.target.value)}
            />
            <button type="submit" className="pos-search-submit">
                Search
            </button>
        </form>
    );
}

export function Pagination<T>({ data }: { data: PageData<T> }) {
    if (!data.total) {
        return null;
    }

    return (
        <footer className="pos-pagination">
            <span>
                {data.from}–{data.to} of {data.total}
            </span>
            <div>
                {data.prev_page_url && (
                    <Link
                        href={data.prev_page_url}
                        className="pos-icon-button"
                        aria-label="Previous page"
                        preserveScroll
                    >
                        <ArrowLeft size={17} />
                    </Link>
                )}
                {data.next_page_url && (
                    <Link
                        href={data.next_page_url}
                        className="pos-icon-button"
                        aria-label="Next page"
                        preserveScroll
                    >
                        <ArrowRight size={17} />
                    </Link>
                )}
            </div>
        </footer>
    );
}

export function Table({
    headers,
    children,
}: {
    headers: ReactNode[];
    children: ReactNode;
}) {
    return (
        <div className="pos-table-scroll">
            <table className="pos-table">
                <thead>
                    <tr>
                        {headers.map((header, index) => (
                            <th key={index} scope="col">
                                {header}
                            </th>
                        ))}
                    </tr>
                </thead>
                <tbody>{children}</tbody>
            </table>
        </div>
    );
}

export function Modal({
    open,
    close,
    title,
    description,
    children,
}: {
    open: boolean;
    close: () => void;
    title: string;
    description?: string;
    children: ReactNode;
}) {
    return (
        <Dialog
            open={open}
            onOpenChange={(value) => {
                if (!value) {
                    close();
                }
            }}
        >
            <DialogContent
                className="pos-modal"
                {...(!description ? { 'aria-describedby': undefined } : {})}
            >
                <DialogTitle>{title}</DialogTitle>
                {description && (
                    <DialogDescription>{description}</DialogDescription>
                )}
                {children}
            </DialogContent>
        </Dialog>
    );
}

export function FormErrors({
    errors,
}: {
    errors: Record<string, string | string[] | undefined>;
}) {
    const messages = [...new Set(Object.values(errors).flat().filter(Boolean))];

    if (!messages.length) {
        return null;
    }

    return (
        <div className="pos-error" role="alert">
            <CircleAlert size={17} />
            <ul>
                {messages.map((message) => (
                    <li key={message}>{message}</li>
                ))}
            </ul>
        </div>
    );
}

const images = new Set([
    'flat-white',
    'oat-latte',
    'croissant',
    'matcha',
    'cold-brew',
    'cookie',
    'granola',
    'toast',
]);

export function ProductImage({
    image,
    url,
    className = '',
}: {
    image: string | null;
    url?: string | null;
    className?: string;
}) {
    const [failedUrl, setFailedUrl] = useState<string | null>(null);
    const uploaded = url && failedUrl !== url ? url : null;
    const source =
        uploaded ||
        (image && images.has(image) ? `/images/${image}.webp` : null);

    return (
        <span className={`pos-product-image ${className}`}>
            {source ? (
                <img
                    src={source}
                    alt=""
                    onError={
                        uploaded ? () => setFailedUrl(uploaded) : undefined
                    }
                />
            ) : (
                <Package size={28} strokeWidth={1.25} />
            )}
        </span>
    );
}
