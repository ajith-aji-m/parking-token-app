import { LucideIcon } from 'lucide-react';

export interface Auth {
    user: User;
    organisation: { id: number; name: string } | null;
}

export interface BreadcrumbItem {
    title: string;
    href: string;
}

export interface NavGroup {
    title: string;
    items: NavItem[];
}

export interface NavItem {
    title: string;
    url: string;
    icon?: LucideIcon | null;
    isActive?: boolean;
}

export interface SharedData {
    name: string;
    quote?: { message: string; author: string };
    flash: { success?: string | null };
    auth: Auth;
    [key: string]: unknown;
}

export interface User {
    id: number;
    name: string;
    email: string;
    avatar?: string;
    email_verified_at: string | null;
    created_at: string;
    updated_at: string;
    [key: string]: unknown; // This allows for additional properties...
}

export interface Paginated<T> {
    data: T[];
    links: { url: string | null; label: string; active: boolean }[];
    current_page: number;
    last_page: number;
    total: number;
    from: number | null;
    to: number | null;
}

export interface Branch {
    id: number;
    name: string;
    address: string | null;
    capacity: number | null;
    timezone: string;
    token_prefix: string;
    open_ticket_hours: number;
    auto_print: boolean;
    upi_id: string | null;
    active: boolean;
    attendants_count?: number;
    inside_count?: number;
}

export interface Attendant {
    id: number;
    name: string;
    phone: string;
    active: boolean;
    lot_id: number | null;
    lot?: { id: number; name: string } | null;
    open_shift?: { id: number; started_at: string; cash_so_far: string | null } | null;
}

export interface RateRule {
    id: number;
    rule_type: 'hourly' | 'per_day';
    first_minutes: number;
    first_fee: string;
    per_hour_fee: string;
    daily_cap: string | null;
    day_fee: string | null;
    grace_minutes: number;
    valid_from: string;
}

export interface VehicleTypeWithRate {
    id: number;
    name: string;
    sort_order: number;
    active: boolean;
    current_rate_rule: RateRule | null;
    preview: { minutes: number; label: string; fee: number }[];
}
