<script setup lang="ts">
import { Head, Link, router, useForm, usePage, usePoll } from '@inertiajs/vue3';
import { computed, onUnmounted, ref } from 'vue';
import AdminLayout from '@/layouts/AdminLayout.vue';

type Search = {
    id: number;
    keyword: string;
    manufacturer: string | null;
    category: string | null;
    is_active: boolean;
    next_page: number;
    queued_total: number;
};

const props = defineProps<{
    credential_usage: {slot:number; configured:boolean; used:number}[];
    backlog_status: string;
    enriched_pending: number;
    automation: { master_enabled: boolean; enabled: boolean; batch_size: number; ca_reserve: number; ca_used: number; ca_limit: number; ca_waiting: number; publish_waiting: number; approved_today: number; permissions: boolean };
    searches: Search[];
    logs: Array<{
        id: number;
        trigger: string;
        label: string;
        page: number;
        found: number;
        queued: number;
        part_numbers: string[] | null;
        error: string | null;
        created_at: string;
    }>;
    usage: { used: number; limit: number };
    pending: number;
    has_key: boolean;
    run_at: string;
}>();

// Also picks up what the scheduled run is doing.
usePoll(5000, { only: ['logs', 'usage', 'pending', 'searches', 'automation', 'credential_usage', 'backlog_status', 'enriched_pending'] });

const page = usePage();
const error = computed(() => (page.props.errors as Record<string, string>).harvest);

const automationForm = useForm({ enabled: props.automation.enabled, batch_size: props.automation.batch_size, ca_reserve: props.automation.ca_reserve });
const saveAutomation = () => automationForm.post('/admin/harvest/automation', { preserveScroll: true });
const backlog = useForm({action:'start'});
const controlBacklog = (action:string) => { backlog.action=action; backlog.post('/admin/harvest/backlog',{preserveScroll:true}); };
const form = useForm({ keyword: '', manufacturer: '', category: '' });
const add = () => form.post('/admin/harvest', { preserveScroll: true, onSuccess: () => form.reset() });

const calls = ref(10);
const running = ref(false);
const done = ref(0);
let timer: ReturnType<typeof setTimeout> | undefined;

const stop = () => {
    running.value = false;
    clearTimeout(timer);
};

const step = (searchId: number | null, total: number) => {
    router.post('/admin/harvest/run', searchId ? { search_id: searchId } : {}, {
        preserveScroll: true,
        preserveState: true,
        onSuccess: () => {
            done.value++;
            // Once this search has no pages left, carry on with the next keyword.
            const finished = searchId && props.searches.find((s) => s.id === searchId)?.next_page === 1;

            if (running.value && done.value < total) {
                timer = setTimeout(() => step(finished ? null : searchId, total), 300);
            } else {
                stop();
            }
        },
        onError: stop,
        onCancel: stop,
    });
};

const start = (searchId: number | null = null) => {
    done.value = 0;
    running.value = true;
    step(searchId, Math.max(1, calls.value));
};

onUnmounted(stop);

const toggle = (search: Search) =>
    router.patch(`/admin/harvest/${search.id}`, { is_active: !search.is_active }, { preserveScroll: true });

const remove = (search: Search) => {
    if (window.confirm(`Delete the search "${search.keyword}"?`)) {
        router.delete(`/admin/harvest/${search.id}`, { preserveScroll: true });
    }
};
</script>

