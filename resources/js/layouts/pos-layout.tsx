import { Link, usePage } from '@inertiajs/react';
import {
    Archive,
    BarChart3,
    ChevronDown,
    ChevronRight,
    CircleCheck,
    ClipboardList,
    CreditCard,
    Grid2X2,
    LayoutDashboard,
    LogOut,
    Menu,
    Package,
    ReceiptText,
    ScanLine,
    Settings,
    ShieldCheck,
    ShoppingBasket,
    Timer,
    Truck,
    UserRound,
    Users,
    X,
} from 'lucide-react';
import { useState } from 'react';
import type { PropsWithChildren } from 'react';
import { Brand, usePos } from '@/components/pos/ui';
import '../../css/pos.css';

const groups = [
    {
        label: 'Workspace',
        items: [
            {
                label: 'Overview',
                href: '/dashboard',
                icon: LayoutDashboard,
                permissions: ['view dashboard'],
            },
            {
                label: 'Register',
                href: '/checkout',
                icon: ScanLine,
                permissions: [
                    'create sales',
                    'create payments',
                    'view products',
                ],
            },
            {
                label: 'Sales',
                href: '/sales',
                icon: ReceiptText,
                permissions: ['view sales'],
            },
            {
                label: 'Customers',
                href: '/catalog/customers',
                icon: UserRound,
                permissions: ['view customers'],
            },
        ],
    },
    {
        label: 'Store management',
        items: [
            {
                label: 'Products',
                href: '/catalog/products',
                icon: Package,
                permissions: ['view products'],
            },
            {
                label: 'Categories',
                href: '/catalog/categories',
                icon: Grid2X2,
                permissions: ['view categories'],
            },
            {
                label: 'Inventory',
                href: '/inventory',
                icon: Archive,
                permissions: ['view inventory'],
            },
            {
                label: 'Purchases',
                href: '/purchases',
                icon: ShoppingBasket,
                permissions: ['view purchases'],
            },
            {
                label: 'Suppliers',
                href: '/catalog/suppliers',
                icon: Truck,
                permissions: ['view suppliers'],
            },
        ],
    },
    {
        label: 'Operations',
        items: [
            {
                label: 'Payments',
                href: '/payments',
                icon: CreditCard,
                permissions: ['view payments'],
            },
            {
                label: 'Registers',
                href: '/catalog/registers',
                icon: ClipboardList,
                permissions: ['view registers'],
            },
            {
                label: 'Shifts',
                href: '/shifts',
                icon: Timer,
                permissions: ['view cashier shifts'],
            },
            {
                label: 'Reports',
                href: '/reports',
                icon: BarChart3,
                permissions: ['view reports'],
            },
            {
                label: 'Staff',
                href: '/staff/users',
                icon: Users,
                permissions: ['view users'],
            },
            {
                label: 'Roles',
                href: '/staff/roles',
                icon: ShieldCheck,
                permissions: ['view roles'],
            },
        ],
    },
];

export default function PosLayout({ children }: PropsWithChildren) {
    const path = usePage().url.split('?')[0];
    const { can, auth, pos, notice } = usePos();
    const [menuOpen, setMenuOpen] = useState(false);
    const [accountOpen, setAccountOpen] = useState(false);
    const accessible = (permissions: string[]) => permissions.every(can);
    const active = (destination: string) =>
        path === destination || path.startsWith(`${destination}/`);
    const current = groups
        .flatMap((group) => group.items)
        .find((item) => active(item.href));
    const initials =
        auth.user?.name
            .split(' ')
            .slice(0, 2)
            .map((word) => word[0])
            .join('') || 'U';

    return (
        <div className="pos-shell">
            {menuOpen && (
                <button
                    className="pos-mobile-overlay"
                    aria-label="Close navigation"
                    onClick={() => setMenuOpen(false)}
                />
            )}
            <aside
                className={`pos-sidebar ${menuOpen ? 'pos-sidebar-open' : ''}`}
            >
                <Link
                    href={can('view dashboard') ? '/dashboard' : '/'}
                    className="pos-brand-link"
                    onClick={() => setMenuOpen(false)}
                >
                    <Brand />
                </Link>
                <button
                    type="button"
                    className="pos-icon-button pos-close-sidebar"
                    aria-label="Close navigation"
                    onClick={() => setMenuOpen(false)}
                >
                    <X size={19} />
                </button>
                <div className="pos-location">
                    <span className="pos-location-icon">
                        <ShoppingBasket size={16} />
                    </span>
                    <div>
                        <strong>{pos.store}</strong>
                        <span>Point of sale</span>
                    </div>
                </div>
                <nav className="pos-nav" aria-label="POS navigation">
                    {groups.map((group) => {
                        const items = group.items.filter((item) =>
                            accessible(item.permissions),
                        );
                        return (
                            items.length > 0 && (
                                <div
                                    className="pos-nav-group"
                                    key={group.label}
                                >
                                    <h2>{group.label}</h2>
                                    {items.map(
                                        ({ href, icon: Icon, label }) => (
                                            <Link
                                                key={href}
                                                href={href}
                                                aria-current={
                                                    active(href)
                                                        ? 'page'
                                                        : undefined
                                                }
                                                className={`pos-nav-link ${active(href) ? 'pos-nav-active' : ''}`}
                                                onClick={() =>
                                                    setMenuOpen(false)
                                                }
                                            >
                                                <Icon
                                                    size={17}
                                                    strokeWidth={1.75}
                                                />
                                                <span>{label}</span>
                                            </Link>
                                        ),
                                    )}
                                </div>
                            )
                        );
                    })}
                </nav>
                <div className="pos-user-area">
                    {accountOpen && (
                        <div className="pos-account-menu">
                            <Link
                                href="/settings/profile"
                                onClick={() => {
                                    setMenuOpen(false);
                                    setAccountOpen(false);
                                }}
                            >
                                <Settings size={16} /> Account settings
                            </Link>
                            <Link href="/logout" method="post" as="button">
                                <LogOut size={16} /> Sign out
                            </Link>
                        </div>
                    )}
                    <button
                        className="pos-user-button"
                        type="button"
                        aria-expanded={accountOpen}
                        onClick={() => setAccountOpen((open) => !open)}
                    >
                        <span className="pos-avatar">{initials}</span>
                        <span className="pos-user-name">
                            <strong>{auth.user?.name}</strong>
                            <span>{auth.roles.join(', ') || 'Account'}</span>
                        </span>
                        <ChevronDown size={15} />
                    </button>
                </div>
            </aside>
            <div className="pos-main">
                <header className="pos-topbar">
                    <button
                        type="button"
                        className="pos-icon-button pos-menu-trigger"
                        aria-label="Open navigation"
                        onClick={() => setMenuOpen(true)}
                    >
                        <Menu size={20} />
                    </button>
                    <div className="pos-breadcrumb">
                        <span>Workspace</span>
                        <ChevronRight size={14} />
                        <strong>{current?.label || 'Settings'}</strong>
                    </div>
                    <div className="pos-top-store">
                        <span />
                        {pos.store}
                    </div>
                </header>
                {notice && (
                    <div className="pos-notice" role="status">
                        <CircleCheck size={17} />
                        {notice}
                    </div>
                )}
                <main id="main-content">{children}</main>
            </div>
        </div>
    );
}
