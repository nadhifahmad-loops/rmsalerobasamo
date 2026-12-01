import type { Paginated } from '@/types/catalog';

export type SubscriptionStatus = 'trialing' | 'active' | 'past_due' | 'expired' | 'canceled' | 'suspended';

export type InvoiceStatus = 'pending' | 'awaiting_payment' | 'paid' | 'failed' | 'expired' | 'canceled' | 'refunded';

export type PaymentStatus = 'pending' | 'paid' | 'failed' | 'expired' | 'canceled' | 'refunded';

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
    status: SubscriptionStatus;
    trial_ends_at: string | null;
    current_period_start: string | null;
    current_period_end: string | null;
    grace_until?: string | null;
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
    gateway_checkout_id?: string | null;
    gateway_reference: string | null;
    gateway_status: string | null;
    gateway_redirect_url: string | null;
    proof_url: string | null;
    note: string | null;
    status: PaymentStatus;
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
    status: InvoiceStatus;
    rejection_note: string | null;
    reminder_sent_at?: string | null;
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
    awaiting_payment: number;
    failed_payments: number;
    gateway_transactions: number;
}

export interface BillingSettingsData {
    settings: { grace_days: number };
    gateway: {
        name: string;
        credentials_configured: boolean;
        webhook_configured: boolean;
        webhook_url: string;
    };
}

export type PlatformInvoicePage = Paginated<SubscriptionInvoice>;
export type PlatformTenantPage = Paginated<PlatformTenant>;
