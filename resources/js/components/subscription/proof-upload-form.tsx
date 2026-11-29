import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import type { SubscriptionInvoice } from '@/types/platform';
import { useForm } from '@inertiajs/react';
import { LoaderCircle } from 'lucide-react';
import { FormEventHandler } from 'react';

type ProofForm = {
    proof: File | null;
    note: string;
    [key: string]: File | string | null;
};

export function ProofUploadForm({ invoice }: { invoice: SubscriptionInvoice }) {
    const { data, setData, post, processing, errors, reset } = useForm<ProofForm>({
        proof: null,
        note: '',
    });

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        post(route('subscription.proof.store', invoice.id), {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => reset(),
        });
    };

    return (
        <form onSubmit={submit} className="mt-4 grid gap-3 border-t pt-4 sm:grid-cols-2">
            <div className="grid gap-2">
                <Label htmlFor={`proof-${invoice.id}`}>Bukti transfer</Label>
                <Input
                    id={`proof-${invoice.id}`}
                    type="file"
                    accept="image/jpeg,image/png,image/webp,application/pdf"
                    onChange={(e) => setData('proof', e.target.files?.[0] ?? null)}
                    required
                />
                <InputError message={errors.proof} />
            </div>
            <div className="grid gap-2">
                <Label htmlFor={`note-${invoice.id}`}>Catatan (opsional)</Label>
                <Input id={`note-${invoice.id}`} value={data.note} onChange={(e) => setData('note', e.target.value)} maxLength={500} />
                <InputError message={errors.note} />
            </div>
            <div className="sm:col-span-2">
                <Button type="submit" disabled={processing || data.proof === null} className="min-h-10">
                    {processing && <LoaderCircle className="size-4 animate-spin" />}
                    Kirim bukti
                </Button>
            </div>
        </form>
    );
}
