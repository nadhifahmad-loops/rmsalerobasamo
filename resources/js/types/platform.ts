import type { Paginated } from '@/types/catalog';

export interface SubscriptionPlan {
    id: number;
    name: string;
    code: string;
    description: string | null;
    price: number;
    interval_months: number;
    is_active: boolean;
    sort_order: number;
    subscriptions_count?: number;
}

export interface Subscription {
    id: number;
    plan_id: number;
    status: 'trial' | 'active' | 'past_due' | 'cancelled';
    trial_ends_at: string | null;
    current_period_start: string | null;
    current_period_end: string | null;
    grandfathered: boolean;
    plan?: SubscriptionPlan | null;
}

export interface SubscriptionPayment {
    id: number;
    payment_number: string;
    amount: number;
    payment_method: string;
    gateway: string | null;
    gateway_order_id: string | null;
    gateway_reference: string | null;
    gateway_status: string | null;
    gateway_redirect_url: string | null;
    proof_url: string | null;
    note: string | null;
    status: 'pending' | 'paid' | 'rejected';
    submitted_at: string | null;
    verified_at: string | null;
    paid_at: string | null;
    rejection_reason: string | null;
}

export interface SubscriptionInvoice {
    id: number;
    tenant_id: number;
    invoice_number: string;
    plan_name: string;
    amount: number;
    period_start: string;
    period_end: string;
    due_at: string;
    status: 'unpaid' | 'pending_verification' | 'paid' | 'rejected';
    rejection_note: string | null;
    created_at: string;
    tenant?: { id: number; name: string; slug: string } | null;
    tenant_name?: string;
    subscription?: Subscription | null;
    payments?: SubscriptionPayment[];
}

export interface PlatformTenant {
    id: number;
    name: string;
    slug: string;
    email: string | null;
    phone: string | null;
    status: 'active' | 'suspended' | 'inactive';
    created_at: string;
    subscription?: Subscription | null;
}

export interface PlatformMetrics {
    mrr: number;
    revenue: number;
    tenants: number;
    pending_verification: number;
}

export type PlatformInvoicePage = Paginated<SubscriptionInvoice>;
export type PlatformTenantPage = Paginated<PlatformTenant>;
