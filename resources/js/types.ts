import type { PageProps as InertiaPageProps } from '@inertiajs/core';

export type Digits = 'bn' | 'en';
export type Verdict = 'LIKELY' | 'GAP_LIKELY' | 'NEEDS_DOC' | 'BLOCKED' | 'MEETS' | 'FIXABLE' | 'FAILS' | 'REVIEW';

export interface Access {
    state: 'trial' | 'active' | 'grace' | 'read_only';
    plan: string | null;
    plan_code: string | null;
    ends_at: string | null;
    features: Record<string, number | null>;
    analyses_used: number;
}

export interface Shared extends InertiaPageProps {
    locale: 'bn' | 'en';
    digits: Digits;
    supportEmail: string;
    flash: { success: string | null; error: string | null; invite_link: string | null };
    auth: {
        user: {
            id: number;
            name: string;
            email: string;
            phone: string | null;
            locale: 'bn' | 'en';
            digits: Digits;
            email_verified_at: string | null;
        } | null;
    };
    company: {
        id: number;
        name: string;
        role: 'owner' | 'manager' | 'member';
        readOnly: boolean;
        access: Access;
        all: { id: number; name: string }[];
    } | null;
    unread: number;
    announcement: { id: number; title: string; body: string } | null;
    freshness: { checked_at: string | null; stale: boolean } | null;
    admin: { name: string; admin_role: string } | null;
}

export interface Check {
    key: string;
    clause: string | null;
    min: string | null;
    max: string | null;
    have: string | null;
    short: string | null;
    status: 'above' | 'between' | 'below' | 'missing';
    source: string;
    confidence: string | null;
}

export interface TenderRow {
    id: number;
    external_id: string;
    title: string;
    office: string | null;
    district: string | null;
    district_text: string | null;
    method: string | null;
    closes_at: string;
    published_at: string | null;
    live: boolean;
    estimate: string | null;
    estimate_confidence: string;
    amendments: number;
    work_types: string[];
    tracked: boolean;
    score: number | null;
    verdict: Verdict | null;
    reason: string | null;
    gap: Check | null;
}

export interface Change {
    field: string;
    old: string | null;
    new: string | null;
}

export interface TenderDetail extends TenderRow {
    reference: string | null;
    status: string;
    nature: string;
    method_label: string | null;
    organisation: string | null;
    app_id: string | null;
    package_no: string | null;
    eligibility_excerpt: string | null;
    document_price: string | null;
    security_amount: string | null;
    duration_months: number | null;
    document_last_sale_at: string | null;
    meeting_at: string | null;
    opens_at: string | null;
    security_last_at: string | null;
    detail_fetched_at: string | null;
    valid_until: string | null;
    source: string;
    official_url: string | null;
    lots: {
        lot_no: string;
        title: string;
        location: string | null;
        security_amount: string | null;
        starts_on: string | null;
        completes_on: string | null;
    }[];
    versions: { version: number; changes: Change[]; at: string }[];
}

export interface Named {
    code: string;
    name_bn: string;
    name_en: string;
}

export interface Page<T> {
    data: T[];
    current_page: number;
    last_page: number;
    total: number;
    prev_page_url: string | null;
    next_page_url: string | null;
}

export interface Plan {
    id: number;
    code: string;
    name: string;
    features: Record<string, number | null>;
    prices: Record<string, string>;
}
