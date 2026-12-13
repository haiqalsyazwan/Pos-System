import { Link } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { Brand } from '@/components/pos/ui';

export default function AuthLayout({
    title = '',
    description = '',
    children,
}: {
    title?: string;
    description?: string;
    children: ReactNode;
}) {
    return (
        <div className="pos-auth">
            <div className="pos-auth-panel">
                <Link href="/" aria-label="Counterline home">
                    <Brand />
                </Link>
                <main className="pos-auth-form">
                    <h1>{title}</h1>
                    {description && <p>{description}</p>}
                    {children}
                </main>
            </div>
            <div className="pos-auth-visual">
                <img src="/images/flat-white.webp" alt="" />
            </div>
        </div>
    );
}
