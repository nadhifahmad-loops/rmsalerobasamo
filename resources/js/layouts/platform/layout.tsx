import { FlashMessage } from '@/components/flash-message';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import { type SharedData } from '@/types';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { CreditCard, LayoutGrid, LogOut, ReceiptText, Settings2, Users } from 'lucide-react';

interface PlatformLayoutProps {
    children: React.ReactNode;
    title: string;
    description?: string;
}

export default function PlatformLayout({ children, title, description }: PlatformLayoutProps) {
    const page = usePage<SharedData>();
    const { auth } = page.props;
    const url = page.url as string;
    const navItems = [
        { title: 'Ringkasan', url: route('platform.dashboard'), icon: LayoutGrid },
        { title: 'Paket', url: route('platform.plans.index'), icon: Settings2 },
        { title: 'Tenant', url: route('platform.tenants.index'), icon: Users },
        { title: 'Tagihan', url: route('platform.invoices.index'), icon: ReceiptText },
        { title: 'Tagihan & Gateway', url: route('platform.billing-settings.index'), icon: CreditCard },
    ];

    return (
        <>
            <Head title={`${title} - Platform`} />
            <div className="bg-background min-h-dvh">
                <header className="border-b">
                    <div className="mx-auto flex max-w-7xl flex-wrap items-center gap-3 px-4 py-3">
                        <Link href={route('platform.dashboard')} className="text-sm font-semibold">
                            Platform POS
                        </Link>
                        <nav aria-label="Navigasi platform" className="order-3 w-full overflow-x-auto md:order-none md:ml-6 md:w-auto">
                            <ul className="flex gap-1">
                                {navItems.map((item) => {
                                    const active = url === item.url || (item.url !== route('platform.dashboard') && url.startsWith(item.url));

                                    return (
                                        <li key={item.url}>
                                            <Link
                                                href={item.url}
                                                aria-current={active ? 'page' : undefined}
                                                className={`flex min-h-10 items-center gap-2 rounded-md px-3 text-sm ${active ? 'bg-muted font-medium' : 'text-muted-foreground'}`}
                                            >
                                                <item.icon className="size-4" aria-hidden />
                                                {item.title}
                                            </Link>
                                        </li>
                                    );
                                })}
                            </ul>
                        </nav>
                        <div className="ml-auto flex items-center gap-3">
                            <span className="text-muted-foreground hidden text-sm sm:inline">{auth.user?.name}</span>
                            <Button type="button" variant="ghost" size="sm" onClick={() => router.post(route('logout'))} className="min-h-10">
                                <LogOut className="size-4" aria-hidden />
                                Keluar
                            </Button>
                        </div>
                    </div>
                </header>
                <main className="mx-auto max-w-7xl space-y-6 px-4 py-6">
                    <Heading title={title} description={description} />
                    <FlashMessage />
                    {children}
                </main>
            </div>
        </>
    );
}
