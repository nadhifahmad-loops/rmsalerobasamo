import { PlanForm } from '@/components/platform/plan-form';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import PlatformLayout from '@/layouts/platform/layout';
import { formatRupiah } from '@/lib/format';
import type { SubscriptionPlan } from '@/types/platform';
import { router } from '@inertiajs/react';

export default function PlatformPlans({ plans }: { plans: SubscriptionPlan[] }) {
    return (
        <PlatformLayout title="Paket langganan" description="Harga dan periode ditentukan di sini, bukan pada kode aplikasi">
            <Card>
                <CardHeader>
                    <CardTitle className="text-base">Tambah paket</CardTitle>
                </CardHeader>
                <CardContent>
                    <PlanForm action={route('platform.plans.store')} method="post" />
                </CardContent>
            </Card>

            <section className="space-y-4">
                {plans.length === 0 ? (
                    <p className="text-muted-foreground rounded-md border p-6 text-sm">
                        Belum ada paket. Tambahkan paket sebelum membuka registrasi.
                    </p>
                ) : (
                    plans.map((plan) => (
                        <Card key={plan.id}>
                            <CardHeader className="flex flex-row flex-wrap items-center justify-between gap-2">
                                <div>
                                    <CardTitle className="text-base">{plan.name}</CardTitle>
                                    <p className="text-muted-foreground text-sm">
                                        {formatRupiah(plan.price)} / {plan.interval_months} bulan · {plan.subscriptions_count ?? 0} langganan
                                    </p>
                                </div>
                                <button
                                    type="button"
                                    onClick={() => router.post(route('platform.plans.toggle', plan.id), { preserveScroll: true })}
                                    className="min-h-10 rounded-md border px-3 text-sm"
                                >
                                    {plan.is_active ? 'Nonaktifkan' : 'Aktifkan'}
                                </button>
                            </CardHeader>
                            <CardContent>
                                <details className="group">
                                    <summary className="cursor-pointer text-sm underline">Edit paket</summary>
                                    <div className="pt-4">
                                        <PlanForm key={plan.id} plan={plan} action={route('platform.plans.update', plan.id)} method="put" compact />
                                    </div>
                                </details>
                            </CardContent>
                        </Card>
                    ))
                )}
            </section>
        </PlatformLayout>
    );
}
