export const lifecycleLabels: Record<string, string> = {
    eol: 'EOL',
    obsolete: 'Obsolete',
    hard_to_find: 'Hard to Find',
    nrnd: 'NRND',
    active: 'Active',
};

export const lifecycleStyles: Record<string, string> = {
    eol: 'border-rose-500/30 bg-rose-500/10 text-rose-700 dark:text-rose-300',
    obsolete: 'border-red-500/30 bg-red-500/10 text-red-700 dark:text-red-300',
    hard_to_find:
        'border-violet-500/30 bg-violet-500/10 text-violet-700 dark:text-violet-300',
    nrnd: 'border-amber-500/35 bg-amber-500/10 text-amber-800 dark:text-amber-300',
    active: 'border-emerald-500/30 bg-emerald-500/10 text-emerald-700 dark:text-emerald-300',
};

export const requestStatusLabels: Record<string, string> = {
    open: 'Open',
    sourcing: 'Sourcing',
    quoted: 'Quotes Received',
    fulfilled: 'Fulfilled',
    cancelled: 'Cancelled',
};

export const requestStatusStyles: Record<string, string> = {
    open: 'border-sky-500/30 bg-sky-500/10 text-sky-800 dark:text-sky-300',
    sourcing:
        'border-amber-500/35 bg-amber-500/10 text-amber-800 dark:text-amber-300',
    quoted: 'border-emerald-500/30 bg-emerald-500/10 text-emerald-800 dark:text-emerald-300',
    fulfilled:
        'border-slate-500/30 bg-slate-500/10 text-slate-700 dark:text-slate-300',
    cancelled:
        'border-rose-500/30 bg-rose-500/10 text-rose-700 dark:text-rose-300',
};

export const compatibilityLabels: Record<string, string> = {
    form_fit_function: 'Form-Fit-Function',
    pin_compatible: 'Pin-Compatible',
    functional_equivalent: 'Functional Equivalent',
};

export const confidenceLabels: Record<string, string> = {
    verified: 'Verified Drop-In',
    engineering_review: 'Engineering Review',
    candidate: 'Candidate',
};

export const sourceTypeLabels: Record<string, string> = {
    oem_excess: 'OEM Excess',
    factory_surplus: 'Factory Surplus',
    authorized_channel: 'Authorized Channel',
    verified_broker: 'Verified Broker',
    unclassified: 'Unclassified',
};

export const urgencyLabels: Record<string, string> = {
    standard: 'Standard',
    urgent: 'Urgent',
    production_stop: 'Production Stop',
};

export const lifecycleNeedLabels: Record<string, string> = {
    eol: 'EOL / Last-Time Buy',
    obsolete: 'Obsolete Replacement',
    hard_to_find: 'Hard-to-Find',
    excess_recovery: 'OEM Excess Recovery',
    cost_reduction: 'Cost Reduction',
};

export const verificationLabels: Record<string, string> = {
    authenticated: 'Fully Authenticated',
    screened: 'Screened',
    standard: 'Standard',
    unverified: 'Unverified',
};

export function formatMoney(value?: number | string | null): string {
    if (value === null || value === undefined || value === '') {
        return '—';
    }

    return new Intl.NumberFormat('en-US', {
        style: 'currency',
        currency: 'USD',
        minimumFractionDigits: 2,
        maximumFractionDigits: 2,
    }).format(Number(value));
}

export function formatNumber(value?: number | string | null): string {
    if (value === null || value === undefined || value === '') {
        return '—';
    }

    return new Intl.NumberFormat('en-US').format(Number(value));
}

export function formatDate(value?: string | null): string {
    if (!value) {
        return '—';
    }

    const date = new Date(`${value}T00:00:00`);
    return Number.isNaN(date.getTime())
        ? value
        : new Intl.DateTimeFormat('en-US', {
              month: 'short',
              day: 'numeric',
              year: 'numeric',
          }).format(date);
}

export function replacementLabel(value?: string | null): string {
    if (!value) {
        return 'None listed';
    }

    return confidenceLabels[value] ?? value;
}
