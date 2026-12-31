<script setup lang="ts">
import { Head, router, usePage } from '@inertiajs/vue3';
import { computed, ref, watch, onMounted, onUnmounted } from 'vue';
import AdminLayout from '@/layouts/AdminLayout.vue';

type Audit = {
    id: number;
    reference: string;
    actor_id: number | null;
    actor_name: string | null;
    reason: string;
    created_at: string;
    before_mapping?: string;
    after_mapping?: string;
    before_identity?: string;
    after_identity?: string;
};
const props = defineProps<{
    recovery_audit: Audit[];
    identity_audit: Audit[];
    stalled_audit: Audit[];
    activity: {
        id: number;
        operation: string;
        outcome: string;
        http_status: number | null;
        duration_ms: number;
        actor_id: number | null;
        created_at: string;
    }[];
    erp_url: string | null;
    writes_enabled: boolean;
    sync_counts: Record<string, number>;
    mapping_count: number;
    reconciliation: {
        uncertain_links: {
            id: number;
            sourcing_request_id: number;
            reference: string;
            company: string;
            status: string;
            erp_thirdparty_id: number | null;
            erp_contact_id: number | null;
            last_error_code: string | null;
            updated_at: string;
        }[];
        attention_runs: {
            id: number;
            reference: string;
            company: string;
            status: string;
            reason_code: string | null;
            updated_at: string;
        }[];
        missing_history: {
            id: number;
            reference: string;
            company: string;
            created_at: string;
            contact_name: string;
            contact_email: string;
            country_code: string | null;
            status: string;
            part_number: string;
            quantity: number;
        }[];
    };
    sync_runs: {
        id: number;
        sourcing_request_id: number;
        status: string;
        reason_code: string | null;
        candidate_company_id: number | null;
        contact_name: string;
        contact_email: string;
        country_code: string | null;
        approved_by: number | null;
        approved_at: string | null;
        retry_of_id: number | null;
        requested_by: number | null;
        mapping_id: number | null;
        created_at: string;
        finished_at: string | null;
        reference: string;
        company: string;
        erp_thirdparty_id: number | null;
        erp_contact_id: number | null;
    }[];
    health: {
        currency: string;
        status: 'connected' | 'disabled' | 'error';
        reachable: boolean;
        read_access: boolean;
        version: string | null;
        response_ms: number | null;
        checked_at: string;
        message: string;
    };
}>();

