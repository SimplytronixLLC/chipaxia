<script setup lang="ts">
import { Head, useForm, router } from '@inertiajs/vue3';
import { computed, ref, onMounted, onUnmounted } from 'vue';
import AdminLayout from '@/layouts/AdminLayout.vue';
import AdminChoice from '@/components/AdminChoice.vue';
import SupplierAutocomplete from '@/components/SupplierAutocomplete.vue';

type TaxLine = {
    id: number;
    part_number: string;
    manufacturer: string;
    date_code: string;
    lead_time: string;
    part_condition: string;
    packaging?: string | null;
    quantity: number;
    unit_price_scaled: number;
    tax_rate_basis_points: number | null;
};
type Rfq = {
    id: number;
    reference: string;
    company: string;
    contact_name: string;
    contact_email: string;
    country_code: string | null;
    part_number: string;
    manufacturer: string | null;
    quantity: number;
};
type Offer = {
    external_key?: string;
    saved_id?: number;
    sync_status?: string;
    erp_reference?: string | null;
    sync_error?: string | null;
    recovering?: boolean;
    recovery_message?: string;
    saved_context?: string;
    saving?: boolean;
    save_error?: string;
    supplier_reference: string;
    manufacturer: string;
    quantity: number;
    date_code: string;
    lead_time: string;
    part_condition: string;
    packaging?: string | null;
    cost: string;
};
type Line = {
    offers: Offer[];
    selected_offer: number | null;
    part_number: string;
    manufacturer: string;
    quantity: number;
    date_code: string;
    lead_time: string;
    part_condition: string;
    packaging?: string | null;
    supplier_reference: string;
    cost: string;
    price: string;
};
const props = defineProps<{
    rfqs: Rfq[];
    suppliers: {
        supplier_reference: string;
        supplier_name: string;
        erp_supplier_code: string;
        active: boolean | number;
    }[];
    quotations: {
        id: number;
        customer_company: string;
        sourcing_request_id: number;
        rfq_reference: string | null;
        payment_terms: string | null;
        delivery_terms: string | null;
        currency: string;
        status: string;
        valid_until: string;
        tax_confirmed_at: string | null;
        external_key: string | null;
        erp_sync_status: string;
        erp_validation_status: string;
        pdf_ready: boolean;
        pdf_sha256: string | null;
        email_status: string | null;
        email_enabled: boolean;
        customer_name: string;
        customer_email: string;
        erp_reference: string | null;
        lines: TaxLine[];
    }[];
}>();
const showCreate = ref(false);
const quoteSearch = ref('');
const quoteFilter = ref('all');
const expandedQuotes = ref<Record<number, boolean>>({});
const dashboardStats = computed(() => [
    {
        label: 'Recent quotations',
        value: props.quotations.length,
        key: 'all',
        tone: 'bg-slate-100 text-slate-700',
    },
    {
        label: 'Drafts',
        value: props.quotations.filter((q) => q.status === 'draft').length,
        key: 'draft',
        tone: 'bg-amber-100 text-amber-800',
    },
    {
        label: 'Approved',
        value: props.quotations.filter((q) => q.status === 'approved').length,
        key: 'approved',
        tone: 'bg-emerald-100 text-emerald-800',
    },
    {
        label: 'Email submitted',
        value: props.quotations.filter((q) => q.email_status === 'submitted')
            .length,
        key: 'sent',
        tone: 'bg-blue-100 text-blue-800',
    },
]);
const visibleQuotes = computed(() =>
    props.quotations.filter((q) => {
        const term = quoteSearch.value.trim().toLowerCase();
        return (
            (quoteFilter.value === 'all' ||
                (quoteFilter.value === 'sent'
                    ? q.email_status === 'submitted'
                    : q.status === quoteFilter.value)) &&
            (!term ||
                [
                    q.id,
                    q.erp_reference,
                    q.rfq_reference,
                    q.customer_company,
                    q.customer_email,
                    ...q.lines.map((l) => l.part_number),
                ]
                    .join(' ')
                    .toLowerCase()
                    .includes(term))
        );
    }),
);
function quoteValue(q: (typeof props.quotations)[number]) {
    const cents = q.lines.reduce((sum, l) => {
        const net =
            (BigInt(l.unit_price_scaled) * BigInt(l.quantity) + 50n) / 100n;
        return (
            sum +
            net +
            (net * BigInt(l.tax_rate_basis_points ?? 0) + 5000n) / 10000n
        );
    }, 0n);
    return new Intl.NumberFormat('en-US', {
        style: 'currency',
        currency: 'USD',
    }).format(Number(cents) / 100);
}
function quoteStage(q: (typeof props.quotations)[number]) {
    if (
        q.email_status === 'write_uncertain' ||
        q.erp_sync_status === 'write_uncertain' ||
        q.erp_validation_status === 'write_uncertain'
    )
        return 'Needs review';
    if (q.email_status === 'submitted') return 'Email submitted';
    if (q.pdf_ready) return 'PDF ready';
    if (q.status === 'approved') return 'Approved';
    if (q.erp_sync_status === 'synced') return 'Awaiting approval';
    if (q.external_key) return 'ERP processing';
    return q.tax_confirmed_at ? 'Ready to sync' : 'Confirm tax';
}
const taxRates = ref<Record<number, string>>({});
const taxChecks = ref<Record<number, boolean>>({});
const taxBusy = ref<number | null>(null);
const taxError = ref<Record<number, string>>({});
const syncBusy = ref<number | null>(null);
const syncError = ref<Record<number, string>>({});
const approvalChecks = ref<Record<number, boolean>>({});
const emailDrafts = ref<
    Record<
        number,
        {
            subject: string;
            body: string;
            confirmed: boolean;
            pdf_sha256: string | null;
        }
    >
