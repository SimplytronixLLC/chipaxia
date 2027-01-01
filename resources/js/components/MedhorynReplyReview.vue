<script setup lang="ts">
import { ref } from 'vue';
type Review = {
    id: number;
    email: string;
    intent: string;
    occurred_at: string;
    contact_status: string;
    evidence_excerpt: string | null;
};
const rows = ref<Review[]>([]);
const decisions = ref<Record<number, string>>({});
const busy = ref(false);
const loaded = ref(false);
const message = ref('');
const page = ref(1);
const lastPage = ref(1);
const endpoint = '/admin/medhoryn/replies/review';
const options = [
    'dismiss',
    'unsubscribe',
    'genuine_reply',
    'confirmed_rfq',
    'hard_bounce',
    'confirmed_departure',
];
async function load(target = 1) {
    busy.value = true;
    try {
        const response = await fetch(endpoint + '?page=' + target, {
            credentials: 'same-origin',
            headers: { Accept: 'application/json' },
            cache: 'no-store',
        });
        if (!response.ok || response.redirected) throw Error();
        const result = await response.json();
        rows.value = result.data;
        page.value = result.current_page;
        lastPage.value = result.last_page;
        decisions.value = {};
        loaded.value = true;
    } catch {
        message.value = 'Unable to load reply reviews.';
    } finally {
        busy.value = false;
    }
}
async function decide(row: Review) {
    const decision = decisions.value[row.id];
    if (
        busy.value ||
        !decision ||
        !window.confirm(
            'Confirm independently verified evidence: ' + decision + '?',
        )
    )
        return;
    busy.value = true;
    try {
        const token = document.cookie
            .split('; ')
            .find((item) => item.startsWith('XSRF-TOKEN='))
            ?.slice(11);
        const response = await fetch(endpoint + '/' + row.id, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-XSRF-TOKEN': decodeURIComponent(token ?? ''),
            },
            body: JSON.stringify({ decision }),
        });
        if (!response.ok || response.redirected) throw Error();
        message.value = 'Decision recorded.';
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
        <h2 class="font-semibold">Reply intelligence review</h2>
        <p class="mt-2 text-sm text-slate-600">
            Verify original correspondence independently before confirming
            evidence. Classifications are suggestions, not verified facts.
        </p>
        <button
            type="button"
            class="mt-3 rounded border px-3 py-2"
            :disabled="busy"
            @click="load(1)"
        >
            Load reply reviews
        </button>
        <p role="status" class="mt-2 text-sm">{{ message }}</p>
        <div v-if="loaded" class="mt-3 space-y-3">
            <div
                v-for="row in rows"
                :key="row.id"
                class="space-y-2 border-t pt-3"
            >
                <p class="font-medium break-all">{{ row.email }}</p>
                <p class="text-sm">
                    {{ row.intent.replaceAll('_', ' ') }} ·
                    {{ row.contact_status }} · {{ row.occurred_at }}
                </p>
                <details
                    v-if="row.evidence_excerpt"
                    class="rounded border p-2 text-sm"
                >
                    <summary>Stored correspondence excerpt</summary>
                    <p class="mt-2 break-words whitespace-pre-wrap">
                        {{ row.evidence_excerpt }}
                    </p>
                </details>
                <p v-else class="text-xs">
                    No stored excerpt. Verify in original mailbox.
                </p>
                <div class="flex flex-wrap gap-2">
                    <select
                        v-model="decisions[row.id]"
                        :disabled="busy"
                        :aria-label="'Decision for review ' + row.id"
                        class="rounded border p-2"
                    >
                        <option disabled value="">
                            Select verified decision
                        </option>
                        <option
                            v-for="option in options"
                            :key="option"
                            :value="option"
                        >
                            {{ option.replaceAll('_', ' ') }}
                        </option>
                    </select>
                    <button
                        type="button"
                        class="rounded bg-amber-500 px-3 py-2"
                        :disabled="busy || !decisions[row.id]"
                        @click="decide(row)"
                    >
                        Confirm
                    </button>
                </div>
            </div>
            <p v-if="!rows.length">No pending reply reviews.</p>
            <div class="flex gap-3">
                <button
                    type="button"
                    :disabled="busy || page <= 1"
                    @click="load(page - 1)"
                >
                    Previous</button
                ><span>Page {{ page }} / {{ lastPage }}</span
                ><button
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
