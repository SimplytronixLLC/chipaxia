<script setup lang="ts">
import { ref } from 'vue';
type Row = {
    id: number;
    part_number: string;
    manufacturer: string | null;
    quantity: number | null;
    quoted_price_usd: string | null;
    contact_id: number;
    attachment_id: number;
    catalogue_match_status: string;
};
const rows = ref<Row[]>([]);
const selected = ref<number[]>([]);
const page = ref(1);
const lastPage = ref(1);
const busy = ref(false);
const message = ref('');
const loaded = ref(false);
const editing = ref<Row | null>(null);
const reason = ref('');
function edit(row: Row) {
    editing.value = { ...row };
    reason.value = '';
}
async function saveCorrection() {
    if (!editing.value || !reason.value.trim() || busy.value) return;
    busy.value = true;
    try {
        const token = document.cookie
            .split('; ')
            .find((item) => item.startsWith('XSRF-TOKEN='))
            ?.slice(11);
        const row = editing.value;
        const response = await fetch(endpoint + '/' + row.id, {
            method: 'PATCH',
            credentials: 'same-origin',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-XSRF-TOKEN': decodeURIComponent(token ?? ''),
            },
            body: JSON.stringify({
                part_number: row.part_number,
                manufacturer: row.manufacturer || null,
                quantity:
                    row.quantity === null || String(row.quantity) === ''
                        ? null
                        : row.quantity,
                quoted_price_usd: row.quoted_price_usd || null,
                reason: reason.value,
            }),
        });
        if (!response.ok || response.redirected)
            throw new Error('Correction rejected.');
        editing.value = null;
        message.value = 'Correction saved and catalogue match refreshed.';
        await load(page.value);
    } catch {
        message.value =
            'Correction failed. Check values and reload before retrying.';
    } finally {
        busy.value = false;
    }
}
const endpoint = '/admin/medhoryn/requirements/review';
async function load(target = 1) {
    busy.value = true;
    try {
        const response = await fetch(endpoint + '?page=' + target, {
            headers: { Accept: 'application/json' },
            credentials: 'same-origin',
        });
        if (!response.ok || response.redirected)
            throw new Error('Review unavailable.');
        const result = await response.json();
        rows.value = result.data;
        page.value = result.current_page;
        lastPage.value = result.last_page;
        selected.value = [];
        loaded.value = true;
    } catch {
        message.value =
            'Unable to load review records. Check MEDHORYN activation.';
    } finally {
        busy.value = false;
    }
}
async function decide(decision: 'approve' | 'reject') {
    if (
        busy.value ||
        !selected.value.length ||
        !window.confirm(
            decision + ' ' + selected.value.length + ' historical records?',
        )
    )
        return;
    busy.value = true;
    try {
        const token = document.cookie
            .split('; ')
            .find((item) => item.startsWith('XSRF-TOKEN='))
            ?.slice(11);
        const response = await fetch(endpoint, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-XSRF-TOKEN': decodeURIComponent(token ?? ''),
            },
            body: JSON.stringify({ ids: selected.value, decision }),
        });
        if (!response.ok || response.redirected)
            throw new Error('Review failed.');
        const result = await response.json();
        message.value =
            result.completed.length +
            ' completed; ' +
            result.failed.length +
            ' failed.';
        await load(1);
    } catch {
        message.value =
            'Decision failed or interrupted. Reload before retrying.';
    } finally {
        busy.value = false;
    }
}
</script>
<template>
    <section
        class="mt-6 rounded-xl border border-slate-200 bg-white p-5 shadow-sm"
    >
        <h2 class="font-semibold">Historical requirements review</h2>
        <p class="mt-2 text-sm text-slate-600">
            Confirm historical evidence only. Approval does not create a live
            RFQ.
        </p>
        <button
            type="button"
            class="mt-3 rounded border px-3 py-2"
            :disabled="busy"
            @click="load(1)"
        >
            Load pending records
        </button>
        <p role="status" class="mt-2 text-sm">{{ message }}</p>
        <div v-if="loaded" class="mt-3 space-y-3">
            <div class="flex flex-wrap gap-2">
                <button
                    type="button"
                    class="rounded border px-3 py-2"
                    :disabled="busy"
                    @click="selected = rows.map((r) => r.id)"
                >
                    Select page
                </button>
                <button
                    type="button"
                    class="rounded bg-amber-500 px-3 py-2"
                    :disabled="busy || !selected.length"
                    @click="decide('approve')"
                >
                    Approve {{ selected.length }}
                </button>
                <button
                    type="button"
                    class="rounded border px-3 py-2"
                    :disabled="busy || !selected.length"
                    @click="decide('reject')"
                >
                    Reject
                </button>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead>
                        <tr>
                            <th>Select</th>
                            <th>Part</th>
                            <th>Manufacturer</th>
                            <th>Qty</th>
                            <th>USD/unit</th>
                            <th>Source</th>
                            <th>Match</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="row in rows" :key="row.id" class="border-t">
                            <td class="p-2">
                                <input
                                    v-model="selected"
                                    type="checkbox"
                                    :value="row.id"
                                    :disabled="busy"
                                    :aria-label="'Select requirement ' + row.id"
                                />
                            </td>
                            <td>{{ row.part_number }}</td>
                            <td>{{ row.manufacturer ?? 'Unknown' }}</td>
                            <td>{{ row.quantity ?? '—' }}</td>
                            <td>{{ row.quoted_price_usd ?? '—' }}</td>
                            <td>
                                Contact {{ row.contact_id }} /
                                <a
                                    class="underline"
                                    :href="
                                        '/admin/medhoryn/attachments/' +
                                        row.attachment_id +
                                        '/source'
                                    "
                                    >Download source {{ row.attachment_id }}</a
                                >
                            </td>
                            <td>{{ row.catalogue_match_status }}</td>
                            <td>
                                <button
                                    type="button"
                                    class="underline"
                                    :disabled="busy"
                                    @click="edit(row)"
                                >
                                    Correct
                                </button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <form
                v-if="editing"
                class="grid gap-3 rounded border p-4 sm:grid-cols-2"
                @submit.prevent="saveCorrection"
            >
                <label
                    >Part number<input
                        v-model="editing.part_number"
                        required
                        maxlength="120"
                        class="block w-full rounded border p-2"
                /></label>
                <label
                    >Manufacturer<input
                        v-model="editing.manufacturer"
                        maxlength="120"
                        class="block w-full rounded border p-2"
                /></label>
                <label
                    >Quantity<input
                        v-model.number="editing.quantity"
                        type="number"
                        min="1"
                        max="9999999999"
                        step="1"
                        class="block w-full rounded border p-2"
                /></label>
                <label
                    >Quoted USD/unit<input
                        v-model="editing.quoted_price_usd"
                        inputmode="decimal"
                        class="block w-full rounded border p-2"
                /></label>
                <label class="sm:col-span-2"
                    >Correction reason<textarea
                        v-model="reason"
                        required
                        maxlength="500"
                        class="block w-full rounded border p-2"
                    />
                </label>
                <div class="flex gap-3 sm:col-span-2">
                    <button
                        class="rounded bg-amber-500 px-3 py-2"
                        :disabled="busy || !reason.trim()"
                    >
                        Save correction</button
                    ><button
                        type="button"
                        :disabled="busy"
                        @click="editing = null"
                    >
                        Cancel
                    </button>
                </div>
            </form>
            <p v-if="!rows.length">No pending records on this page.</p>
            <div class="flex items-center gap-3">
                <button
                    type="button"
                    :disabled="busy || page <= 1"
                    @click="load(page - 1)"
                >
                    Previous
                </button>
                <span>Page {{ page }} / {{ lastPage }}</span>
                <button
                    type="button"
                    :disabled="busy || page >= lastPage"
                    @click="load(page + 1)"
                >
                    Next
                </button>
            </div>
        </div>
    </section>
</template>
