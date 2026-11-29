import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AuthLayout from '@/layouts/auth-layout';
import { formatRupiah } from '@/lib/format';
import type { SubscriptionPlan } from '@/types/platform';
import { Head, Link, useForm } from '@inertiajs/react';
import { LoaderCircle } from 'lucide-react';
import { FormEventHandler } from 'react';

type RegisterForm = {
    business_name: string;
    business_type: string;
    owner_name: string;
    username: string;
    email: string;
    phone: string;
    password: string;
    password_confirmation: string;
    plan_id: number | '';
    [key: string]: string | number;
};

export default function Register({ plans }: { plans: SubscriptionPlan[] }) {
    const { data, setData, post, processing, errors } = useForm<RegisterForm>({
        business_name: '',
        business_type: '',
        owner_name: '',
        username: '',
        email: '',
        phone: '',
        password: '',
        password_confirmation: '',
        plan_id: plans[0]?.id ?? '',
    });

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        post(route('register'));
    };

    return (
        <AuthLayout title="Daftar usaha baru" description="Mulai trial satu bulan dengan paket pilihan Anda">
            <Head title="Daftar" />

            {plans.length === 0 ? (
                <p className="text-sm">Paket belum tersedia. Hubungi administrator platform.</p>
            ) : (
                <form className="flex flex-col gap-6" onSubmit={submit}>
                    <fieldset className="grid gap-3">
                        <legend className="mb-2 text-sm font-medium">Pilih paket</legend>
                        {plans.map((plan) => (
                            <label
                                key={plan.id}
                                className={`flex cursor-pointer items-start gap-3 rounded-md border p-3 ${data.plan_id === plan.id ? 'border-primary bg-accent' : ''}`}
                            >
                                <input
                                    type="radio"
                                    name="plan_id"
                                    value={plan.id}
                                    checked={data.plan_id === plan.id}
                                    onChange={() => setData('plan_id', plan.id)}
                                    className="mt-1"
                                />
                                <span className="grid gap-1">
                                    <span className="text-sm font-medium">{plan.name}</span>
                                    <span className="text-muted-foreground text-sm">
                                        {formatRupiah(plan.price)} / {plan.interval_months} bulan
                                    </span>
                                    {plan.description && <span className="text-muted-foreground text-xs">{plan.description}</span>}
                                </span>
                            </label>
                        ))}
                        <InputError message={errors.plan_id} />
                    </fieldset>

                    <div className="grid gap-2">
                        <Label htmlFor="business_name">Nama usaha</Label>
                        <Input id="business_name" value={data.business_name} onChange={(e) => setData('business_name', e.target.value)} required />
                        <InputError message={errors.business_name} />
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="business_type">Jenis usaha (opsional)</Label>
                        <Input id="business_type" value={data.business_type} onChange={(e) => setData('business_type', e.target.value)} />
                        <InputError message={errors.business_type} />
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="owner_name">Nama pemilik</Label>
                        <Input id="owner_name" value={data.owner_name} onChange={(e) => setData('owner_name', e.target.value)} required />
                        <InputError message={errors.owner_name} />
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="username">Username</Label>
                        <Input
                            id="username"
                            autoComplete="username"
                            value={data.username}
                            onChange={(e) => setData('username', e.target.value)}
                            required
                        />
                        <InputError message={errors.username} />
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="email">Email</Label>
                        <Input
                            id="email"
                            type="email"
                            autoComplete="email"
                            value={data.email}
                            onChange={(e) => setData('email', e.target.value)}
                            required
                        />
                        <InputError message={errors.email} />
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="phone">Telepon (opsional)</Label>
                        <Input id="phone" type="tel" value={data.phone} onChange={(e) => setData('phone', e.target.value)} />
                        <InputError message={errors.phone} />
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="password">Password</Label>
                        <Input
                            id="password"
                            type="password"
                            autoComplete="new-password"
                            value={data.password}
                            onChange={(e) => setData('password', e.target.value)}
                            required
                        />
                        <InputError message={errors.password} />
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="password_confirmation">Konfirmasi password</Label>
                        <Input
                            id="password_confirmation"
                            type="password"
                            autoComplete="new-password"
                            value={data.password_confirmation}
                            onChange={(e) => setData('password_confirmation', e.target.value)}
                            required
                        />
                    </div>

                    <Button type="submit" className="w-full" disabled={processing}>
                        {processing && <LoaderCircle className="size-4 animate-spin" />}
                        Daftar dan mulai trial
                    </Button>
                </form>
            )}

            <p className="text-muted-foreground text-center text-sm">
                Sudah punya akun?{' '}
                <Link href={route('login')} className="underline">
                    Masuk
                </Link>
            </p>
        </AuthLayout>
    );
}
