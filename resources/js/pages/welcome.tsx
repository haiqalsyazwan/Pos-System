import { Head, Link } from '@inertiajs/react';
import { ArrowRight } from 'lucide-react';
import { Brand, ProductImage, usePos } from '@/components/pos/ui';

export default function Welcome() {
    const { auth, can, registrationUrl } = usePos();
    const destination = auth.user
        ? can('create sales') && can('create payments') && can('view products')
            ? '/checkout'
            : can('view dashboard')
              ? '/dashboard'
              : '/settings/profile'
        : '/login';
    const action = auth.user ? 'Open workspace' : 'Sign in';

    return (
        <>
            <Head title="Point of sale" />
            <div className="pos-landing">
                <div className="pos-landing-inner">
                    <nav className="pos-landing-nav">
                        <Link href="/" aria-label="Counterline home">
                            <Brand />
                        </Link>
                        <div className="pos-actions justify-end">
                            <Link className="pos-button" href={destination}>
                                {action}
                            </Link>
                            {registrationUrl && (
                                <Link
                                    className="pos-button"
                                    href={registrationUrl}
                                >
                                    Register
                                </Link>
                            )}
                        </div>
                    </nav>
                    <main className="pos-landing-hero">
                        <div>
                            <h1>Point of sale for your store.</h1>
                            <p>
                                Checkout, inventory, and cash reconciliation in
                                one place.
                            </p>
                            <Link
                                className="pos-button pos-primary"
                                href={destination}
                            >
                                {action}
                                <ArrowRight size={17} />
                            </Link>
                        </div>
                        <ProductImage image="flat-white" />
                    </main>
                </div>
            </div>
        </>
    );
}