>({});
function emailPreviewBlocks(body: string) {
    const labels = [
        'Part Number',
        'Manufacturer',
        'Quantity',
        'Date Code',
        'Lead Time',
        'Condition',
        'Packaging',
        'Unit Price',
        'Line Subtotal',
        'Tax',
        'Line Total',
    ];
    return body
        .replace(/\r\n?/g, '\n')
        .split(/\n[ \t]*\n/)
        .map((block) => {
            const lines = block.split('\n');
            const cells: { label: string; value: string }[] = [];
            if (lines.length === 12 && /^Line [0-9]+$/.test(lines[0])) {
                for (const [i, label] of labels.entries()) {
                    const line = lines[i + 1];
                    const match =
                        label === 'Tax'
                            ? line.match(/^(Tax \([0-9]+\.[0-9]{2}%\)): (.*)$/)
                            : line.startsWith(label + ': ')
                              ? [line, label, line.slice(label.length + 2)]
                              : null;
                    if (!match) break;
                    cells.push({ label: match[1], value: match[2] });
                }
            }
            return {
                text: lines
                    .filter((l) => !l.startsWith('Customer: '))
                    .join('\n'),
                title: lines[0],
                cells: cells.length === labels.length ? cells : [],
            };
        });
}
function emailRows(body: string) {
    return emailPreviewBlocks(body).filter((b) => b.cells.length === 11);
}
function previewEmail(q: (typeof props.quotations)[number]) {
    const usd = (n: bigint, places = 2) =>
        'USD ' +
        String(n / 10n ** BigInt(places)) +
        '.' +
        String(n % 10n ** BigInt(places)).padStart(places, '0');
    let subtotal = 0n,
        tax = 0n;
    const lines = q.lines.map((l, i) => {
        const net =
            (BigInt(l.unit_price_scaled) * BigInt(l.quantity) + 50n) / 100n;
        const rate = BigInt(l.tax_rate_basis_points ?? 0);
        const lineTax = (net * rate + 5000n) / 10000n;
        subtotal += net;
        tax += lineTax;
        return [
            'Line ' + (i + 1),
            'Part Number: ' + l.part_number,
            'Manufacturer: ' + l.manufacturer,
            'Quantity: ' + l.quantity + ' PCS',
            'Date Code: ' + l.date_code,
            'Lead Time: ' + l.lead_time,
            'Condition: ' + l.part_condition,
            'Packaging: ' + (l.packaging || 'Not specified'),
            'Unit Price: ' + usd(BigInt(l.unit_price_scaled), 4),
            'Line Subtotal: ' + usd(net),
            'Tax (' + (Number(rate) / 100).toFixed(2) + '%): ' + usd(lineTax),
            'Line Total: ' + usd(net + lineTax),
        ].join('\n');
    });
    const rfq = q.rfq_reference;
    emailDrafts.value[q.id] = {
        subject: 'Quotation ' + q.erp_reference + ' | Chipaxia',
        body: [
            'Dear ' + q.customer_name + ',',
            'Thank you for your enquiry. Please find our quotation details below.',
            'Quotation Reference: ' +
                q.erp_reference +
                (rfq ? '\nRFQ Reference: ' + rfq : '') +
                '\nCurrency: USD',
            ...lines,
            'Subtotal: ' +
                usd(subtotal) +
                '\nTotal Tax: ' +
                usd(tax) +
                '\nGrand Total: ' +
                usd(subtotal + tax),
            'Payment Terms: ' +
                (q.payment_terms || 'Not specified') +
                '\nDelivery Terms: ' +
                (q.delivery_terms || 'Not specified') +
                '\nValid Until: ' +
                q.valid_until,
            'Please find the official quotation PDF attached for your reference. Availability is subject to final confirmation at order. Kindly confirm your acceptance or share your purchase order to proceed.',
            'Best regards,\nChipaxia Sales Team\ninfo@chipaxia.com',
        ].join('\n\n'),
        confirmed: false,
        pdf_sha256: q.pdf_sha256,
    };
}
function sendQuotationEmail(q: (typeof props.quotations)[number]) {
    const d = emailDrafts.value[q.id];
    if (
        !d?.confirmed ||
        !q.email_enabled ||
        q.email_status ||
        !q.pdf_sha256 ||
        d.pdf_sha256 !== q.pdf_sha256 ||
        syncBusy.value !== null
    )
        return;
    syncBusy.value = q.id;
    syncError.value[q.id] = '';
    router.post(
        '/admin/quotations/' + q.id + '/email',
        { ...d, recipient: q.customer_email, pdf_sha256: d.pdf_sha256 },
        {
            preserveScroll: true,
            onError: (e) => {
                syncError.value[q.id] = Object.values(e).join(' ');
            },
            onSuccess: () => {
                delete emailDrafts.value[q.id];
            },
            onFinish: () => {
                syncBusy.value = null;
            },
        },
    );
}
function quotationAction(id: number, action: string) {
    if (syncBusy.value !== null || taxBusy.value !== null) return;
    syncBusy.value = id;
    syncError.value[id] = '';
    router.post(
        '/admin/quotations/' + id + '/' + action,
        { confirmed: true },
        {
            preserveScroll: true,
            onError: (e) => {
                syncError.value[id] = Object.values(e).join(' ');
            },
            onSuccess: () => {
                approvalChecks.value[id] = false;
            },
            onFinish: () => {
                syncBusy.value = null;
            },
        },
    );
}
const syncChecks = ref<Record<number, boolean>>({});
function syncQuotation(
    q: (typeof props.quotations)[number],
    reconcile = false,
) {
    if (
        syncBusy.value !== null ||
        taxBusy.value !== null ||
        (!reconcile && !syncChecks.value[q.id])
    )
        return;
    syncBusy.value = q.id;
    syncError.value[q.id] = '';
    router.post(
        '/admin/quotations/' + q.id + (reconcile ? '/reconcile' : '/sync'),
        { confirmed: true },
        {
            preserveScroll: true,
            onError: (e) => {
                syncError.value[q.id] = Object.values(e).join(' ');
            },
            onSuccess: () => {
                syncChecks.value[q.id] = false;
            },
            onFinish: () => {
                syncBusy.value = null;
            },
        },
    );
}
function persistedTax(q: (typeof props.quotations)[number]) {
    return q.lines.every(
        (l) =>
            l.tax_rate_basis_points !== null &&
            Number(taxRate(l)) === l.tax_rate_basis_points / 100,
    );
}
function taxRate(l: TaxLine) {
    return (
        taxRates.value[l.id] ??
        (l.tax_rate_basis_points === null
            ? ''
            : String(l.tax_rate_basis_points / 100))
    );
}
function taxTotals(lines: TaxLine[]) {
    let net = 0n,
        tax = 0n;
    for (const l of lines) {
        const r = taxRate(l);
        if (!/^\d{1,3}(\.\d{1,2})?$/.test(r) || Number(r) > 100) return null;
        const n =
            (BigInt(l.unit_price_scaled) * BigInt(l.quantity) + 50n) / 100n;
        net += n;
        tax += (n * BigInt(Math.round(Number(r) * 100)) + 5000n) / 10000n;
    }
    return {
        net: money(net * 100n),
        tax: money(tax * 100n),
        gross: money((net + tax) * 100n),
    };
}
function confirmTax(q: (typeof props.quotations)[number]) {
    if (taxBusy.value !== null || !taxChecks.value[q.id] || !taxTotals(q.lines))
        return;
    taxBusy.value = q.id;
    taxError.value[q.id] = '';
    router.post(
        '/admin/quotations/' + q.id + '/tax',
        {
            confirmed: true,
            rates: Object.fromEntries(q.lines.map((l) => [l.id, taxRate(l)])),
        },
        {
            preserveScroll: true,
            onError: (e) => {
                taxError.value[q.id] = Object.values(e).join(' ');
            },
            onSuccess: () => {
                taxChecks.value[q.id] = false;
            },
            onFinish: () => {
                taxBusy.value = null;
            },
        },
    );
}
const blank = (): Line => ({
    offers: [],
    selected_offer: null,
    part_number: '',
    manufacturer: '',
    quantity: 1,
    date_code: '',
    lead_time: '',
    part_condition: 'Original New',
    packaging: '',
    supplier_reference: '',
    cost: '',
    price: '',
});
const date = new Date();
date.setDate(date.getDate() + 7);
const form = useForm({
    rfq_id: 0,
    currency: 'USD',
    valid_until: date.toISOString().slice(0, 10),
    payment_terms: '',
    delivery_terms: '',
    lines: [blank()],
});
const selected = computed(() =>
    props.rfqs.find((r) => r.id === Number(form.rfq_id)),
);
function changeRfq(id: number) {
    if (form.rfq_id === id) return;
    if (
        form.lines.some((l) => l.part_number || l.offers.length) &&
        !window.confirm('Changing RFQ resets quotation lines. Continue?')
    )
        return;
    form.rfq_id = id;
    form.lines = [blank()];
    populate();
}
function addOffer(l: Line) {
    l.offers.push({
        supplier_reference: '',
        manufacturer: l.manufacturer,
        quantity: l.quantity,
        date_code: '',
        lead_time: '',
        part_condition: 'Original New',
        packaging: '',
        cost: '',
    });
}
function chooseOffer(l: Line, i: number) {
    const o = l.offers[i];
    if (
        !o ||
        !o.saved_id ||
        o.saved_context !== offerContext(l) ||
        o.quantity < l.quantity ||
        scaled(o.cost) === null
    )
        return;
    l.selected_offer = i;
    Object.assign(l, {
        supplier_reference: o.supplier_reference,
        manufacturer: o.manufacturer,
        date_code: o.date_code,
        lead_time: o.lead_time,
        part_condition: o.part_condition,
        packaging: o.packaging ?? null,
        cost: o.cost,
        price: '',
    });
    calculatePrice(l);
}
function invalidateOffer(l: Line) {
    l.selected_offer = null;
    l.cost = '';
    l.price = '';
    l.supplier_reference = '';
}
function populate() {
    const r = selected.value;
    if (r && form.lines.length === 1 && !form.lines[0].part_number) {
        Object.assign(form.lines[0], {
            part_number: r.part_number,
            manufacturer: r.manufacturer ?? '',
            quantity: r.quantity,
        });
    }
}
function submit() {
    form.transform((data) => ({
        ...data,
        lines: data.lines.map((l) => ({
            ...l,
            supplier_offer_record_id:
                l.selected_offer === null
                    ? null
                    : (l.offers[l.selected_offer]?.saved_id ?? null),
            offers: l.offers.map((o) => ({
                supplier_reference: o.supplier_reference,
                manufacturer: o.manufacturer,
                quantity: o.quantity,
                date_code: o.date_code,
                lead_time: o.lead_time,
                part_condition: o.part_condition,
                packaging: o.packaging ?? null,
                cost: o.cost,
            })),
        })),
    })).post('/admin/quotations', {
        preserveScroll: true,
        onSuccess: () => {
            form.reset();
        },
    });
}
const historyError = ref('');
async function loadOffers(l: Line) {
    const context = offerContext(l);
    historyError.value = '';
    try {
        const response = await fetch(
            '/admin/supplier-offers?rfq_id=' + encodeURIComponent(form.rfq_id),
            {
                headers: { Accept: 'application/json' },
                credentials: 'same-origin',
            },
        );
        if (!response.ok) throw new Error('Unable to load saved offers');
        const page = await response.json();
        if (context !== offerContext(l) || !form.lines.includes(l)) return;
        for (const o of page.data) {
            if (l.offers.length >= 30) break;
            if (
                o.part_number !== l.part_number ||
                Number(o.requested_quantity) !== Number(l.quantity) ||
                l.offers.some(
                    (x) =>
                        x.saved_id === o.id ||
                        x.external_key === o.external_key,
                )
            )
                continue;
            l.offers.push({
                external_key: o.external_key,
                saved_id: o.id,
                sync_status: o.sync_status,
                erp_reference: o.erp_reference,
                sync_error: o.sync_error,
                saved_context: context,
                supplier_reference: o.supplier_reference,
                manufacturer: o.manufacturer,
                quantity: Number(o.available_quantity),
                date_code: o.date_code,
                lead_time: o.lead_time,
                part_condition: o.part_condition,
                packaging: o.packaging ?? null,
                cost: (Number(o.unit_cost_scaled) / 10000).toFixed(4),
            });
        }
        if (page.last_page > 1)
            historyError.value = 'Showing latest 100 records only.';
    } catch (e) {
        historyError.value =
            e instanceof Error ? e.message : 'Unable to load offers';
    }
}
let statusTimer: ReturnType<typeof setInterval> | undefined;
let refreshing = false;
async function refreshOfferStatuses() {
    const rfq = form.rfq_id;
    if (
        !rfq ||
        refreshing ||
        !form.lines.some((l) => l.offers.some((o) => o.saved_id))
    )
        return;
    refreshing = true;
    try {
        const response = await fetch(
            '/admin/supplier-offers?rfq_id=' + encodeURIComponent(rfq),
            {
                headers: { Accept: 'application/json' },
                credentials: 'same-origin',
            },
        );
        if (!response.ok) return;
        const page = await response.json();
        if (form.rfq_id !== rfq) return;
        for (const l of form.lines)
            for (const o of l.offers) {
                const row = page.data.find(
                    (x: any) =>
                        x.id === o.saved_id &&
                        x.external_key === o.external_key,
                );
                if (row) {
                    o.sync_status = row.sync_status;
                    o.erp_reference = row.erp_reference;
                    o.sync_error = row.sync_error;
                }
            }
    } catch {
        /* Preserve last known status when offline. */
    } finally {
        refreshing = false;
    }
}
let quotationRefreshing = false;
function refreshQuotationStatuses() {
    if (
        document.hidden ||
        quotationRefreshing ||
        syncBusy.value !== null ||
        taxBusy.value !== null ||
        Object.keys(emailDrafts.value).length ||
        !props.quotations.some(
            (q) => q.external_key && q.erp_sync_status === 'pending',
        )
    )
        return;
    quotationRefreshing = true;
    router.reload({
        only: ['quotations'],
        onFinish: () => {
            quotationRefreshing = false;
        },
    });
}
onMounted(() => {
    statusTimer = setInterval(() => {
        refreshOfferStatuses();
        refreshQuotationStatuses();
    }, 10000);
});
onUnmounted(() => {
    if (statusTimer !== undefined) clearInterval(statusTimer);
});
async function reconcileOffer(o: Offer) {
    if (!o.saved_id || o.recovering) return;
    o.recovering = true;
    o.recovery_message = '';
    try {
        const token = document.cookie
            .split('; ')
            .find((c) => c.startsWith('XSRF-TOKEN='))
            ?.slice('XSRF-TOKEN='.length);
        const csrf = document.querySelector<HTMLMetaElement>(
            'meta[name="csrf-token"]',
        )?.content;
        const headers: Record<string, string> = {
            Accept: 'application/json',
            'Content-Type': 'application/json',
        };
        if (token) headers['X-XSRF-TOKEN'] = decodeURIComponent(token);
        else if (csrf) headers['X-CSRF-TOKEN'] = csrf;
        const response = await fetch(
            '/admin/supplier-offers/' + o.saved_id + '/reconcile',
            { method: 'POST', credentials: 'same-origin', headers, body: '{}' },
        );
        const data = await response.json();
        if (!response.ok)
            throw new Error(data.message ?? 'Reconciliation failed');
        o.sync_status = data.sync_status;
        o.erp_reference = data.erp_reference;
        o.sync_error = data.sync_error;
        o.recovery_message = 'Remote offer verified.';
    } catch (e) {
        o.recovery_message =
            e instanceof Error ? e.message : 'Reconciliation failed';
    } finally {
        o.recovering = false;
    }
}
function offerContext(l: Line) {
    return JSON.stringify([form.rfq_id, l.part_number, l.quantity]);
}
async function saveOffer(l: Line, o: Offer) {
    if (o.saving || o.saved_id) return;
    if (
        !props.suppliers.some(
            (s) => s.supplier_reference === o.supplier_reference,
        )
    ) {
        o.save_error = 'Select a mapped supplier by name.';
        return;
    }
    o.external_key ??= crypto.randomUUID();
    o.saving = true;
    o.save_error = '';
    const context = offerContext(l);
    try {
        const payload = {
            external_key: o.external_key,
            sourcing_request_id: form.rfq_id,
            supplier_reference: o.supplier_reference,
            part_number: l.part_number,
            manufacturer: o.manufacturer,
            requested_quantity: l.quantity,
            available_quantity: o.quantity,
            date_code: o.date_code,
            lead_time: o.lead_time,
            part_condition: o.part_condition,
            packaging: o.packaging ?? null,
            currency: 'USD',
            cost: o.cost,
        };
        const token = document.cookie
            .split('; ')
            .find((c) => c.startsWith('XSRF-TOKEN='))
            ?.slice('XSRF-TOKEN='.length);
        const csrf = document.querySelector<HTMLMetaElement>(
            'meta[name="csrf-token"]',
        )?.content;
        const headers: Record<string, string> = {
            Accept: 'application/json',
            'Content-Type': 'application/json',
        };
        if (token) headers['X-XSRF-TOKEN'] = decodeURIComponent(token);
        else if (csrf) headers['X-CSRF-TOKEN'] = csrf;
        const response = await fetch('/admin/supplier-offers', {
            method: 'POST',
            credentials: 'same-origin',
            headers,
            body: JSON.stringify(payload),
        });
        const data = await response.json();
        if (!response.ok) throw new Error(data.message ?? 'Offer save failed');
        if (!data.id) throw new Error('Invalid save response');
        o.saved_id = data.id;
        o.sync_status = data.sync_status;
        o.erp_reference = data.erp_reference;
        o.sync_error = data.sync_error;
        o.saved_context = context;
    } catch (e: any) {
        o.save_error =
            e instanceof Error
                ? e.message
                : 'Save failed or response lost. Retry unchanged offer.';
    } finally {
        o.saving = false;
    }
}
function scaled(value: string): number | null {
    if (!/^\d{1,7}(\.\d{1,4})?$/.test(value)) return null;
    const [whole, fraction = ''] = value.split('.');
    const n = Number(whole) * 10000 + Number(fraction.padEnd(4, '0'));
    return n <= 10000000000 ? n : null;
}
function amounts(line: Line) {
    const cost = scaled(line.cost),
        price = scaled(line.price),
        q = Number(line.quantity);
    if (
        cost === null ||
        price === null ||
        price === 0 ||
        !Number.isInteger(q) ||
        q < 1 ||
        q > 1000000
    )
        return null;
    return {
        cost: BigInt(cost) * BigInt(q),
        revenue: BigInt(price) * BigInt(q),
    };
}
const totals = computed(() => {
    let cost = 0n,
        revenue = 0n;
    for (const line of form.lines) {
        const a = amounts(line);
        if (!a) return null;
        cost += a.cost;
        revenue += a.revenue;
    }
    return {
        cost,
        revenue,
        profit: revenue - cost,
        margin: revenue
            ? Number(((revenue - cost) * 10000n) / revenue) / 100
            : 0,
    };
});
function money(value: bigint) {
    const abs = value < 0n ? -value : value;
    return (
        (value < 0n ? '-' : '') +
        String(abs / 10000n) +
        '.' +
        String(abs % 10000n).padStart(4, '0')
    );
}
const targetMargin = ref('20');
function calculatePrice(line: Line) {
    const cost = scaled(line.cost),
        m = Number(targetMargin.value);
    if (
        cost === null ||
        cost === 0 ||
        !/^\d{1,2}(\.\d{1,2})?$/.test(targetMargin.value) ||
        m < 0 ||
        m > 95
    )
        return;
    const d = 10000 - Math.round(m * 100),
        p = Math.ceil((cost * 10000) / d);
    if (p <= 10000000000) line.price = (p / 10000).toFixed(4);
}
const conditions = [
    'Original New',
    'NOS',
    'Original New - Open Packaging',
    'Refurbished',
    'Used/Pulled',
    'Other',
];
const fields = [
    { key: 'part_number', label: 'Part number' },
    { key: 'manufacturer', label: 'Manufacturer' },
    { key: 'date_code', label: 'Date code' },
    { key: 'lead_time', label: 'Lead time' },
    { key: 'supplier_reference', label: 'Supplier reference (internal)' },
    { key: 'cost', label: 'Unit cost (internal)' },
    { key: 'price', label: 'Unit selling price' },
] as const;
</script>
<template>
    <Head title="Sales Quotations" />
    <AdminLayout>
        <template #title>Sales Quotations</template>
        <div class="space-y-4 p-4 text-slate-900">
            <header
                class="flex flex-wrap items-center justify-between gap-3 rounded-xl bg-[#0b1220] px-5 py-4 text-white"
            >
                <div>
                    <p
                        class="text-[11px] font-medium tracking-widest text-amber-400 uppercase"
                    >
                        Sales workspace
                    </p>
                    <h1 class="text-xl font-semibold">Sales quotations</h1>
                    <p class="text-xs text-slate-300">
                        Manage pricing, approval, PDFs and customer delivery.
                    </p>
                </div>
                <button
                    type="button"
                    class="rounded-md bg-amber-400 px-4 py-2 text-sm font-semibold text-slate-950"
                    @click="showCreate = !showCreate"
                >
                    {{ showCreate ? 'Close editor' : '+ New quotation' }}
                </button>
            </header>
            <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
                <button
                    v-for="stat in dashboardStats"
                    :key="stat.key"
                    type="button"
                    class="rounded-lg border bg-white p-3 text-left shadow-sm"
                    :class="
                        quoteFilter === stat.key ? 'ring-2 ring-amber-400' : ''
                    "
                    @click="quoteFilter = stat.key"
                >
                    <span
                        class="inline-block rounded px-2 py-1 text-xs font-medium"
                        :class="stat.tone"
                        >{{ stat.label }}</span
                    >
                    <div class="mt-2 text-2xl font-semibold tabular-nums">
                        {{ stat.value }}
                    </div>
                </button>
            </div>
            <form
                v-show="showCreate"
                class="space-y-3 rounded-lg border bg-white p-4"
                @submit.prevent="submit"
            >
                <h2 class="font-semibold">Create quotation</h2>
                <div class="grid gap-3 md:grid-cols-3">
                    <label class="text-sm"
                        >RFQ<AdminChoice
                            label="RFQ"
                            :model-value="form.rfq_id"
                            :options="
                                rfqs.map((r) => ({
                                    value: r.id,
                                    label:
                                        r.reference +
                                        ' · ' +
                                        r.company +
                                        ' · ' +
                                        r.part_number,
                                }))
                            "
                            placeholder="Select RFQ"
                            @update:model-value="changeRfq(Number($event))"
                    /></label>
                    <label class="text-sm"
                        >Currency<input
                            value="USD"
                            readonly
                            class="block w-full rounded border bg-slate-50 p-2"
                    /></label>
                    <label class="text-sm"
                        >Valid until<input
                            v-model="form.valid_until"
                            type="date"
                            required
                            class="block w-full rounded border p-2"
                    /></label>
                </div>
                <p v-if="selected" class="text-sm">
                    {{ selected.company }} · {{ selected.contact_name }} ·
                    {{ selected.contact_email }} · {{ selected.country_code }}
                </p>
                <p class="text-xs text-slate-600">
                    All supplier costs and customer prices are in USD.
                </p>
                <label class="block text-sm"
                    >Target gross margin (%)<input
                        v-model="targetMargin"
                        type="number"
                        min="0"
                        max="95"
                        step="0.01"
                        class="ml-2 w-24 rounded border p-2"
                /></label>
                <div
                    v-for="(line, i) in form.lines"
                    :key="i"
                    class="space-y-2 rounded border p-3"
                >
                    <div class="flex justify-between">
                        <strong>Line {{ i + 1 }}</strong
                        ><button
                            type="button"
                            :disabled="form.lines.length === 1"
                            class="text-red-700 disabled:opacity-40"
                            @click="form.lines.splice(i, 1)"
                        >
                            Remove
                        </button>
                    </div>
                    <div class="grid gap-3 md:grid-cols-3">
                        <label
                            v-for="field in fields"
                            :key="field.key"
                            class="text-sm"
                            >{{ field.label
                            }}<SupplierAutocomplete
                                v-if="field.key === 'supplier_reference'"
                                :model-value="line.supplier_reference"
                                :suppliers="suppliers"
                                :readonly="line.offers.length > 0"
                                @update:model-value="
                                    line.supplier_reference = $event
                                " /><input
                                v-else
                                v-model="line[field.key]"
                                :readonly="
                                    line.offers.length > 0 &&
                                    field.key !== 'price' &&
                                    field.key !== 'part_number'
                                "
                                required
                                class="block w-full rounded border p-2"
                        /></label>
                        <label class="text-sm"
                            >Quantity<input
                                v-model.number="line.quantity"
                                type="number"
                                min="1"
                                max="1000000"
                                required
                                class="block w-full rounded border p-2"
                        /></label>
                        <label class="text-sm"
                            >Condition<AdminChoice
                                label="Condition"
                                :model-value="line.part_condition"
                                :options="
                                    conditions.map((v) => ({
                                        value: v,
                                        label: v,
                                    }))
                                "
                                @update:model-value="
                                    line.offers.length === 0 &&
                                    (line.part_condition = String($event))
                                "
                        /></label>
                        <label class="text-sm"
                            >Packaging<input
                                class="w-full rounded border p-2"
                                v-model="line.packaging"
                                maxlength="100"
                                placeholder="Reel, Tray, Tube, Bulk"
                                :disabled="line.offers.length > 0"
                        /></label>
                    </div>
                    <div class="space-y-2 rounded border bg-slate-50 p-3">
                        <div class="flex justify-between">
                            <strong>Supplier offers (internal)</strong
                            ><button
                                type="button"
                                :disabled="!form.rfq_id"
                                class="rounded border px-2 py-1"
                                @click="loadOffers(line)"
                            >
                                Load saved offers</button
                            ><button
                                type="button"
                                :disabled="line.offers.length >= 30"
                                class="rounded border px-2 py-1"
                                @click="
                                    addOffer(line);
                                    invalidateOffer(line);
                                "
                            >
                                Add supplier offer
                            </button>
                        </div>
                        <div
                            v-for="(offer, j) in line.offers"
                            :key="j"
                            class="space-y-2 rounded border bg-white p-2"
                            @input="invalidateOffer(line)"
                        >
                            <div class="grid gap-2 md:grid-cols-3">
                                <label class="text-sm"
                                    >Supplier<SupplierAutocomplete
                                        :model-value="offer.supplier_reference"
                                        :suppliers="suppliers"
                                        :readonly="!!offer.external_key"
                                        @update:model-value="
                                            offer.supplier_reference = $event;
                                            invalidateOffer(line);
                                        "
                                /></label>
                                <label
                                    v-for="field in [
                                        'manufacturer',
                                        'date_code',
                                        'lead_time',
                                        'cost',
                                    ] as const"
                                    :key="field"
                                    class="text-sm"
                                    >{{ field.replaceAll('_', ' ')
                                    }}<input
                                        v-model="offer[field]"
                                        :readonly="!!offer.external_key"
                                        required
                                        class="block w-full rounded border p-2"
                                /></label>
                                <label class="text-sm"
                                    >Available quantity<input
                                        v-model.number="offer.quantity"
                                        :readonly="!!offer.external_key"
                                        type="number"
                                        min="1"
                                        max="1000000"
                                        required
                                        class="block w-full rounded border p-2"
                                /></label>
                                <label class="text-sm"
                                    >Condition<AdminChoice
                                        label="Supplier condition"
                                        :model-value="offer.part_condition"
                                        :options="
                                            conditions.map((v) => ({
                                                value: v,
                                                label: v,
                                            }))
                                        "
                                        @update:model-value="
                                            !offer.external_key &&
                                                (offer.part_condition =
                                                    String($event));
                                            invalidateOffer(line);
                                        "
                                /></label>
                                <label class="text-sm"
                                    >Packaging<input
                                        class="w-full rounded border p-2"
                                        v-model="offer.packaging"
                                        maxlength="100"
                                        placeholder="Reel, Tray, Tube, Bulk"
                                        :disabled="!!offer.external_key"
                                        @input="invalidateOffer(line)"
                                /></label>
                            </div>
                            <p
                                v-if="offer.save_error"
                                class="text-sm text-red-700"
                            >
                                {{ offer.save_error }}
                            </p>
                            <p v-if="offer.saved_id" class="text-sm">
                                Saved offer #{{ offer.saved_id }} · ERP:
                                {{ offer.sync_status }}
                                <span v-if="offer.erp_reference"
                                    >· {{ offer.erp_reference }}</span
                                >
                            </p>
                            <p
                                v-if="offer.sync_error"
                                class="text-sm text-amber-700"
                            >
                                {{ offer.sync_error }}
                            </p>
                            <button
                                v-if="
                                    offer.saved_id &&
                                    offer.sync_status !== 'synced'
                                "
                                type="button"
                                :disabled="offer.recovering"
                                class="rounded border px-2 py-1 text-sm disabled:opacity-40"
                                @click="reconcileOffer(offer)"
                            >
                                {{
                                    offer.recovering
                                        ? 'Checking…'
                                        : 'Reconcile ERP'
                                }}
                            </button>
                            <p v-if="offer.recovery_message" class="text-sm">
                                {{ offer.recovery_message }}
                            </p>
                            <div class="flex gap-2">
                                <button
                                    type="button"
                                    :disabled="
                                        !form.rfq_id ||
                                        offer.saving ||
                                        !!offer.saved_id
                                    "
                                    class="rounded border px-2 py-1 disabled:opacity-40"
                                    @click="saveOffer(line, offer)"
                                >
                                    {{
                                        offer.saving
                                            ? 'Saving…'
                                            : offer.saved_id
                                              ? 'Saved'
                                              : 'Save offer'
                                    }}</button
                                ><button
                                    type="button"
                                    :disabled="
                                        !offer.saved_id ||
                                        offer.saved_context !==
                                            offerContext(line) ||
                                        offer.quantity < line.quantity ||
                                        scaled(offer.cost) === null
                                    "
                                    class="rounded border px-2 py-1 disabled:opacity-40"
                                    @click="chooseOffer(line, j)"
                                >
                                    {{
                                        line.selected_offer === j
                                            ? 'Finalized supplier'
                                            : 'Finalize supplier'
                                    }}</button
                                ><button
                                    type="button"
                                    class="text-red-700"
                                    @click="
                                        line.offers.splice(j, 1);
                                        invalidateOffer(line);
                                    "
                                >
                                    Remove offer
                                </button>
                            </div>
                        </div>
                        <p v-if="historyError" class="text-sm text-slate-600">
                            {{ historyError }}
                        </p>
                        <p
                            v-if="
                                line.offers.length &&
                                (line.selected_offer === null ||
                                    line.offers[line.selected_offer]?.quantity <
                                        line.quantity)
                            "
                            class="text-sm text-red-700"
                        >
                            Finalize an offer with sufficient quantity before
                            saving.
                        </p>
                    </div>
                    <button
                        type="button"
                        class="rounded border px-3 py-1 text-sm"
                        @click="calculatePrice(line)"
                    >
                        Calculate selling price
                    </button>
                    <p v-if="amounts(line)" class="text-sm">
                        Line subtotal: {{ form.currency }}
                        {{ money(amounts(line)!.revenue) }} · Profit:
                        {{
                            money(amounts(line)!.revenue - amounts(line)!.cost)
                        }}
                    </p>
                    <p
                        v-if="
                            amounts(line) &&
                            amounts(line)!.revenue < amounts(line)!.cost
                        "
                        class="text-sm font-semibold text-red-700"
                    >
                        Warning: selling below cost.
                    </p>
                </div>
                <button
                    type="button"
                    :disabled="form.lines.length >= 100"
                    class="rounded border px-3 py-2"
                    @click="form.lines.push(blank())"
                >
                    Add line
                </button>
                <div class="grid gap-3 md:grid-cols-2">
                    <label class="text-sm"
                        >Payment terms<textarea
                            v-model="form.payment_terms"
                            class="block w-full rounded border p-2"
                        /></label
                    ><label class="text-sm"
                        >Delivery terms<textarea
                            v-model="form.delivery_terms"
                            class="block w-full rounded border p-2"
                        />
                    </label>
                </div>
                <div
                    v-if="totals"
                    class="grid gap-2 rounded border bg-slate-50 p-3 text-sm md:grid-cols-4"
                >
                    <div>
                        Purchase cost<br /><strong
                            >{{ form.currency }}
                            {{ money(totals.cost) }}</strong
                        >
                    </div>
                    <div>
                        Subtotal<br /><strong
                            >{{ form.currency }}
                            {{ money(totals.revenue) }}</strong
                        >
                    </div>
                    <div>
                        Gross profit<br /><strong
                            >{{ form.currency }}
                            {{ money(totals.profit) }}</strong
                        >
                    </div>
                    <div>
                        Gross margin<br /><strong
                            >{{ totals.margin.toFixed(2) }}%</strong
                        >
                    </div>
                </div>
                <p v-else class="text-sm text-slate-600">
                    Enter valid quantities and prices to calculate totals.
                </p>
                <p class="text-xs text-slate-600">
                    Totals exclude tax and freight.
                </p>
                <div v-if="form.hasErrors" class="text-sm text-red-700">
                    <p v-for="(error, key) in form.errors" :key="key">
                        {{ key }}: {{ error }}
                    </p>
                </div>
                <button
                    :disabled="
                        form.processing ||
                        form.lines.some(
                            (l) =>
                                l.offers.length > 0 &&
                                (l.selected_offer === null ||
                                    l.offers[l.selected_offer]?.quantity <
                                        l.quantity),
                        )
                    "
                    class="rounded bg-blue-700 px-4 py-2 text-white disabled:opacity-50"
                >
                    Save draft
                </button>
            </form>
            <section class="rounded-xl border bg-white shadow-sm">
                <div
                    class="flex flex-wrap items-center justify-between gap-3 border-b p-3"
                >
                    <div>
                        <h2 class="font-semibold">Quotation register</h2>
                        <p class="text-xs text-slate-500">
                            {{ visibleQuotes.length }} of
                            {{ quotations.length }} recent records
                        </p>
                    </div>
                    <div class="flex flex-wrap gap-2">
                        <input
                            v-model="quoteSearch"
                            aria-label="Search quotations"
                            placeholder="Search customer, part or reference"
                            class="w-64 max-w-full rounded-md border px-3 py-2 text-sm"
                        /><select
                            v-model="quoteFilter"
                            aria-label="Filter quotations"
                            class="rounded-md border px-2 py-2 text-sm"
                        >
                            <option value="all">All statuses</option>
                            <option value="draft">Drafts</option>
                            <option value="approved">Approved</option>
                            <option value="sent">Email submitted</option>
                        </select>
                    </div>
                </div>
                <div
                    v-for="q in visibleQuotes"
                    :key="q.id"
                    class="border-b text-sm last:border-b-0"
                >
                    <button
                        type="button"
                        class="grid w-full grid-cols-2 items-center gap-3 px-4 py-3 text-left hover:bg-slate-50 lg:grid-cols-[1fr_1.4fr_1fr_1fr_1fr_auto]"
                        :aria-expanded="!!expandedQuotes[q.id]"
                        @click="expandedQuotes[q.id] = !expandedQuotes[q.id]"
                    >
                        <div>
                            <div class="font-semibold text-slate-900">
                                {{ q.erp_reference || 'Draft #' + q.id }}
                            </div>
                            <div class="text-xs text-slate-500">
                                {{ q.rfq_reference || 'No RFQ reference' }}
                            </div>
                        </div>
                        <div>
                            <div class="font-medium">
                                {{ q.customer_company }}
                            </div>
                            <div class="truncate text-xs text-slate-500">
                                {{
                                    q.lines.map((l) => l.part_number).join(', ')
                                }}
                            </div>
                        </div>
                        <div>
                            <div class="font-semibold tabular-nums">
                                {{ quoteValue(q) }}
                            </div>
                            <div class="text-xs text-slate-500">
                                {{
                                    q.tax_confirmed_at
                                        ? 'Total USD'
                                        : 'Estimated USD'
                                }}
                            </div>
                        </div>
                        <div>
                            <span
                                class="rounded-full px-2 py-1 text-xs font-medium"
                                :class="
                                    q.email_status === 'submitted'
                                        ? 'bg-blue-100 text-blue-800'
                                        : q.status === 'approved'
                                          ? 'bg-emerald-100 text-emerald-800'
                                          : 'bg-amber-100 text-amber-800'
                                "
                                >{{ quoteStage(q) }}</span
                            >
                        </div>
                        <div class="text-xs text-slate-600">
                            Valid until<br />{{ q.valid_until }}
                        </div>
                        <span class="text-right text-slate-500">{{
                            expandedQuotes[q.id] ? '−' : '+'
                        }}</span>
                    </button>
                    <div
                        v-show="expandedQuotes[q.id]"
                        class="space-y-2 border-t bg-slate-50/60 p-4"
                    >
                        <p class="text-xs text-slate-600">
                            ERP:
                            {{
                                q.erp_sync_status === 'pending'
                                    ? q.external_key
                                        ? 'Awaiting synchronization'
                                        : 'Not queued'
                                    : q.erp_sync_status
                            }}
                            {{ q.erp_reference ?? '' }} · Tax:
                            {{
                                q.tax_confirmed_at ? 'Confirmed' : 'Unconfirmed'
                            }}
                        </p>
                        <div
                            v-if="
                                q.status === 'draft' &&
                                q.erp_sync_status === 'pending' &&
                                !q.external_key
                            "
                            class="space-y-2 rounded border p-3"
                        >
                            <label
                                v-for="l in q.lines"
                                :key="l.id"
                                class="block"
                                >{{ l.part_number }} · {{ l.quantity }} PCS ·
                                Tax (%)
                                <input
                                    :value="taxRate(l)"
                                    type="number"
                                    min="0"
                                    max="100"
                                    step="0.01"
                                    placeholder="Select rate"
                                    class="ml-2 w-28 rounded border p-1"
                                    @input="
                                        taxRates[l.id] = (
                                            $event.target as HTMLInputElement
                                        ).value;
                                        taxChecks[q.id] = false;
                                    "
                                />
                            </label>
                            <p v-if="taxTotals(q.lines)">
                                Subtotal USD {{ taxTotals(q.lines)?.net }} · Tax
                                USD {{ taxTotals(q.lines)?.tax }} · Total USD
                                {{ taxTotals(q.lines)?.gross }}
                            </p>
                            <label class="block"
                                ><input
                                    v-model="taxChecks[q.id]"
                                    type="checkbox"
                                />
                                I confirm the applicable tax rates.</label
                            >
                            <button
                                type="button"
                                :disabled="
                                    !taxChecks[q.id] ||
                                    !taxTotals(q.lines) ||
                                    taxBusy !== null
                                "
                                class="rounded border px-3 py-1 disabled:opacity-40"
                                @click="confirmTax(q)"
                            >
                                Confirm tax
                            </button>
                            <p v-if="taxError[q.id]" class="text-red-700">
                                {{ taxError[q.id] }}
                            </p>
                        </div>
                        <div
                            v-if="
                                q.status === 'draft' &&
                                q.tax_confirmed_at &&
                                !q.external_key &&
                                q.erp_sync_status === 'pending' &&
                                persistedTax(q)
                            "
                            class="space-y-2 py-2"
                        >
                            <label class="block"
                                ><input
                                    v-model="syncChecks[q.id]"
                                    type="checkbox"
                                />
                                Freeze confirmed pricing and tax for ERP draft
                                creation.</label
                            >
                            <button
                                type="button"
                                :disabled="
                                    !syncChecks[q.id] ||
                                    syncBusy !== null ||
                                    taxBusy !== null
                                "
                                class="rounded border px-3 py-1 disabled:opacity-40"
                                @click="syncQuotation(q)"
                            >
                                Queue ERP draft
                            </button>
                        </div>
                        <button
                            v-if="
                                q.status === 'draft' &&
                                q.external_key &&
                                q.erp_sync_status === 'write_uncertain'
                            "
                            type="button"
                            :disabled="syncBusy !== null"
                            class="rounded border px-3 py-1 disabled:opacity-40"
                            @click="syncQuotation(q, true)"
                        >
                            Reconcile ERP (read only)
                        </button>
                        <div
                            v-if="
                                q.status === 'draft' &&
                                q.erp_sync_status === 'synced' &&
                                q.erp_validation_status === 'pending'
                            "
                            class="space-y-2 py-2"
                        >
                            <label class="block"
                                ><input
                                    v-model="approvalChecks[q.id]"
                                    type="checkbox"
                                />
                                Approve confirmed quotation for official ERP
                                validation (no email).</label
                            >
                            <button
                                type="button"
                                :disabled="
                                    !approvalChecks[q.id] || syncBusy !== null
                                "
                                class="rounded border px-3 py-1 disabled:opacity-40"
                                @click="quotationAction(q.id, 'approve')"
                            >
                                Approve quotation
                            </button>
                        </div>
                        <button
                            v-if="q.erp_validation_status === 'write_uncertain'"
                            type="button"
                            :disabled="syncBusy !== null"
                            class="rounded border px-3 py-1"
                            @click="quotationAction(q.id, 'approval-reconcile')"
                        >
                            Reconcile approval (read only)
                        </button>
                        <div
                            v-if="
                                q.status === 'approved' &&
                                q.erp_validation_status === 'validated'
                            "
                            class="flex flex-wrap gap-3 py-2"
                        >
                            <button
                                type="button"
                                :disabled="syncBusy !== null"
                                class="rounded border px-3 py-1"
                                @click="quotationAction(q.id, 'pdf')"
                            >
                                {{
                                    q.pdf_ready
                                        ? 'Regenerate official PDF'
                                        : 'Generate official PDF'
                                }}
                            </button>
                            <a
                                v-if="q.pdf_ready"
                                :href="'/admin/quotations/' + q.id + '/pdf'"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="rounded border px-3 py-1"
                                >Preview PDF</a
                            >
                            <a
                                v-if="q.pdf_ready"
                                :href="
                                    '/admin/quotations/' +
                                    q.id +
                                    '/pdf?download=1'
                                "
                                class="rounded border px-3 py-1"
                                >Download PDF</a
                            >
                        </div>
                        <div
                            v-if="q.pdf_ready && q.status === 'approved'"
                            class="space-y-2 py-2"
                        >
                            <p v-if="q.email_status">
                                Email:
                                {{
                                    q.email_status === 'submitted'
                                        ? 'Submitted to mail server'
                                        : 'Delivery uncertain — check mail records'
                                }}
                            </p>
                            <button
                                v-else
                                type="button"
                                class="rounded border px-3 py-1"
                                @click="previewEmail(q)"
                            >
                                Preview customer email
                            </button>
                            <div
                                v-if="emailDrafts[q.id] && !q.email_status"
                                class="space-y-2 rounded border p-3"
                            >
                                <p>To: {{ q.customer_email }}</p>
                                <label class="block"
                                    >Subject<input
                                        v-model="emailDrafts[q.id].subject"
                                        @input="
                                            emailDrafts[q.id].confirmed = false
                                        "
                                        class="block w-full rounded border p-2"
                                        maxlength="200"
                                /></label>
                                <div
                                    class="mx-auto max-w-[720px] overflow-hidden rounded border bg-white text-slate-800"
                                    style="
                                        font-family:
                                            Arial, Helvetica, sans-serif;
                                        font-size: 14px;
                                        line-height: 1.5;
                                    "
                                >
                                    <div
                                        class="border-b border-slate-200 bg-white p-[18px] text-center text-[#12304c]"
                                    >
                                        <img
                                            src="/images/chipaxia-logo.png"
                                            alt="CHIPAXIA"
                                            width="160"
                                            class="mx-auto mb-2 h-auto w-[160px]"
                                        />
                                        <div class="text-[11px]">
                                            Network-Driven Semiconductor
                                            Sourcing
                                        </div>
                                    </div>
                                    <div class="p-5">
                                        <div
                                            class="mb-4 text-[20px] font-bold text-[#12304c]"
                                        >
                                            Sales Quotation
                                        </div>
                                        <div
                                            v-for="(
                                                block, bi
                                            ) in emailPreviewBlocks(
                                                emailDrafts[q.id].body,
                                            )"
                                            :key="bi"
                                        >
                                            <template v-if="block.cells.length">
                                                <template
                                                    v-if="
                                                        bi ===
                                                        emailPreviewBlocks(
                                                            emailDrafts[q.id]
                                                                .body,
                                                        ).findIndex(
                                                            (b) =>
                                                                b.cells.length >
                                                                0,
                                                        )
                                                    "
                                                >
                                                    <div
                                                        class="mb-4 overflow-x-auto"
                                                    >
                                                        <table
                                                            class="w-full border-collapse"
                                                        >
                                                            <thead>
                                                                <tr>
                                                                    <th
                                                                        v-for="(
                                                                            label,
                                                                            i
                                                                        ) in [
                                                                            'Part #',
                                                                            'MFG',
                                                                            'Qty',
                                                                            'Date Code',
                                                                            'Price (USD)',
                                                                            'Total (USD)',
                                                                        ]"
                                                                        :key="
                                                                            label
                                                                        "
                                                                        class="border border-slate-300 bg-[#edf2f7] p-2 text-[12px] text-[#12304c]"
                                                                        :class="
                                                                            [
                                                                                2,
                                                                                4,
                                                                                5,
                                                                            ].includes(
                                                                                i,
                                                                            )
                                                                                ? 'text-right'
                                                                                : 'text-left'
                                                                        "
                                                                    >
                                                                        {{
                                                                            label
                                                                        }}
                                                                    </th>
                                                                </tr>
                                                            </thead>
                                                            <tbody>
                                                                <tr
                                                                    v-for="(
                                                                        line, li
                                                                    ) in emailRows(
                                                                        emailDrafts[
                                                                            q.id
                                                                        ].body,
                                                                    )"
                                                                    :key="li"
                                                                >
                                                                    <td
                                                                        v-for="i in [
                                                                            0,
                                                                            1,
                                                                            2,
                                                                            3,
                                                                            7,
                                                                            10,
                                                                        ]"
                                                                        :key="i"
                                                                        class="border border-slate-300 p-2 align-top text-[13px]"
                                                                        :class="[
                                                                            i ===
                                                                            0
                                                                                ? 'font-bold'
                                                                                : '',
                                                                            [
                                                                                2,
                                                                                7,
                                                                                10,
                                                                            ].includes(
                                                                                i,
                                                                            )
                                                                                ? 'text-right'
                                                                                : 'text-left',
                                                                        ]"
                                                                    >
                                                                        {{
                                                                            i >=
                                                                            7
                                                                                ? line.cells[
                                                                                      i
                                                                                  ].value.replace(
                                                                                      /^USD /,
                                                                                      '',
                                                                                  )
                                                                                : line
                                                                                      .cells[
                                                                                      i
                                                                                  ]
                                                                                      .value
                                                                        }}
                                                                    </td>
                                                                </tr>
                                                            </tbody>
                                                        </table>
                                                    </div>
                                                    <p
                                                        class="mb-2 font-bold text-[#12304c]"
                                                    >
                                                        Additional Information
                                                    </p>
                                                    <p
                                                        v-for="(
                                                            line, li
                                                        ) in emailRows(
                                                            emailDrafts[q.id]
                                                                .body,
                                                        )"
                                                        :key="li"
                                                        class="mb-3 text-[14px] leading-[21px] font-normal"
                                                    >
                                                        <strong
                                                            v-if="
                                                                emailRows(
                                                                    emailDrafts[
                                                                        q.id
                                                                    ].body,
                                                                ).length > 1
                                                            "
                                                            class="block"
                                                            >{{
                                                                line.cells[0]
                                                                    .value
                                                            }}</strong
                                                        ><span
                                                            >Lead Time:
                                                            {{
                                                                line.cells[4]
                                                                    .value
                                                            }}</span
                                                        ><br /><span
                                                            >Condition:
                                                            {{
                                                                line.cells[5]
                                                                    .value
                                                            }}</span
                                                        ><br /><span
                                                            >Packaging:
                                                            {{
                                                                line.cells[6]
                                                                    .value
                                                            }}</span
                                                        >
                                                    </p>
                                                </template>
                                            </template>
                                            <template v-else>
                                                <p
                                                    v-if="
                                                        block.text.startsWith(
                                                            'Payment Terms:',
                                                        )
                                                    "
                                                    class="mt-4 mb-2 font-bold text-[#12304c]"
                                                >
                                                    Commercial terms
                                                </p>
                                                <div
                                                    class="mb-[14px] break-words"
                                                >
                                                    <div
                                                        v-for="(
                                                            line, li
                                                        ) in block.text.split(
                                                            '\n',
                                                        )"
                                                        :key="li"
                                                        :class="
                                                            line.startsWith(
                                                                'Grand Total:',
                                                            )
                                                                ? 'mt-1 text-[14px] font-normal text-slate-800'
                                                                : ''
                                                        "
                                                    >
                                                        {{ line }}
                                                    </div>
                                                </div>
                                            </template>
                                        </div>
                                    </div>
                                    <div
                                        class="bg-[#12304c] p-4 text-center text-[11px] leading-relaxed text-white"
                                    >
                                        <strong>CHIPAXIA</strong>
                                        <div>www.chipaxia.com</div>
                                        <div>
                                            info@chipaxia.com | +1 302-613-4473
                                        </div>
                                        <div>
                                            1007 N Orange St, Wilmington, DE
                                            19801, USA
                                        </div>
                                    </div>
                                </div>
                                <details class="rounded border p-2">
                                    <summary class="cursor-pointer">
                                        Edit email message
                                    </summary>
                                    <label class="block"
                                        >Message<textarea
                                            v-model="emailDrafts[q.id].body"
                                            @input="
                                                emailDrafts[q.id].confirmed =
                                                    false
                                            "
                                            rows="10"
                                            class="block w-full rounded border p-2"
                                            maxlength="12000"
                                        />
                                    </label>
                                </details>
                                <p>Attachment: {{ q.erp_reference }}.pdf</p>
                                <p
                                    v-if="
                                        emailDrafts[q.id].pdf_sha256 !==
                                        q.pdf_sha256
                                    "
                                    class="text-red-700"
                                >
                                    PDF changed. Preview the customer email
                                    again.
                                </p>
                                <label class="block"
                                    ><input
                                        v-model="emailDrafts[q.id].confirmed"
                                        type="checkbox"
                                    />
                                    I have reviewed the recipient, message and
                                    official PDF and authorize sending.</label
                                >
                                <p v-if="!q.email_enabled">
                                    Email sending is disabled in configuration.
                                </p>
                                <button
                                    type="button"
                                    :disabled="
                                        !q.email_enabled ||
                                        !emailDrafts[q.id].confirmed ||
                                        emailDrafts[q.id].pdf_sha256 !==
                                            q.pdf_sha256 ||
                                        syncBusy !== null
                                    "
                                    class="rounded border px-3 py-1 disabled:opacity-40"
                                    @click="sendQuotationEmail(q)"
                                >
                                    Send quotation email
                                </button>
                            </div>
                        </div>
                        <p v-if="syncError[q.id]" class="text-red-700">
                            {{ syncError[q.id] }}
                        </p>
                    </div>
                </div>
                <p
                    v-if="!visibleQuotes.length"
                    class="p-6 text-center text-sm text-slate-500"
                >
                    No matching quotations.
                </p>
            </section>
        </div>
    </AdminLayout>
</template>
