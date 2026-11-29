import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import type { SubscriptionPlan } from '@/types/platform';
import { useForm } from '@inertiajs/react';
import { LoaderCircle } from 'lucide-react';
import { FormEventHandler } from 'react';

type PlanFormValue = {
    name: string;
    code: string;
    description: string;
    price: string | number;
    interval_months: string | number;
    sort_order: string | number;
    is_active: boolean;
    [key: string]: string | number | boolean;
};

interface Props {
    plan?: SubscriptionPlan;
    action: string;
    method: 'post' | 'put';
    compact?: boolean;
}

export function PlanForm({ plan, action, method, compact = false }: Props) {
    const { data, setData, submit, processing, errors, reset } = useForm<PlanFormValue>({
        name: plan?.name ?? '',
        code: plan?.code ?? '',
        description: plan?.description ?? '',
        price: plan?.price ?? '',
        interval_months: plan?.interval_months ?? 1,
        sort_order: plan?.sort_order ?? 0,
        is_active: plan?.is_active ?? true,
    });

    const onSubmit: FormEventHandler = (e) => {
        e.preventDefault();
        submit(method, action, {
            preserveScroll: true,
            onSuccess: () => {
                if (!plan) {
                    reset();
                }
            },
        });
    };

    return (
        <form onSubmit={onSubmit} className="grid gap-3 sm:grid-cols-2">
            <div className="grid gap-2">
                <Label htmlFor={`name-${plan?.id ?? 'new'}`}>Nama paket</Label>
                <Input id={`name-${plan?.id ?? 'new'}`} value={data.name} onChange={(e) => setData('name', e.target.value)} required />
                <InputError message={errors.name} />
            </div>
            <div className="grid gap-2">
                <Label htmlFor={`code-${plan?.id ?? 'new'}`}>Kode</Label>
                <Input
                    id={`code-${plan?.id ?? 'new'}`}
                    value={data.code}
                    onChange={(e) => setData('code', e.target.value.toLowerCase())}
                    pattern="[a-z0-9-]+"
                    required
                />
                <InputError message={errors.code} />
            </div>
            <div className="grid gap-2 sm:col-span-2">
                <Label htmlFor={`description-${plan?.id ?? 'new'}`}>Deskripsi (opsional)</Label>
                <Input
                    id={`description-${plan?.id ?? 'new'}`}
                    value={data.description}
                    onChange={(e) => setData('description', e.target.value)}
                    maxLength={500}
                />
                <InputError message={errors.description} />
            </div>
            <div className="grid gap-2">
                <Label htmlFor={`price-${plan?.id ?? 'new'}`}>Harga per periode (Rp)</Label>
                <Input
                    id={`price-${plan?.id ?? 'new'}`}
                    type="number"
                    min={0}
                    value={data.price}
                    onChange={(e) => setData('price', e.target.value)}
                    required
                />
                <InputError message={errors.price} />
            </div>
            <div className="grid gap-2">
                <Label htmlFor={`interval-${plan?.id ?? 'new'}`}>Lama periode (bulan)</Label>
                <Input
                    id={`interval-${plan?.id ?? 'new'}`}
                    type="number"
                    min={1}
                    max={24}
                    value={data.interval_months}
                    onChange={(e) => setData('interval_months', e.target.value)}
                    required
                />
                <InputError message={errors.interval_months} />
            </div>
            <div className="grid gap-2">
                <Label htmlFor={`sort-${plan?.id ?? 'new'}`}>Urutan</Label>
                <Input
                    id={`sort-${plan?.id ?? 'new'}`}
                    type="number"
                    min={0}
                    value={data.sort_order}
                    onChange={(e) => setData('sort_order', e.target.value)}
                />
                <InputError message={errors.sort_order} />
            </div>
            <label className="flex min-h-10 items-center gap-2 self-end text-sm">
                <Checkbox id={`active-${plan?.id ?? 'new'}`} checked={data.is_active} onCheckedChange={(v) => setData('is_active', v === true)} />
                Tersedia saat registrasi
            </label>
            <div className={compact ? '' : 'sm:col-span-2'}>
                <Button type="submit" disabled={processing}>
                    {processing && <LoaderCircle className="size-4 animate-spin" />}
                    {plan ? 'Simpan perubahan' : 'Tambah paket'}
                </Button>
            </div>
        </form>
    );
}