const tabs = [
    { id: 'sync', label: 'Synchronization' },
    { id: 'approvals', label: 'Approvals' },
    { id: 'reconciliation', label: 'Reconciliation' },
    { id: 'audit', label: 'Audit History' },
    { id: 'logs', label: 'API logs' },
] as const;
const activeTab = ref<(typeof tabs)[number]['id']>('sync');
const approvalBusy = ref(false);
const approvalError = ref('');
const approvalRuns = computed(() =>
    props.sync_runs.filter(
        (run) =>
            run.status === 'review' &&
            run.reason_code === 'new_contact_requires_company_approval' &&
            run.candidate_company_id !== null &&
            run.erp_thirdparty_id === null &&
            !props.sync_runs.some(
                (other) =>
                    other.sourcing_request_id === run.sourcing_request_id &&
                    other.id > run.id,
            ),
    ),
);
function approveContact(run: (typeof props.sync_runs)[number]) {
    if (approvalBusy.value || !props.writes_enabled) return;
    if (
        !window.confirm(
            'Confirm you have independently verified this contact belongs to ERP company #' +
                run.candidate_company_id +
                ': ' +
                run.contact_name +
                ' (' +
                run.contact_email +
                '). Create this contact?',
        )
    )
        return;
    approvalBusy.value = true;
    approvalError.value = '';
    router.post(
        '/admin/erp/runs/' + run.id + '/approve-contact',
        { confirmed: true, company_id: run.candidate_company_id },
        {
            preserveScroll: true,
            onError: (errors) => {
                approvalError.value = Object.values(errors).join(' ');
            },
            onFinish: () => {
                approvalBusy.value = false;
            },
        },
    );
}
type Identity = {
    company: string;
    contact_name: string;
    contact_email: string;
    country_code: string | null;
};
const identityId = ref<number | null>(null);
const identityOriginal = ref<Identity | null>(null);
const identity = ref({
    company: '',
    contact_name: '',
    contact_email: '',
    country_code: '',
    reason: '',
    confirmed: false,
});
const identityBusy = ref(false);
const identityError = ref('');
function editIdentity(
    rfq: (typeof props.reconciliation.missing_history)[number],
) {
    identityId.value = rfq.id;
    identityOriginal.value = {
        company: rfq.company,
        contact_name: rfq.contact_name,
        contact_email: rfq.contact_email,
        country_code: rfq.country_code,
    };
    identity.value = {
        ...identityOriginal.value,
        country_code: rfq.country_code ?? '',
        reason: '',
        confirmed: false,
    };
    identityError.value = '';
}
function saveIdentity() {
    if (
        identityBusy.value ||
        identityId.value === null ||
        !identity.value.confirmed
    )
        return;
    identityBusy.value = true;
    identityError.value = '';
    router.post(
        '/admin/erp/rfqs/' + identityId.value + '/correct-identity',
        {
            ...identity.value,
            country_code: identity.value.country_code.trim().toUpperCase(),
            original: identityOriginal.value,
        },
        {
            preserveScroll: true,
            onSuccess: () => {
                identityId.value = null;
                comparison.value = null;
                compareId.value = null;
            },
            onError: (errors) => {
                identityError.value = Object.values(errors).join(' ');
            },
            onFinish: () => {
                identityBusy.value = false;
            },
        },
    );
}
const linkBusy = ref(false);
const linkError = ref('');
const canLinkExisting = computed(() => {
    const c = comparison.value?.comparison;
    if (
        !c ||
        c.company.reason !== 'Verify company identity before linking' ||
        !c.contact_scan_complete ||
        c.company.candidates.length !== 1 ||
        c.contact_candidates.length !== 1
    )
        return false;
    const company = c.company.candidates[0],
        contact = c.contact_candidates[0];
    return (
        company.name_match &&
        company.country_match &&
        Number(company.erp_id) > 0 &&
        Number(contact.erp_contact_id) > 0 &&
        Number(company.erp_id) === Number(contact.erp_thirdparty_id)
    );
});
function linkExisting(id: number) {
    if (
        linkBusy.value ||
        !canLinkExisting.value ||
        compareId.value !== id ||
        !comparison.value ||
        identityId.value !== null
    )
        return;
    const company = comparison.value.comparison.company.candidates[0],
        contact = comparison.value.comparison.contact_candidates[0];
    if (
        !window.confirm(
            'Confirm independently verified identity and affiliation. Link to ERP company #' +
                company.erp_id +
                ' and contact #' +
                contact.erp_contact_id +
                '? No ERP records will be created.',
        )
    )
        return;
    linkBusy.value = true;
    linkError.value = '';
    router.post(
        '/admin/erp/rfqs/' + id + '/link-existing',
        {
            confirmed: true,
            company_id: Number(company.erp_id),
            contact_id: Number(contact.erp_contact_id),
        },
        {
            preserveScroll: true,
            onSuccess: () => {
                comparison.value = null;
                compareId.value = null;
            },
            onError: (errors) => {
                linkError.value = Object.values(errors).join(' ');
            },
            onFinish: () => {
                linkBusy.value = false;
            },
        },
    );
}
const auditSearch = ref('');
const audits = computed(() =>
    [
        ...props.recovery_audit.map((a) => ({ ...a, kind: 'Mapping' })),
        ...props.identity_audit.map((a) => ({ ...a, kind: 'Identity' })),
        ...props.stalled_audit.map((a) => ({ ...a, kind: 'Stalled run' })),
    ]
        .sort((a, b) => b.created_at.localeCompare(a.created_at))
        .filter((a) =>
            [a.reference, a.actor_name, a.actor_id, a.reason, a.kind]
                .join(' ')
                .toLowerCase()
                .includes(auditSearch.value.toLowerCase()),
        ),
);
const stalledError = ref('');
const stalledBusy = ref(false);
function resolveStalled(id: number) {
    const reason = window.prompt(
        'Reason for resolving this stalled run (minimum 10 characters)',
    );
    if (
        !reason ||
        reason.trim().length < 10 ||
        !window.confirm(
            'Confirm all ERP workers are stopped, no ERP jobs remain, and no request is still in flight. Mark failed without retry?',
        )
    )
        return;
    stalledBusy.value = true;
    stalledError.value = '';
    router.post(
        '/admin/erp/runs/' + id + '/resolve-stalled',
        { confirmed: true, reason },
        {
            preserveScroll: true,
            onError: (e) => {
                stalledError.value = Object.values(e).join(' ');
            },
            onFinish: () => {
                stalledBusy.value = false;
            },
        },
    );
}
function canCreateMissing(
    link: (typeof props.reconciliation.uncertain_links)[number],
) {
    const c = comparison.value?.comparison;
    return (
        !!c &&
        compareId.value === link.sourcing_request_id &&
        ['creating_contact', 'write_uncertain'].includes(link.status) &&
        link.erp_contact_id === null &&
        c.company.reason === 'Verify company identity before linking' &&
        c.company.candidates.length === 1 &&
        c.company.candidates[0].name_match &&
        c.company.candidates[0].country_match &&
        Number(c.company.candidates[0].erp_id) ===
            Number(link.erp_thirdparty_id) &&
        Number(link.erp_thirdparty_id) > 0 &&
        c.contact_scan_complete &&
        c.contact_candidates.length === 0
    );
}
function createMissing(
    link: (typeof props.reconciliation.uncertain_links)[number],
) {
    if (
        !canCreateMissing(link) ||
        !props.writes_enabled ||
        mappingBusy.value ||
        mappingReason.value.trim().length < 10 ||
        !window.confirm(
            'Confirm independently verified affiliation, stopped workers, and no in-flight ERP request. Authorize ONE new contact in the existing company?',
        )
    )
        return;
    mappingBusy.value = true;
    mappingError.value = '';
    router.post(
        '/admin/erp/mappings/' + link.id + '/recover-contact',
        {
            confirmed: true,
            company_id: link.erp_thirdparty_id,
            reason: mappingReason.value,
        },
        {
            preserveScroll: true,
            onSuccess: () => {
                comparison.value = null;
                compareId.value = null;
                mappingReason.value = '';
            },
            onError: (e) => {
                mappingError.value = Object.values(e).join(' ');
            },
            onFinish: () => {
                mappingBusy.value = false;
            },
        },
    );
}
const mappingBusy = ref(false);
const mappingError = ref('');
const mappingReason = ref('');
function recoverMapping(
    link: (typeof props.reconciliation.uncertain_links)[number],
) {
    if (
        mappingBusy.value ||
        props.writes_enabled ||
        !canLinkExisting.value ||
        compareId.value !== link.sourcing_request_id ||
        !comparison.value ||
        mappingReason.value.trim().length < 10
    )
        return;
    const company = comparison.value.comparison.company.candidates[0],
        contact = comparison.value.comparison.contact_candidates[0];
    if (
        !window.confirm(
            'Confirm independently verified existing ERP company and contact, and that all ERP workers are stopped. Repair local mapping only?',
        )
    )
        return;
    mappingBusy.value = true;
    mappingError.value = '';
    router.post(
        '/admin/erp/mappings/' + link.id + '/recover',
        {
            confirmed: true,
            company_id: Number(company.erp_id),
            contact_id: Number(contact.erp_contact_id),
            reason: mappingReason.value,
        },
        {
            preserveScroll: true,
            onSuccess: () => {
                comparison.value = null;
                compareId.value = null;
                mappingReason.value = '';
            },
            onError: (errors) => {
                mappingError.value = Object.values(errors).join(' ');
            },
            onFinish: () => {
                mappingBusy.value = false;
            },
        },
    );
}
const compareBusy = ref(false);
const compareId = ref<number | null>(null);
const compareError = ref('');
type Comparison = {
    corrections: {
        id: number;
        actor_id: number | null;
        reason: string;
        created_at: string;
        before: Identity;
        after: Identity;
    }[];
    checked_at: string;
    rfq: {
        company: string;
        country_code: string | null;
        contact_email: string;
    };
    comparison: {
        company: {
            reason: string;
            candidates: {
                erp_id: string;
                name: string;
                country_code: string;
                email: string;
                country_match: boolean;
                name_match: boolean;
                email_match: boolean;
            }[];
        };
        contact_candidates: {
            erp_contact_id: string;
            erp_thirdparty_id: string | null;
            name: string;
            email: string;
        }[];
        contact_scan_complete: boolean;
        local_links: {
            sourcing_request_id: number;
            erp_thirdparty_id: number;
            erp_contact_id: number;
            status: string;
        }[];
    };
};
const comparison = ref<Comparison | null>(null);
async function compareCustomer(id: number) {
    if (compareBusy.value) return;
    compareId.value = id;
    compareBusy.value = true;
    comparison.value = null;
    compareError.value = '';
    try {
        const response = await fetch('/admin/erp/rfqs/' + id + '/compare', {
            headers: { Accept: 'application/json' },
            cache: 'no-store',
        });
        if (!response.ok)
            throw new Error(
                'Comparison unavailable. Check ERP connection or retry later.',
            );
        comparison.value = await response.json();
    } catch {
        compareError.value = 'Comparison unavailable. Do not assume no match.';
    } finally {
        compareBusy.value = false;
    }
}
const recoveryBusy = ref(false);
const recoveryError = ref('');
function eligibleMissing(
    rfq: (typeof props.reconciliation.missing_history)[number],
) {
    return (
        ['open', 'sourcing', 'quoted'].includes(rfq.status) &&
        /^[A-Z]{2}$/.test(rfq.country_code ?? '') &&
        !!rfq.contact_name &&
        !!rfq.contact_email &&
        !!rfq.company
    );
}
function queueMissing(
    rfq: (typeof props.reconciliation.missing_history)[number],
) {
    if (recoveryBusy.value || !props.writes_enabled || !eligibleMissing(rfq))
        return;
    if (
        !window.confirm(
            'Confirm you independently verified the customer identity and country for ' +
                rfq.reference +
                '. Queue synchronization? This may create ERP records.',
        )
    )
        return;
    recoveryBusy.value = true;
    recoveryError.value = '';
    router.post(
        '/admin/erp/rfqs/' + rfq.id + '/queue-missing',
        { confirmed: true },
        {
            preserveScroll: true,
            onError: (errors) => {
                recoveryError.value = Object.values(errors).join(' ');
            },
            onFinish: () => {
                recoveryBusy.value = false;
            },
        },
    );
}
const retryBusy = ref(false);
const retryError = ref('');
function canRetry(run: (typeof props.sync_runs)[number]) {
    return (
        run.status === 'skipped' &&
        run.reason_code === 'writes_disabled' &&
        run.mapping_id === null &&
        !props.sync_runs.some(
            (other) =>
                other.sourcing_request_id === run.sourcing_request_id &&
                (other.id > run.id ||
                    ['queued', 'processing', 'failed'].includes(other.status)),
        )
    );
}
function retryRun(run: (typeof props.sync_runs)[number]) {
    if (retryBusy.value || !props.writes_enabled || !canRetry(run)) return;
    if (
        !window.confirm(
            'Queue synchronization for ' +
                run.reference +
                '? This may create ERP customer and contact records.',
        )
    )
        return;
    retryBusy.value = true;
    retryError.value = '';
    router.post(
        '/admin/erp/runs/' + run.id + '/retry',
        { confirmed: true },
        {
            preserveScroll: true,
            onError: (errors) => {
                retryError.value = Object.values(errors).join(' ');
            },
            onFinish: () => {
                retryBusy.value = false;
            },
        },
    );
}
const syncSearch = ref('');
const syncStatus = ref('all');
const filteredRuns = computed(() => {
    const query = syncSearch.value.trim().toLowerCase();
    return props.sync_runs.filter(
        (run) =>
            (syncStatus.value === 'all' || run.status === syncStatus.value) &&
            [
                run.reference,
                run.company,
                run.reason_code ?? '',
                String(run.erp_thirdparty_id ?? ''),
                String(run.erp_contact_id ?? ''),
            ].some((value) => value.toLowerCase().includes(query)),
    );
});
const outcome = ref('all');
const search = ref('');
const filtered = computed(() =>
    props.activity.filter(
        (row) =>
            (outcome.value === 'all' || row.outcome === outcome.value) &&
            row.operation
                .toLowerCase()
                .includes(search.value.toLowerCase().trim()),
    ),
);
const successful = computed(
    () =>
        props.activity.filter((row) =>
            ['success', 'empty'].includes(row.outcome),
        ).length,
);
const page = usePage();
watch(
    () => page.url,
    (url) => {
        const params = new URL(url, 'http://localhost').searchParams;
        const tab = tabs.find((item) => item.id === params.get('tab'));
        if (tab) activeTab.value = tab.id;
        if (params.get('notice') === 'reviews') {
            syncSearch.value = '';
            syncStatus.value = 'review';
        }
        if (params.get('notice') === 'skipped') {
            syncSearch.value = '';
            syncStatus.value = 'skipped';
        }
    },
    { immediate: true },
);
const live = ref(true);
let liveTimer: ReturnType<typeof setInterval> | undefined;
const checking = ref(false);
onMounted(() => {
    liveTimer = setInterval(() => {
        if (
            !live.value ||
            checking.value ||
            approvalBusy.value ||
            retryBusy.value ||
            recoveryBusy.value ||
            compareBusy.value ||
            linkBusy.value ||
            mappingBusy.value ||
            stalledBusy.value ||
            identityId.value !== null ||
            document.visibilityState !== 'visible'
        )
            return;
        checking.value = true;
        router.reload({
            only: [
                'writes_enabled',
                'sync_counts',
                'mapping_count',
                'sync_runs',
                'reconciliation',
            ],
            onFinish: () => {
                checking.value = false;
            },
        });
    }, 15000);
});
onUnmounted(() => clearInterval(liveTimer));
function refresh() {
    if (checking.value) return;
    checking.value = true;
    router.reload({
        only: [
            'health',
            'activity',
            'recovery_audit',
            'identity_audit',
            'stalled_audit',
            'writes_enabled',
            'sync_counts',
            'mapping_count',
            'sync_runs',
            'reconciliation',
        ],
        onFinish: () => {
            checking.value = false;
        },
    });
}
</script>

