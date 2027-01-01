<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { onMounted, onUnmounted, ref } from 'vue';
import { ChevronRight, RefreshCw } from '@lucide/vue';
import Shell from './Shell.vue';
defineProps<{ modules: { key: string; label: string }[] }>();
const metrics = ref<Record<string, number>>({});
const error = ref('');
const loading = ref(false);
const cards = [
    ['orders', 'Vendor orders', 'orders'],
    ['accounts', 'Pending accounts', 'buyers'],
    ['quotations', 'Draft quotations', 'quotations'],
    ['tickets', 'Open support tickets', 'support'],
];
const attention = [
    ['overdue_rfqs', 'Overdue RFQs', 'rfqs'],
    ['failed', 'ERP failures', 'erp'],
    ['uncertain', 'ERP uncertain writes', 'erp'],
    ['support_delivery', 'Support delivery issues', 'deliveries'],
];
async function refresh() {
    if (loading.value) return;
    loading.value = true;
    error.value = '';
    try {
        const r = await fetch('/mobile-admin/summary', {
            headers: { Accept: 'application/json' },
            credentials: 'same-origin',
            cache: 'no-store',
        });
        if (!r.ok) throw Error();
        const d = await r.json();
        metrics.value = {
            ...d.counts,
            quotations: d.quotations,
            orders: d.orders,
            tickets: d.tickets,
        };
    } catch {
        metrics.value = {};
        error.value = 'Live data unavailable. Try refreshing.';
    } finally {
        loading.value = false;
    }
}
const workers = ref<any>(null);
const workerError = ref('');
let timer: ReturnType<typeof setInterval>;
let workerBusy = false;
let stopped = false;
async function refreshWorkers() {
    if (workerBusy || document.hidden || stopped) return;
    workerBusy = true;
    try {
        const r = await fetch('/admin/background-workers/status', {
            headers: { Accept: 'application/json' },
            credentials: 'same-origin',
            cache: 'no-store',
        });
        if (!r.ok || r.redirected) throw Error();
        workers.value = await r.json();
        workerError.value = '';
    } catch {
        workerError.value =
            'Live worker data unavailable; displayed results may be stale.';
    } finally {
        workerBusy = false;
    }
}
onMounted(() => {
    refresh();
    refreshWorkers();
    timer = setInterval(refreshWorkers, 5000);
    document.addEventListener('visibilitychange', refreshWorkers);
});
onUnmounted(() => {
    stopped = true;
    clearInterval(timer);
    document.removeEventListener('visibilitychange', refreshWorkers);
});
</script>
<template>
    <Head title="Overview" /><Shell :modules="modules"
        ><div class="space-y-7">
            <div class="flex items-center justify-between">
                <h1 class="text-3xl font-bold tracking-tight">Overview</h1>
                <button
                    type="button"
                    aria-label="Refresh metrics"
                    :disabled="loading"
                    @click="refresh"
                    class="flex min-h-11 min-w-11 items-center justify-center rounded-full bg-white text-blue-700 dark:bg-zinc-900 dark:text-blue-400"
                >
                    <RefreshCw
                        class="size-5"
                        :class="loading ? 'animate-spin' : ''"
                    />
                </button>
            </div>
            <p
                v-if="error"
                role="alert"
                class="text-sm text-red-700 dark:text-red-400"
            >
                {{ error }}
            </p>
            <section class="ios-group p-5">
                <Link href="/mobile-admin/modules/rfqs" class="block"
                    ><div
                        class="flex items-center justify-between text-sm text-zinc-500 dark:text-zinc-400"
                    >
                        Open sourcing requests<ChevronRight class="size-4" />
                    </div>
                    <div
                        class="mt-2 text-5xl font-semibold tracking-tight tabular-nums"
                    >
                        {{ metrics.rfqs ?? '—' }}
                    </div></Link
                >
                <div
                    class="mt-5 grid grid-cols-2 gap-x-5 gap-y-5 border-t border-black/10 pt-5 dark:border-white/10"
                >
                    <Link
                        v-for="c in cards"
                        :key="c[0]"
                        :href="'/mobile-admin/modules/' + c[2]"
                        class="min-h-14"
                        ><div class="text-2xl font-semibold tabular-nums">
                            {{ metrics[c[0]] ?? '—' }}
                        </div>
                        <div class="text-xs text-zinc-500 dark:text-zinc-400">
                            {{ c[1] }}
                        </div></Link
                    >
                </div>
            </section>
            <section>
                <h2 class="mb-3 text-xl font-semibold tracking-tight">
                    Needs attention
                </h2>
                <div class="ios-group">
                    <Link
                        v-for="c in attention"
                        :key="c[0]"
                        :href="'/mobile-admin/modules/' + c[2]"
                        class="ios-row"
                        ><span class="text-sm">{{ c[1] }}</span
                        ><span class="flex items-center gap-2"
                            ><span
                                class="tabular-nums"
                                :class="
                                    (metrics[c[0]] ?? 0) > 0
                                        ? 'text-amber-700 dark:text-amber-400'
                                        : 'text-zinc-500 dark:text-zinc-400'
                                "
                                >{{ metrics[c[0]] ?? '—' }}</span
                            ><ChevronRight class="size-4 text-zinc-400" /></span
                    ></Link>
                </div>
            </section>
            <section>
                <h2 class="mb-3 text-xl font-semibold tracking-tight">
                    Background workers
                </h2>
                <div class="ios-group space-y-4 p-4">
                    <p
                        v-if="workerError"
                        role="alert"
                        class="text-sm text-red-600"
                    >
                        {{ workerError }}
                    </p>
                    <p v-if="!workers" class="text-sm">
                        Waiting for worker data…
                    </p>
                    <template v-else
                        ><p class="text-xs text-zinc-500">
                            Last updated
                            {{ new Date(workers.as_of).toLocaleTimeString() }} ·
                            refreshes every 5 seconds
                        </p>
                        <div class="grid grid-cols-2 gap-3">
                            <div
                                v-for="s in ['running', 'completed', 'failed']"
                                :key="s"
                            >
                                <div class="text-2xl font-semibold">
                                    {{ workers.counts[s] ?? 0 }}
                                </div>
                                <div class="text-xs capitalize">{{ s }}</div>
                            </div>
                        </div>
                        <h3 class="font-semibold">MEDHORYN imports</h3>
                        <p v-if="!workers.imports.length" class="text-sm">
                            No imports recorded.
                        </p>
                        <div
                            v-for="i in workers.imports"
                            :key="i.id"
                            class="border-t border-zinc-200 pt-3 dark:border-zinc-700"
                        >
                            <div class="flex justify-between text-sm">
                                <span>Import #{{ i.id }}</span
                                ><span>{{ i.status }}</span>
                            </div>
                            <progress
                                class="w-full"
                                :value="i.processed"
                                :max="Math.max(1, i.total_rows)"
                            ></progress>
                            <p class="text-xs">
                                {{ i.processed }} / {{ i.total_rows }} rows ·
                                {{ i.accepted }} accepted ·
                                {{ i.rejected }} rejected
                            </p>
                            <p class="text-xs">
                                {{ i.requirements_added }} requirements ·
                                {{ i.requirements_unmatched }} unmatched ·
                                {{ i.requirements_invalid }} invalid ·
                                {{ i.requirements_duplicates }} duplicates
                            </p>
                        </div>
                        <h3 class="font-semibold">
                            Historical mailbox recovery
                        </h3>
                        <div
                            v-for="(
                                count, status
                            ) in workers.mail_scan_counts ?? {}"
                            :key="status"
                            class="flex justify-between text-sm"
                        >
                            <span>{{ status }}</span><span>{{ count }}</span>
                        </div>
                        <div
                            v-for="m in workers.mail_scan_progress ?? []"
                            :key="m.id"
                            class="border-t border-zinc-200 pt-3 dark:border-zinc-700"
                        >
                            <p class="text-sm">
                                Folder scan #{{ m.id }} ·
                                {{
                                    m.completed_at ? 'Scan complete' : 'Pending'
                                }}
                            </p>
                            <progress
                                v-if="m.snapshot_uid !== null"
                                class="w-full"
                                :value="m.last_uid"
                                :max="Math.max(1, m.snapshot_uid)"
                            ></progress>
                            <p class="text-xs">
                                UID checkpoint {{ m.last_uid }} /
                                {{ m.snapshot_uid ?? 'Unknown' }}
                            </p>
                        </div>
                        <h3 class="font-semibold">Deferred messages</h3>
                        <div
                            v-for="(
                                count, status
                            ) in workers.deferred_message_counts ?? {}"
                            :key="status"
                            class="flex justify-between text-sm"
                        >
                            <span>{{ status }}</span><span>{{ count }}</span>
                        </div>
                        <h3 class="font-semibold">MEDHORYN attachments</h3>
                        <div
                            v-if="workers.attachment_storage"
                            class="space-y-2 rounded-lg border border-zinc-200 p-3 dark:border-zinc-700"
                        >
                            <div class="flex justify-between text-sm">
                                <span>Registered source storage</span
                                ><span
                                    >{{
                                        (
                                            workers.attachment_storage
                                                .registered_bytes / 1048576
                                        ).toFixed(1)
                                    }}
                                    /
                                    {{
                                        (
                                            workers.attachment_storage
                                                .limit_bytes / 1048576
                                        ).toFixed(1)
                                    }}
                                    MiB</span
                                >
                            </div>
                            <progress
                                class="w-full"
                                :value="
                                    Math.min(
                                        workers.attachment_storage
                                            .registered_bytes,
                                        workers.attachment_storage.limit_bytes,
                                    )
                                "
                                :max="workers.attachment_storage.limit_bytes"
                                aria-label="Registered attachment storage usage"
                            />
                            <p class="text-xs">
                                {{
                                    workers.attachment_storage.registered_files
                                }}
                                registered files
                            </p>
                            <p
                                v-if="
                                    workers.attachment_storage
                                        .registered_bytes >=
                                    workers.attachment_storage.limit_bytes * 0.8
                                "
                                role="status"
                                class="text-sm text-amber-700 dark:text-amber-400"
                            >
                                Source storage budget at or above 80%. Review
                                capacity before further recovery.
                            </p>
                            <p class="text-xs text-zinc-500">
                                Excludes extracted text, temporary files and
                                unregistered files.
                            </p>
                        </div>
                        <div class="grid grid-cols-2 gap-3">
                            <div
                                v-for="s in [
                                    'queued',
                                    'extracted_review',
                                    'mapping_review',
                                    'extraction_failed',
                                ]"
                                :key="s"
                            >
                                <div class="text-xl font-semibold tabular-nums">
                                    {{ workers.attachment_counts?.[s] ?? 0 }}
                                </div>
                                <div class="text-xs">
                                    {{ s.replaceAll('_', ' ') }}
                                </div>
                            </div>
                        </div>
                        <p v-if="!workers.attachments?.length" class="text-sm">
                            No attachments recorded.
                        </p>
                        <div
                            v-for="a in workers.attachments ?? []"
                            :key="a.id"
                            class="border-t border-zinc-200 pt-3 dark:border-zinc-700"
                        >
                            <div class="flex justify-between gap-2 text-sm">
                                <span>Attachment #{{ a.id }}</span>
                                <span>{{ a.status }}</span>
                            </div>
                            <template v-if="a.status.startsWith('pdf_')">
                                <p class="text-xs">
                                    PDF pages:
                                    {{
                                        Math.max(0, (a.pdf_next_page ?? 1) - 1)
                                    }}
                                    / {{ a.pdf_page_count ?? 'Pending' }} ·
                                    {{ Math.ceil(a.bytes / 1024) }} KiB
                                </p>
                                <progress
                                    v-if="a.pdf_page_count > 0"
                                    class="w-full"
                                    :value="
                                        Math.min(
                                            a.pdf_page_count,
                                            Math.max(0, a.pdf_next_page - 1),
                                        )
                                    "
                                    :max="a.pdf_page_count"
                                    aria-label="PDF extraction progress"
                                />
                            </template>
                            <p v-else class="text-xs">
                                Next row checkpoint: {{ a.next_row }} ·
                                {{ Math.ceil(a.bytes / 1024) }} KiB
                            </p>
                            <p
                                v-if="a.attempts"
                                class="text-xs text-amber-700 dark:text-amber-400"
                            >
                                Attempts: {{ a.attempts }} ·
                                {{
                                    a.retry_at
                                        ? 'Retry ' + a.retry_at
                                        : 'No automatic retry'
                                }}
                            </p>
                        </div>
                        <h3 class="font-semibold">IC discovery outcomes</h3>
                        <div
                            v-for="(v, k) in workers.discovery_counts"
                            :key="k"
                            class="flex justify-between text-sm"
                        >
                            <span>{{ k }}</span><span>{{ v }}</span>
                        </div>
                        <h3 class="font-semibold">ERP RFQ synchronization</h3>
                        <div
                            v-for="e in workers.erp_runs"
                            :key="e.id"
                            class="border-t border-zinc-200 pt-3 dark:border-zinc-700"
                        >
                            <div class="flex justify-between text-sm">
                                <span>Sync #{{ e.id }}</span
                                ><span>{{ e.status }}</span>
                            </div>
                            <p class="text-xs">
                                {{ e.reason_code ?? '' }} ·
                                {{ e.finished_at ?? e.updated_at }}
                            </p>
                        </div>
                        <h3 class="font-semibold">Recent worker executions</h3>
                        <p v-if="!workers.runs.length" class="text-sm">
                            No executions recorded.
                        </p>
                        <div
                            v-for="w in workers.runs"
                            :key="w.id"
                            class="border-t border-zinc-200 pt-3 dark:border-zinc-700"
                        >
                            <div class="flex justify-between gap-2 text-sm">
                                <span>{{ w.worker }}</span
                                ><span>{{
                                    w.heartbeat_stale
                                        ? 'Stale heartbeat'
                                        : w.status
                                }}</span>
                            </div>
                            <p class="text-xs">
                                {{ w.processed }} processed ·
                                {{ w.finished_at ?? w.started_at }}
                            </p>
                            <p
                                v-for="(v, k) in w.result"
                                :key="k"
                                class="text-xs"
                            >
                                {{ k }}: {{ v }}
                            </p>
                            <p
                                v-if="w.failure_code"
                                class="text-xs text-red-600"
                            >
                                {{ w.failure_code }}
                            </p>
                        </div></template
                    >
                </div>
            </section>
        </div></Shell
    >
</template>