<template>
    <Head title="Data Collection — Chipaxia Admin" />
    <AdminLayout>
        <template #title>Data Collection</template>

        <div class="space-y-6">
            <p v-if="!has_key" class="rounded-lg border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900">
                No API key yet. Add MOUSER_API_KEY to .env to start collecting.
            </p>

            <div class="flex flex-wrap items-center gap-4 rounded-xl border border-slate-200 bg-white p-5 text-sm shadow-sm">
                <p>Calls today: <strong>{{ usage.used }} / {{ usage.limit }}</strong></p>
                <p>Waiting for review: <Link href="/admin/candidates" class="font-bold underline">{{ pending }}</Link></p>
                <p class="text-slate-500">Daily run at {{ run_at }}</p>
                <div class="ml-auto flex items-center gap-2">
                    <span v-if="running" class="text-xs text-emerald-700">Running… {{ done }} of {{ calls }} calls</span>
                    <label class="text-xs text-slate-600">Calls <input v-model.number="calls" type="number" min="1" :max="usage.limit" class="ml-1 w-20 rounded-md border border-slate-300 px-2 py-1.5" :disabled="running" /></label>
                    <button v-if="!running" type="button" class="rounded-md bg-[#0b1220] px-3.5 py-2 text-xs font-semibold text-amber-400 disabled:opacity-40" :disabled="!has_key" @click="start()">Run now</button>
                    <button v-else type="button" class="rounded-md bg-red-600 px-3.5 py-2 text-xs font-semibold text-white" @click="stop">Stop</button>
                </div>
                <p v-if="error" class="w-full text-xs text-red-600">{{ error }}</p>
            </div>

            <section class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                <h2 class="font-semibold">Harvest automation</h2>
                <p class="mt-2 text-sm">Server switch: {{ automation.master_enabled ? 'Enabled' : 'Disabled' }} · Publication permissions: {{ automation.permissions ? 'Configured' : 'Missing' }}</p>
                <p class="mt-2 text-sm">CA calls: {{ automation.ca_used }} / {{ automation.ca_limit }} · CA cooldown: {{ automation.ca_waiting }} · Publication cooldown: {{ automation.publish_waiting }} · Approved candidates updated today: {{ automation.approved_today }}</p>
                <p class="mt-2 text-sm">Backlog: {{ backlog_status }} · Enriched pending: {{ enriched_pending }} / {{ pending }} · Without CA specs: {{ pending - enriched_pending }}</p>
                <div class="mt-3 flex flex-wrap gap-3 text-sm">
                    <span v-for="key in credential_usage" :key="key.slot" class="rounded border p-2">Key {{ key.slot }}: {{ key.configured ? key.used + ' calls' : 'Not configured' }}</span>
                </div>
                <div class="mt-3 flex gap-2">
                    <button class="rounded bg-amber-500 px-3 py-2 text-sm" :disabled="backlog.processing" @click="controlBacklog('start')">Process / resume backlog</button>
                    <button class="rounded border px-3 py-2 text-sm" :disabled="backlog.processing" @click="controlBacklog('pause')">Pause backlog</button>
                </div>
                <form class="mt-4 flex flex-wrap items-center gap-4 text-sm" @submit.prevent="saveAutomation">
                    <label><input v-model="automationForm.enabled" type="checkbox" /> Enable scheduled processing</label>
                    <label>Batch size <input v-model.number="automationForm.batch_size" type="number" min="1" max="100" class="w-20 rounded border px-2 py-1" /></label>
                    <label>CA reserve <input v-model.number="automationForm.ca_reserve" type="number" min="0" :max="automation.ca_limit" class="w-24 rounded border px-2 py-1" /></label>
                    <button type="submit" :disabled="automationForm.processing" class="rounded bg-amber-500 px-4 py-2 font-semibold">Save settings</button>
                    <p v-for="(message, field) in automationForm.errors" :key="field" class="text-red-600">{{ message }}</p>
                </form>
                <p class="mt-3 text-xs text-slate-500">Runs hourly at minute 15 when both switches are enabled. Disabling prevents new scheduled batches; an active operation may finish. Refresh this page for current automation statistics.</p>
            </section>

            <form class="flex flex-wrap items-start gap-2 rounded-xl border border-slate-200 bg-white p-5 shadow-sm" @submit.prevent="add">
                <input v-model="form.keyword" placeholder="Part number or description" class="min-w-56 flex-1 rounded-md border border-slate-300 px-3 py-2 text-sm" />
                <input v-model="form.manufacturer" placeholder="Only this maker (optional)" class="rounded-md border border-slate-300 px-3 py-2 text-sm" />
                <input v-model="form.category" placeholder="Category (optional)" class="rounded-md border border-slate-300 px-3 py-2 text-sm" />
                <button type="submit" class="rounded-md bg-amber-500 px-4 py-2 text-sm font-semibold text-slate-950" :disabled="form.processing">Add search</button>
                <p v-if="form.errors.keyword" class="w-full text-xs text-red-600">{{ form.errors.keyword }}</p>
            </form>

            <div class="max-h-96 overflow-auto rounded-xl border border-slate-200 bg-white shadow-sm">
                <table class="w-full text-left text-sm">
                    <thead class="sticky top-0 border-b border-slate-200 bg-slate-50 text-[11px] font-semibold text-slate-600 uppercase">
                        <tr>
                            <th class="px-5 py-3">Search</th>
                            <th class="px-5 py-3">Manufacturer</th>
                            <th class="px-5 py-3">Category</th>
                            <th class="px-5 py-3 text-right">Next page</th>
                            <th class="px-5 py-3 text-right">Queued</th>
                            <th class="px-5 py-3 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-200">
                        <tr v-for="search in searches" :key="search.id" :class="search.is_active ? '' : 'opacity-50'">
                            <td class="px-5 py-2.5 font-mono font-semibold">{{ search.keyword }}</td>
                            <td class="px-5 py-2.5">{{ search.manufacturer ?? 'Any' }}</td>
                            <td class="px-5 py-2.5">{{ search.category ?? 'Any' }}</td>
                            <td class="px-5 py-2.5 text-right tabular-nums">{{ search.next_page }}</td>
                            <td class="px-5 py-2.5 text-right tabular-nums">{{ search.queued_total }}</td>
                            <td class="px-5 py-2.5 text-right text-xs font-semibold whitespace-nowrap">
                                <button type="button" class="mr-3 text-emerald-700 hover:underline disabled:opacity-40" :disabled="running || !has_key" @click="start(search.id)">Run</button>
                                <button type="button" class="mr-3 hover:underline" @click="toggle(search)">{{ search.is_active ? 'Pause' : 'Resume' }}</button>
                                <button type="button" class="text-red-600 hover:underline" @click="remove(search)">Delete</button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                <h2 class="text-sm font-semibold">Live activity</h2>
                <ul class="mt-3 divide-y divide-slate-100 text-xs">
                    <li v-for="log in logs" :key="log.id" class="py-2">
                        <p>
                            <span class="text-slate-500">{{ new Date(log.created_at).toLocaleString() }} · {{ log.trigger }}</span>
                            <strong class="ml-2">{{ log.label }}</strong> page {{ log.page }}:
                            <span v-if="log.error" class="text-red-600">{{ log.error }}</span>
                            <span v-else>{{ log.found }} found, {{ log.queued }} new</span>
                        </p>
                        <p v-if="log.part_numbers?.length" class="mt-0.5 font-mono break-all text-slate-600">{{ log.part_numbers.join(', ') }}</p>
                    </li>
                    <li v-if="!logs.length" class="py-4 text-center text-slate-500">No activity yet.</li>
                </ul>
            </div>
        </div>
    </AdminLayout>
</template>