<template>
    <Head title="ERP Integration — Chipaxia" />
    <AdminLayout>
        <template #title>ERP Integration</template>
        <template #actions>
            <a
                v-if="erp_url"
                :href="erp_url"
                target="_blank"
                rel="noopener noreferrer"
                class="rounded-md border border-slate-300 bg-white px-4 py-2 text-sm font-semibold text-slate-900 hover:bg-slate-50"
                >Open Dolibarr ERP ↗</a
            >
            <button
                type="button"
                :disabled="checking"
                @click="refresh"
                class="rounded-md bg-amber-500 px-4 py-2 text-sm font-semibold text-slate-950 disabled:opacity-50"
            >
                {{ checking ? 'Checking…' : 'Test connection' }}
            </button>
        </template>
        <section
            class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm"
        >
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div class="flex flex-wrap items-center gap-3">
                    <h2 class="font-semibold text-slate-950">Dolibarr ERP</h2>
                    <span
                        class="rounded-md px-2 py-1 text-xs font-semibold capitalize"
                        :class="
                            health.status === 'connected'
                                ? 'bg-emerald-50 text-emerald-800'
                                : health.status === 'error'
                                  ? 'bg-red-50 text-red-800'
                                  : 'bg-slate-100 text-slate-600'
                        "
                        >{{ health.status }}</span
                    >
                    <span class="text-xs text-slate-600"
                        >v{{ health.version ?? '—' }} · {{ health.currency }} ·
                        {{ health.response_ms ?? '—' }} ms</span
                    >
                </div>
                <span
                    class="rounded-md px-2 py-1 text-xs font-medium"
                    :class="
                        writes_enabled
                            ? 'bg-amber-50 text-amber-900'
                            : 'bg-slate-100 text-slate-700'
                    "
                    >ERP writes
                    {{ writes_enabled ? 'enabled' : 'disabled' }}</span
                >
            </div>
            <p class="mt-2 text-xs text-slate-600" role="status">
                {{ health.message }}
            </p>
            <details class="mt-2 text-xs text-slate-600">
                <summary class="cursor-pointer font-medium">
                    Connection details
                </summary>
                <p class="mt-2">
                    Single instance · Server:
                    {{ health.reachable ? 'Verified' : 'Not verified' }} ·
                    Third-party read access:
                    {{ health.read_access ? 'Verified' : 'Not verified' }} ·
                    Last check:
                    {{ new Date(health.checked_at).toLocaleString() }}
                </p>
                <p class="mt-1">
                    Customer and contact synchronization implemented.
                    Quotations, orders, invoices and supplier synchronization
                    planned.
                </p>
            </details>
            <div class="mt-3 grid grid-cols-2 gap-2 sm:grid-cols-4">
                <div
                    v-for="item in [
                        { label: 'Synced RFQs', value: mapping_count },
                        {
                            label: 'Active runs',
                            value:
                                Number(sync_counts.queued ?? 0) +
                                Number(sync_counts.processing ?? 0),
                        },
                        {
                            label: 'Contact approvals (recent)',
                            value: approvalRuns.length,
                        },
                        {
                            label: 'Issues shown',
                            value:
                                reconciliation.uncertain_links.length +
                                reconciliation.attention_runs.length,
                        },
                    ]"
                    :key="item.label"
                    class="rounded-lg border border-slate-200 px-3 py-2"
                >
                    <p class="text-xs text-slate-500">{{ item.label }}</p>
                    <p class="text-xl font-semibold text-slate-950">
                        {{ item.value }}
                    </p>
                </div>
            </div>
        </section>
        <div
            class="mt-3 flex flex-wrap items-center justify-between gap-2 text-xs text-slate-600"
        >
            <label class="flex items-center gap-2"
                ><input v-model="live" type="checkbox" /> Auto refresh workspace
                (15s)</label
            >
            <span v-if="checking" role="status">Refreshing…</span>
        </div>
        <nav
            aria-label="ERP sections"
            class="mt-4 flex flex-wrap gap-1 rounded-lg border border-slate-200 bg-white p-1"
        >
            <button
                v-for="tab in tabs"
                :key="tab.id"
                type="button"
                :aria-pressed="activeTab === tab.id"
                @click="activeTab = tab.id"
                class="rounded-md px-3 py-2 text-sm font-medium"
                :class="
                    activeTab === tab.id
                        ? 'bg-slate-900 text-white'
                        : 'text-slate-600 hover:bg-slate-100'
                "
            >
                {{ tab.label }}
                <span
                    v-if="tab.id === 'approvals' && approvalRuns.length"
                    class="ml-1 rounded-full bg-amber-400 px-2 text-xs text-slate-950"
                    >{{ approvalRuns.length }}</span
                ><span
                    v-if="
                        tab.id === 'reconciliation' &&
                        reconciliation.uncertain_links.length +
                            reconciliation.attention_runs.length +
                            reconciliation.missing_history.length
                    "
                    class="ml-1 rounded-full bg-amber-400 px-2 text-xs text-slate-950"
                    >{{
                        reconciliation.uncertain_links.length +
                        reconciliation.attention_runs.length +
                        reconciliation.missing_history.length
                    }}</span
                >
            </button>
        </nav>
        <section
            v-show="activeTab === 'approvals'"
            class="mt-3 rounded-xl border border-slate-200 bg-white p-4 shadow-sm"
        >
            <div class="space-y-2">
                <h3 class="font-semibold">New contact approvals</h3>
                <p class="text-sm text-slate-600">
                    Independently verify company affiliation before approving.
                    {{
                        writes_enabled
                            ? 'ERP writes enabled.'
                            : 'ERP writes disabled; approval unavailable.'
                    }}
                </p>
                <p
                    v-if="approvalError"
                    role="alert"
                    class="mt-2 text-sm text-red-800"
                >
                    {{ approvalError }}
                </p>
                <div
                    v-for="run in approvalRuns"
                    :key="run.id"
                    class="mt-3 flex flex-wrap items-center justify-between gap-3 border-t pt-3"
                >
                    <div class="text-sm">
                        <strong
                            >{{ run.reference }} · {{ run.company }} ({{
                                run.country_code
                            }})</strong
                        >
                        <p>{{ run.contact_name }} · {{ run.contact_email }}</p>
                        <p>
                            Candidate ERP company #{{
                                run.candidate_company_id
                            }}
                        </p>
                    </div>
                    <button
                        type="button"
                        :disabled="!writes_enabled || approvalBusy"
                        @click="approveContact(run)"
                        class="rounded-md bg-amber-500 px-3 py-2 text-sm font-semibold text-slate-950 disabled:opacity-50"
                    >
                        Approve new contact
                    </button>
                </div>
                <p
                    v-if="!approvalRuns.length"
                    class="mt-2 text-sm text-slate-500"
                >
                    No eligible contact approvals in recent runs.
                </p>
            </div>
        </section>
        <section
            v-show="activeTab === 'sync'"
            class="mt-3 rounded-xl border border-slate-200 bg-white p-4 shadow-sm"
        >
            <h2 class="text-lg font-semibold">RFQ synchronization</h2>
            <p v-if="retryError" role="alert" class="mt-2 text-sm text-red-800">
                {{ retryError }}
            </p>
            <p class="mt-2 text-xs text-slate-600">
                Only unmapped RFQs skipped with writes disabled can be queued
                again. Failed runs require reconciliation. A queue worker must
                process queued jobs.
            </p>
            <p class="mt-1 text-xs text-slate-500">
                Run totals include historical attempts, not unique RFQs. Latest
                100 runs shown.
            </p>
            <div class="mt-3 flex flex-wrap gap-2 text-xs">
                <div class="rounded-md border px-2 py-1">
                    Synced mappings: {{ mapping_count }}
                </div>
                <div
                    v-for="status in [
                        'queued',
                        'processing',
                        'synced',
                        'review',
                        'failed',
                        'skipped',
                    ]"
                    :key="status"
                    class="rounded-md border px-2 py-1 capitalize"
                >
                    {{ status }} runs: {{ sync_counts[status] ?? 0 }}
                </div>
            </div>
            <div class="mt-4 flex flex-wrap items-center gap-3">
                <input
                    v-model="syncSearch"
                    aria-label="Search RFQ synchronization"
                    placeholder="Search RFQ, company, reason or ERP ID"
                    class="rounded-md border border-slate-300 px-3 py-2 text-sm sm:w-80"
                />
                <select
                    v-model="syncStatus"
                    aria-label="Filter synchronization status"
                    class="rounded-md border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 [color-scheme:light]"
                >
                    <option class="bg-white text-slate-900" value="all">
                        All statuses
                    </option>
                    <option
                        class="bg-white text-slate-900"
                        v-for="status in [
                            'queued',
                            'processing',
                            'synced',
                            'review',
                            'failed',
                            'skipped',
                        ]"
                        :key="status"
                        :value="status"
                    >
                        {{ status }}
                    </option>
                </select>
                <span class="text-xs text-slate-500"
                    >{{ filteredRuns.length }} of {{ sync_runs.length }} recent
                    runs</span
                >
            </div>
            <div class="mt-3 max-h-[60vh] overflow-auto">
                <table class="w-full text-left text-sm">
                    <thead class="sticky top-0 bg-white">
                        <tr class="border-b text-slate-600">
                            <th class="p-2">RFQ</th>
                            <th class="p-2">Company</th>
                            <th class="p-2">Run status</th>
                            <th class="p-2">Reason</th>
                            <th class="p-2">ERP company / contact</th>
                            <th class="p-2">Queued at</th>
                            <th class="p-2">Finished at</th>
                            <th class="p-2">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="run in filteredRuns"
                            :key="run.id"
                            class="border-b border-slate-100"
                            :class="
                                run.status === 'review'
                                    ? 'bg-amber-50'
                                    : run.status === 'failed'
                                      ? 'bg-red-50'
                                      : ''
                            "
                        >
                            <td class="p-2">{{ run.reference }}</td>
                            <td class="p-2">{{ run.company }}</td>
                            <td class="p-2">
                                <span
                                    class="rounded-md px-2 py-1 text-xs font-medium capitalize"
                                    :class="
                                        run.status === 'synced'
                                            ? 'bg-emerald-50 text-emerald-800'
                                            : run.status === 'review'
                                              ? 'bg-amber-50 text-amber-800'
                                              : run.status === 'failed'
                                                ? 'bg-red-50 text-red-800'
                                                : 'bg-slate-100 text-slate-700'
                                    "
                                    >{{ run.status }}</span
                                >
                            </td>
                            <td class="p-2">
                                {{ run.reason_code ?? '—' }}
                                <p
                                    v-if="run.approved_by"
                                    class="text-xs text-slate-500"
                                >
                                    Approved by #{{ run.approved_by }} ·
                                    {{ run.approved_at }}
                                </p>
                            </td>
                            <td class="p-2">
                                {{ run.erp_thirdparty_id ?? '—' }} /
                                {{ run.erp_contact_id ?? '—' }}
                            </td>
                            <td class="p-2 whitespace-nowrap">
                                {{ run.created_at }}
                            </td>
                            <td class="p-2 whitespace-nowrap">
                                {{ run.finished_at ?? '—' }}
                            </td>
                            <td class="p-2">
                                <button
                                    v-if="canRetry(run)"
                                    type="button"
                                    :disabled="!writes_enabled || retryBusy"
                                    @click="retryRun(run)"
                                    class="rounded-md border border-slate-300 bg-white px-3 py-1 text-slate-900 disabled:opacity-50"
                                >
                                    Queue sync
                                </button>
                                <p
                                    v-if="run.retry_of_id"
                                    class="text-xs text-slate-500"
                                >
                                    Retry of #{{ run.retry_of_id }} by #{{
                                        run.requested_by
                                    }}
                                </p>
                            </td>
                        </tr>
                        <tr v-if="!filteredRuns.length">
                            <td colspan="8" class="p-4 text-slate-500">
                                No matching synchronization runs.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>
        <section
            v-show="activeTab === 'reconciliation'"
            class="mt-3 rounded-xl border border-slate-200 bg-white p-4 shadow-sm"
        >
            <h2 class="text-lg font-semibold">ERP reconciliation</h2>
            <p class="mt-1 text-sm text-slate-600">
                Recovery diagnostics. Each category shows up to 100 records. Do
                not retry uncertain writes before checking Dolibarr.
            </p>
            <div class="mt-4 grid gap-3 sm:grid-cols-3">
                <div class="rounded-lg border p-3">
                    Unresolved mappings:
                    {{ reconciliation.uncertain_links.length }}
                </div>
                <div class="rounded-lg border p-3">
                    Runs needing attention:
                    {{ reconciliation.attention_runs.length }}
                </div>
                <div class="rounded-lg border p-3">
                    RFQs without history or mapping:
                    {{ reconciliation.missing_history.length }}
                </div>
            </div>
            <h3 class="mt-5 font-semibold">Unresolved ERP mappings</h3>
            <p
                v-if="!reconciliation.uncertain_links.length"
                class="text-sm text-slate-500"
            >
                No unresolved mappings.
            </p>
            <div
                v-for="link in reconciliation.uncertain_links"
                :key="link.id"
                class="mt-2 rounded-md border p-3 text-sm"
            >
                <strong>{{ link.reference }} · {{ link.company }}</strong>
                <p>
                    {{ link.status }} ·
                    {{ link.last_error_code ?? 'Write intent in progress' }}
                </p>
                <p>
                    Mapping #{{ link.id }} · ERP company
                    {{ link.erp_thirdparty_id ?? 'unknown' }} / contact
                    {{ link.erp_contact_id ?? 'unknown' }} · Updated
                    {{ link.updated_at }}
                </p>
                <button
                    type="button"
                    :disabled="compareBusy || mappingBusy"
                    @click="
                        mappingReason = '';
                        mappingError = '';
                        compareCustomer(link.sourcing_request_id);
                    "
                    class="mt-2 rounded border px-3 py-1"
                >
                    Inspect existing ERP records
                </button>
                <p
                    v-if="
                        compareError && compareId === link.sourcing_request_id
                    "
                    role="alert"
                >
                    {{ compareError }}
                </p>
                <div
                    v-if="comparison && compareId === link.sourcing_request_id"
                    class="mt-2 space-y-2 border-t pt-2"
                >
                    <p>
                        RFQ: {{ comparison.rfq.company }} ·
                        {{ comparison.rfq.country_code }} ·
                        {{ comparison.rfq.contact_email }}
                    </p>
                    <p
                        v-for="company in comparison.comparison.company
                            .candidates"
                        :key="company.erp_id"
                    >
                        ERP company #{{ company.erp_id }} · {{ company.name }} ·
                        {{ company.country_code }} ·
                        {{
                            company.country_match
                                ? 'Country matches'
                                : 'Country mismatch'
                        }}
                    </p>
                    <p
                        v-for="contact in comparison.comparison
                            .contact_candidates"
                        :key="contact.erp_contact_id"
                    >
                        ERP contact #{{ contact.erp_contact_id }} · Company #{{
                            contact.erp_thirdparty_id
                        }}
                        · {{ contact.name }} · {{ contact.email }}
                    </p>
                    <p v-if="!canLinkExisting">
                        No unique verified company/contact pair. Recovery
                        blocked.
                    </p>
                    <p v-if="writes_enabled">
                        Disable ERP writes and stop workers before recovery.
                    </p>
                    <label
                        v-if="canLinkExisting || canCreateMissing(link)"
                        class="block"
                        >Recovery reason<textarea
                            v-model="mappingReason"
                            maxlength="1000"
                            class="block w-full rounded border p-2"
                        />
                    </label>
                    <button
                        v-if="canLinkExisting"
                        type="button"
                        :disabled="
                            writes_enabled ||
                            mappingBusy ||
                            compareBusy ||
                            mappingReason.trim().length < 10
                        "
                        @click="recoverMapping(link)"
                        class="rounded bg-slate-900 px-3 py-2 text-white disabled:opacity-50"
                    >
                        Recover verified mapping
                    </button>
                    <button
                        v-if="canCreateMissing(link)"
                        type="button"
                        :disabled="
                            !writes_enabled ||
                            mappingBusy ||
                            compareBusy ||
                            mappingReason.trim().length < 10
                        "
                        @click="createMissing(link)"
                        class="rounded border px-3 py-2 disabled:opacity-50"
                    >
                        Authorize missing contact creation
                    </button>
                    <p v-if="canCreateMissing(link)" class="text-xs">
                        No exact contact found. Creation requires explicit ERP
                        write enablement and independent verification.
                    </p>
                    <p v-if="mappingError" role="alert" class="text-red-800">
                        {{ mappingError }}
                    </p>
                </div>
            </div>
            <h3 class="mt-5 font-semibold">
                Failed or potentially delayed runs
            </h3>
            <p class="text-xs text-slate-500">
                Latest run per RFQ; queued or processing for 15 minutes or
                longer is flagged for investigation, not automatically declared
                failed.
            </p>
            <p
                v-if="!reconciliation.attention_runs.length"
                class="text-sm text-slate-500"
            >
                No runs needing attention.
            </p>
            <div
                v-for="run in reconciliation.attention_runs"
                :key="run.id"
                class="mt-2 rounded-md border p-3 text-sm"
            >
                <strong>{{ run.reference }} · {{ run.company }}</strong>
                <p>
                    Run #{{ run.id }} · {{ run.status }} ·
                    {{ run.reason_code ?? 'Check queue worker' }} · Updated
                    {{ run.updated_at }}
                </p>
                <button
                    v-if="['queued', 'processing'].includes(run.status)"
                    :disabled="writes_enabled || stalledBusy"
                    @click="resolveStalled(run.id)"
                    class="mt-2 rounded border px-3 py-1"
                >
                    Resolve stalled run (2h minimum)
                </button>
                <p v-if="stalledError" role="alert">{{ stalledError }}</p>
            </div>
            <h3 class="mt-5 font-semibold">RFQs without history or mapping</h3>
            <p v-if="recoveryError" role="alert" class="text-sm text-red-800">
                {{ recoveryError }}
            </p>
            <p v-if="!writes_enabled" class="text-xs text-slate-600">
                ERP writes disabled. Inspection is available; queueing is
                disabled.
            </p>
            <p class="text-xs text-slate-500">
                Includes legacy RFQs submitted before ERP integration. These are
                not necessarily failures.
            </p>
            <p
                v-if="!reconciliation.missing_history.length"
                class="text-sm text-slate-500"
            >
                No RFQs missing both history and mapping.
            </p>
            <div class="max-h-72 overflow-auto">
                <div
                    v-for="rfq in reconciliation.missing_history"
                    :key="rfq.id"
                    class="mt-2 rounded-md border p-3 text-sm"
                >
                    <strong>{{ rfq.reference }} · {{ rfq.company }}</strong>
                    <p>RFQ #{{ rfq.id }} · Received {{ rfq.created_at }}</p>
                    <details class="mt-2">
                        <summary
                            class="cursor-pointer font-medium text-slate-700"
                        >
                            Inspect RFQ
                        </summary>
                        <p class="mt-2">
                            {{ rfq.contact_name }} · {{ rfq.contact_email }}
                        </p>
                        <p>
                            Country: {{ rfq.country_code ?? 'Missing' }} ·
                            Status: {{ rfq.status }}
                        </p>
                        <p>{{ rfq.part_number }} · Qty {{ rfq.quantity }}</p>
                        <p
                            v-if="!eligibleMissing(rfq)"
                            class="text-xs text-amber-800"
                        >
                            Missing identity information or ineligible RFQ
                            status. Review before queueing.
                        </p>
                        <button
                            v-if="
                                ['open', 'sourcing', 'quoted'].includes(
                                    rfq.status,
                                )
                            "
                            type="button"
                            :disabled="identityBusy || compareBusy"
                            @click="editIdentity(rfq)"
                            class="mt-2 mr-2 rounded-md border px-3 py-1 text-sm"
                        >
                            Edit customer identity
                        </button>
                        <form
                            v-if="identityId === rfq.id"
                            @submit.prevent="saveIdentity"
                            class="mt-2 space-y-2 rounded-md border p-3"
                        >
                            <p class="text-xs">
                                Local correction only. No ERP writes or
                                automatic synchronization.
                            </p>
                            <label class="block"
                                >Company<input
                                    v-model="identity.company"
                                    required
                                    maxlength="150"
                                    class="block w-full rounded border p-2"
                            /></label>
                            <label class="block"
                                >Contact name<input
                                    v-model="identity.contact_name"
                                    required
                                    maxlength="150"
                                    class="block w-full rounded border p-2"
                            /></label>
                            <label class="block"
                                >Contact email<input
                                    v-model="identity.contact_email"
                                    type="email"
                                    required
                                    maxlength="255"
                                    class="block w-full rounded border p-2"
                            /></label>
                            <label class="block"
                                >Country (two-letter ISO code)<input
                                    v-model="identity.country_code"
                                    required
                                    maxlength="2"
                                    class="block w-full rounded border p-2 uppercase"
                            /></label>
                            <label class="block"
                                >Correction reason<textarea
                                    v-model="identity.reason"
                                    required
                                    minlength="10"
                                    maxlength="1000"
                                    class="block w-full rounded border p-2"
                                />
                            </label>
                            <label class="flex gap-2"
                                ><input
                                    v-model="identity.confirmed"
                                    type="checkbox"
                                    required
                                />
                                I independently verified this identity.</label
                            >
                            <p
                                v-if="identityError"
                                role="alert"
                                class="text-red-800"
                            >
                                {{ identityError }}
                            </p>
                            <button
                                type="button"
                                :disabled="identityBusy"
                                @click="identityId = null"
                                class="mr-2 rounded border px-3 py-1"
                            >
                                Cancel
                            </button>
                            <button
                                type="submit"
                                :disabled="identityBusy || !identity.confirmed"
                                class="rounded bg-slate-900 px-3 py-1 text-white disabled:opacity-50"
                            >
                                Save correction
                            </button>
                        </form>
                        <button
                            type="button"
                            :disabled="compareBusy || identityBusy"
                            @click="compareCustomer(rfq.id)"
                            class="mt-2 mr-2 rounded-md border border-slate-300 px-3 py-1 text-sm disabled:opacity-50"
                        >
                            {{
                                compareBusy && compareId === rfq.id
                                    ? 'Comparing…'
                                    : 'Compare ERP customer'
                            }}
                        </button>
                        <div
                            v-if="compareId === rfq.id"
                            class="mt-2 space-y-2 rounded-md border p-3 text-sm"
                        >
                            <p
                                v-if="compareError"
                                role="alert"
                                class="text-red-800"
                            >
                                {{ compareError }}
                            </p>
                            <template v-if="comparison">
                                <p class="font-semibold">
                                    {{ comparison.comparison.company.reason }}
                                </p>
                                <p class="text-xs">
                                    Snapshot: {{ comparison.checked_at }} ·
                                    Read-only
                                </p>
                                <div
                                    v-for="candidate in comparison.comparison
                                        .company.candidates"
                                    :key="candidate.erp_id"
                                    class="grid grid-cols-2 gap-2 border-t pt-2"
                                >
                                    <div>
                                        <strong>RFQ</strong>
                                        <p>{{ comparison.rfq.company }}</p>
                                        <p>
                                            {{
                                                comparison.rfq.country_code ??
                                                'Missing'
                                            }}
                                        </p>
                                        <p>
                                            {{ comparison.rfq.contact_email }}
                                        </p>
                                    </div>
                                    <div>
                                        <strong
                                            >ERP #{{ candidate.erp_id }}</strong
                                        >
                                        <p>{{ candidate.name }}</p>
                                        <p
                                            :class="
                                                candidate.country_match
                                                    ? 'text-emerald-800'
                                                    : 'text-red-800'
                                            "
                                        >
                                            {{
                                                candidate.country_code ||
                                                'Unknown'
                                            }}
                                            ·
                                            {{
                                                candidate.country_match
                                                    ? 'Country matches'
                                                    : 'Country mismatch'
                                            }}
                                        </p>
                                        <p>
                                            {{
                                                candidate.email ||
                                                'No company email'
                                            }}
                                        </p>
                                    </div>
                                </div>
                                <p class="font-semibold">
                                    Exact email contact matches
                                </p>
                                <p
                                    v-if="
                                        !comparison.comparison
                                            .contact_scan_complete
                                    "
                                    class="text-amber-800"
                                >
                                    Contact scan incomplete.
                                </p>
                                <p
                                    v-if="
                                        !comparison.comparison
                                            .contact_candidates.length
                                    "
                                >
                                    No contact matches returned.
                                </p>
                                <p
                                    v-for="contact in comparison.comparison
                                        .contact_candidates"
                                    :key="contact.erp_contact_id"
                                >
                                    Contact #{{ contact.erp_contact_id }} ·
                                    Company #{{ contact.erp_thirdparty_id }} ·
                                    {{ contact.name }} · {{ contact.email }}
                                </p>
                                <p>
                                    Related local mappings:
                                    {{
                                        comparison.comparison.local_links.length
                                    }}
                                </p>
                                <details v-if="comparison.corrections?.length">
                                    <summary>
                                        Identity correction history (latest
                                        {{ comparison.corrections.length }})
                                    </summary>
                                    <div
                                        v-for="entry in comparison.corrections"
                                        :key="entry.id"
                                        class="border-t py-2"
                                    >
                                        <p>
                                            {{ entry.created_at }} ·
                                            Administrator #{{
                                                entry.actor_id ?? 'Unavailable'
                                            }}
                                        </p>
                                        <p>{{ entry.reason }}</p>
                                        <p>
                                            Before: {{ entry.before.company }} ·
                                            {{ entry.before.contact_name }} ·
                                            {{ entry.before.contact_email }} ·
                                            {{ entry.before.country_code }}
                                        </p>
                                        <p>
                                            After: {{ entry.after.company }} ·
                                            {{ entry.after.contact_name }} ·
                                            {{ entry.after.contact_email }} ·
                                            {{ entry.after.country_code }}
                                        </p>
                                    </div>
                                </details>
                                <p class="text-xs text-slate-600">
                                    Verify identity independently. Comparison
                                    does not authorize linking or creation.
                                </p>
                                <p
                                    v-if="linkError"
                                    role="alert"
                                    class="text-red-800"
                                >
                                    {{ linkError }}
                                </p>
                                <button
                                    v-if="
                                        canLinkExisting &&
                                        ['open', 'sourcing', 'quoted'].includes(
                                            rfq.status,
                                        )
                                    "
                                    type="button"
                                    :disabled="
                                        linkBusy ||
                                        compareBusy ||
                                        identityId !== null
                                    "
                                    @click="linkExisting(rfq.id)"
                                    class="rounded bg-slate-900 px-3 py-2 text-white disabled:opacity-50"
                                >
                                    Link existing ERP customer
                                </button>
                                <p v-if="canLinkExisting" class="text-xs">
                                    Local mapping only; server rechecks
                                    identity. Available with ERP writes
                                    disabled.
                                </p>
                            </template>
                        </div>
                        <button
                            type="button"
                            :disabled="
                                !writes_enabled ||
                                recoveryBusy ||
                                identityId !== null ||
                                !eligibleMissing(rfq)
                            "
                            @click="queueMissing(rfq)"
                            class="mt-2 rounded-md border border-slate-300 px-3 py-1 text-sm disabled:opacity-50"
                        >
                            Queue sync
                        </button>
                    </details>
                </div>
            </div>
        </section>
        <section
            v-show="activeTab === 'audit'"
            class="mt-3 rounded-xl border bg-white p-4"
        >
            <h3 class="font-semibold">Recovery and identity audit history</h3>
            <p class="text-xs text-slate-500">
                Latest 100 entries per category. Refresh to update.
            </p>
            <input
                v-model="auditSearch"
                placeholder="Search RFQ, administrator or reason"
                class="my-2 w-full rounded border p-2"
            />
            <p v-if="!audits.length">No matching audit entries.</p>
            <details
                v-for="a in audits"
                :key="a.kind + '-' + a.id"
                class="mb-2 rounded border p-3 text-sm"
            >
                <summary>
                    {{ a.reference }} · {{ a.kind }} ·
                    {{ a.actor_name ?? 'Unknown actor' }} (#{{
                        a.actor_id ?? '—'
                    }}) · {{ a.created_at }}
                </summary>
                <p class="mt-2">{{ a.reason }}</p>
                <p>Before</p>
                <pre class="break-all whitespace-pre-wrap">{{
                    a.before_mapping ?? a.before_identity
                }}</pre>
                <p>After</p>
                <pre class="break-all whitespace-pre-wrap">{{
                    a.after_mapping ?? a.after_identity
                }}</pre>
            </details>
        </section>
        <section
            v-show="activeTab === 'logs'"
            class="mt-3 rounded-xl border border-slate-200 bg-white p-4 shadow-sm"
        >
            <h2 class="text-lg font-semibold">API activity history</h2>
            <p class="mt-1 text-xs text-slate-500">
                Latest 100 recorded requests. Refresh with Test connection.
            </p>
            <div class="mt-4 grid gap-3 sm:grid-cols-3">
                <div class="rounded-lg border p-3">
                    Recorded: {{ activity.length }}
                </div>
                <div class="rounded-lg border p-3 text-emerald-800">
                    Successful: {{ successful }}
                </div>
                <div class="rounded-lg border p-3 text-red-800">
                    Failed: {{ activity.length - successful }}
                </div>
            </div>
            <div class="mt-4 flex flex-wrap gap-3">
                <input
                    v-model="search"
                    aria-label="Search operation"
                    placeholder="Search operation"
                    class="rounded-md border border-slate-300 px-3 py-2 text-sm"
                />
                <select
                    v-model="outcome"
                    aria-label="Filter outcome"
                    class="rounded-md border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 [color-scheme:light]"
                >
                    <option class="bg-white text-slate-900" value="all">
                        All outcomes
                    </option>
                    <option class="bg-white text-slate-900" value="success">
                        Success
                    </option>
                    <option class="bg-white text-slate-900" value="empty">
                        Empty result
                    </option>
                    <option class="bg-white text-slate-900" value="error">
                        Error
                    </option>
                    <option
                        class="bg-white text-slate-900"
                        value="connection_error"
                    >
                        Connection error
                    </option>
                </select>
            </div>
            <div class="mt-3 max-h-[60vh] overflow-auto">
                <table class="w-full text-left text-sm">
                    <thead class="sticky top-0 bg-white">
                        <tr class="border-b text-slate-600">
                            <th class="p-2">Timestamp (server)</th>
                            <th class="p-2">Operation</th>
                            <th class="p-2">Outcome</th>
                            <th class="p-2">HTTP</th>
                            <th class="p-2">Duration</th>
                            <th class="p-2">Actor ID</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="row in filtered"
                            :key="row.id"
                            class="border-b border-slate-100"
                        >
                            <td class="p-2 whitespace-nowrap">
                                {{ row.created_at }}
                            </td>
                            <td class="p-2">{{ row.operation }}</td>
                            <td class="p-2">{{ row.outcome }}</td>
                            <td class="p-2">{{ row.http_status ?? '—' }}</td>
                            <td class="p-2">{{ row.duration_ms }} ms</td>
                            <td class="p-2">
                                {{ row.actor_id ?? 'System / CLI' }}
                            </td>
                        </tr>
                        <tr v-if="!filtered.length">
                            <td colspan="6" class="p-4 text-slate-500">
                                No matching activity.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>
    </AdminLayout>
</template>
