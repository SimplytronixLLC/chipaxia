<script setup lang="ts">
import MedhorynCommercial from "@/components/MedhorynCommercial.vue";
import MedhorynRfqReview from '@/components/MedhorynRfqReview.vue';
import MedhorynOperations from '@/components/MedhorynOperations.vue';
import { ref, watch, onMounted, onUnmounted } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import MedhorynReplyReview from '@/components/MedhorynReplyReview.vue';
import MedhorynRequirementReview from '@/components/MedhorynRequirementReview.vue';
import AdminLayout from '@/layouts/AdminLayout.vue';
defineProps<{
    operations: Record<string, unknown>;
    stats: {
        contacts: number;
        unverified: number;
        suppressed: number;
        imports: number;
    };
    imports: {
        id: number;
        status: string;
        processed: number;
        accepted: number;
        rejected: number;
        created_at: string;
    }[];
    batchSize: number;
}>();
let poll: ReturnType<typeof setInterval> | undefined;
let refreshing = false;
onMounted(() => { poll = setInterval(() => {
    if (document.hidden || busy.value || refreshing) return;
    refreshing = true;
    router.reload({ only: ['stats', 'imports', 'operations'], onFinish: () => { refreshing = false; } });
}, 15000); });
onUnmounted(() => { if (poll) clearInterval(poll); });
const file = ref<File | null>(null);
const headerRow = ref(1);
const busy = ref(false);
const error = ref('');
const preview = ref<{
    headers: unknown[];
    sample: unknown[][];
    total_rows: number;
    contact_mapping: Record<string, number>;
    requirement_mapping: Record<string, number>;
} | null>(null);
const fields = [
    'email',
    'name',
    'company',
    'part_number',
    'manufacturer',
    'quantity',
    'requirement_date',
    'target_price_usd',
    'quoted_price_usd',
    'currency',
    'historical_status',
    'remarks',
    'source_reference',
];
const mapping = ref<Record<string, number | null>>({});
const authorized = ref(false);
const success = ref('');
watch(headerRow, () => {
    preview.value = null;
    authorized.value = false;
});
async function confirmImport() {
    if (
        !file.value ||
        !preview.value ||
        busy.value ||
        !authorized.value ||
        mapping.value.email == null
    )
        return;
    busy.value = true;
    error.value = '';
    success.value = '';
    try {
        const data = new FormData();
        data.append('file', file.value);
        data.append('header_row', String(headerRow.value));
        data.append('authorized', '1');
        for (const [field, index] of Object.entries(mapping.value)) {
            if (index !== null)
                data.append('mapping[' + field + ']', String(index));
        }
        const token = document.cookie
            .split('; ')
            .find((item) => item.startsWith('XSRF-TOKEN='))
            ?.slice(11);
        const response = await fetch('/admin/medhoryn/import/confirm', {
            method: 'POST',
            body: data,
            credentials: 'same-origin',
            headers: {
                Accept: 'application/json',
                'X-XSRF-TOKEN': decodeURIComponent(token ?? ''),
            },
        });
        if (!response.ok || response.redirected)
            throw new Error(
                'Import not registered. Check mapping, authorization and activation.',
            );
        const result = await response.json();
        success.value =
            'Import #' +
            result.id +
            ' registered. Monitor progress in the Admin PWA.';
        preview.value = null;
        authorized.value = false;
        file.value = null;
        router.reload({ only: ['stats', 'imports'] });
    } catch (e) {
        error.value = e instanceof Error ? e.message : 'Import failed.';
    } finally {
        busy.value = false;
    }
}
function selectFile(selected: File | null) {
    if (busy.value) return;
    error.value = '';
    file.value = null;
    if (selected && !/\.(xlsx|xls|csv)$/i.test(selected.name)) {
        error.value = 'Choose an XLSX, XLS or CSV file. ZIP import is not available yet.';
    } else {
        file.value = selected;
    }
    preview.value = null;
    authorized.value = false;
    success.value = '';
}
function chooseFile(event: Event) {
    selectFile((event.target as HTMLInputElement).files?.[0] ?? null);
}
function dropFile(event: DragEvent) {
    selectFile(event.dataTransfer?.files[0] ?? null);
}
async function inspectFile() {
    if (!file.value || busy.value) return;
    busy.value = true;
    error.value = '';
    preview.value = null;
    try {
        const data = new FormData();
        data.append('file', file.value);
        data.append('header_row', String(headerRow.value));
        const token = document.cookie
            .split('; ')
            .find((item) => item.startsWith('XSRF-TOKEN='))
            ?.slice(11);
        const response = await fetch('/admin/medhoryn/import/preview', {
            method: 'POST',
            body: data,
            credentials: 'same-origin',
            headers: {
                Accept: 'application/json',
                'X-XSRF-TOKEN': decodeURIComponent(token ?? ''),
            },
        });
        if (!response.ok)
            throw new Error(
                'Preview failed. Check file format, size and header row.',
            );
        preview.value = await response.json();
        mapping.value = {
            ...preview.value!.contact_mapping,
            ...preview.value!.requirement_mapping,
        };
        authorized.value = false;
    } catch (e) {
        error.value = e instanceof Error ? e.message : 'Preview failed.';
    } finally {
        busy.value = false;
    }
}
</script>
<template>
    <Head title="MEDHORYN ÃƒÂ¢Ã¢â€šÂ¬Ã¢â‚¬Â Chipaxia" />
    <AdminLayout>
        <template #title>MEDHORYN Intelligence</template>
        <section
            class="mb-5 rounded-xl border border-slate-200 bg-white p-5 shadow-sm"
        >
            <p
                class="text-xs font-semibold tracking-widest text-amber-700 uppercase"
            >
                MEDHORYN
            </p>
            <h2 class="mt-2 text-xl font-semibold">
                Intelligence. Engineered to Evolve.
            </h2>
            <p class="mt-2 text-sm text-slate-600">
                Foundation &amp; Memory Ãƒâ€šÃ‚Â· Historical sync and outreach disabled.
            </p>
        </section>
        <p class="text-sm">Worker: {{ operations.worker ?? 'Not run' }}</p>
        <MedhorynOperations :data="operations" />
        <MedhorynRfqReview />
        <MedhorynCommercial />
        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <div
                v-for="metric in [
                    { label: 'Total contacts', value: stats.contacts },
                    { label: 'Unverified', value: stats.unverified },
                    { label: 'Suppressed', value: stats.suppressed },
                    { label: 'Import runs', value: stats.imports },
                ]"
                :key="metric.label"
                class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm"
            >
                <p class="text-xs font-semibold text-slate-500 uppercase">
                    {{ metric.label }}
                </p>
                <p class="mt-2 text-3xl font-semibold tabular-nums">
                    {{ metric.value.toLocaleString() }}
                </p>
            </div>
        </div>
        <section
            class="mt-6 rounded-xl border border-slate-200 bg-white p-5 shadow-sm"
        >
            <h2 class="font-semibold">
                Contact and historical requirement preview
            </h2>
            <form
                class="mt-3 flex flex-wrap items-end gap-3"
                @submit.prevent="inspectFile"
            >
                <div
                    class="w-full rounded-xl border-2 border-dashed border-slate-300 bg-slate-50 p-6 text-center"
                    @dragover.prevent
                    @drop.prevent="dropFile"
                >
                    <p class="font-semibold">Drop a spreadsheet here</p>
                    <p class="mt-1 text-sm text-slate-600">
                        XLSX, XLS or CSV Ãƒâ€šÃ‚Â· One file at a time
                    </p>
                    <label
                        class="mt-3 inline-block cursor-pointer rounded bg-slate-800 px-4 py-2 text-sm font-semibold text-white focus-within:ring-2 focus-within:ring-amber-500"
                    >
                        Browse files
                        <input
                            class="sr-only"
                            type="file"
                            accept=".xls,.xlsx,.csv"
                            :disabled="busy"
                            @change="chooseFile"
                        />
                    </label>
                    <p v-if="file" class="mt-3 break-all text-sm">
                        {{ file.name }}
                    </p>
                </div>
                <label class="text-sm"
                    >Header row<input
                        v-model.number="headerRow"
                        class="mt-1 block w-24 rounded border p-2"
                        type="number"
                        min="1"
                        max="20"
                        required
                        :disabled="busy"
                /></label>
                <button
                    class="rounded bg-amber-500 px-4 py-2 text-sm font-semibold disabled:opacity-50"
                    :disabled="!file || busy"
                >
                    {{ busy ? 'ReadingÃƒÂ¢Ã¢â€šÂ¬Ã‚Â¦' : 'Preview' }}
                </button>
            </form>
            <p v-if="error" role="alert" class="mt-3 text-sm text-red-700">
                {{ error }}
            </p>
            <p v-if="success" role="status" class="mt-3 text-sm text-green-700">
                {{ success }}
            </p>
            <div v-if="preview" class="mt-4 space-y-3">
                <p class="text-sm">
                    {{ preview.total_rows }} data rows. Preview only; nothing
                    imported.
                </p>
                <div class="grid gap-3 sm:grid-cols-2">
                    <label v-for="field in fields" :key="field" class="text-sm"
                        >{{ field.replaceAll('_', ' ') }}
                        {{ field === 'email' ? '(required)' : '' }}
                        <select
                            v-model="mapping[field]"
                            :disabled="busy"
                            class="mt-1 block w-full rounded border p-2"
                        >
                            <option :value="null">Do not import</option>
                            <option
                                v-for="(header, index) in preview.headers"
                                :key="index"
                                :value="index"
                            >
                                {{ index + 1 }} ÃƒÂ¢Ã¢â€šÂ¬Ã¢â‚¬Â {{ header }}
                            </option>
                        </select>
                    </label>
                </div>
                <label class="flex gap-2 text-sm"
                    ><input
                        type="checkbox"
                        v-model="authorized"
                        :disabled="busy"
                    />I confirm that I am authorized to import these contacts
                    and historical requirements.</label
                >
                <button
                    type="button"
                    @click="confirmImport"
                    :disabled="busy || !authorized || mapping.email == null"
                    class="rounded bg-amber-500 px-4 py-2 text-sm font-semibold disabled:opacity-50"
                >
                    Confirm import
                </button>
                <div class="overflow-x-auto">
                    <table class="text-left text-xs">
                        <thead>
                            <tr>
                                <th
                                    v-for="(header, i) in preview.headers"
                                    :key="i"
                                    class="border p-2"
                                >
                                    {{ header }}
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="(record, i) in preview.sample" :key="i">
                                <td
                                    v-for="(cell, j) in record"
                                    :key="j"
                                    class="border p-2"
                                >
                                    {{ cell }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </section>
        <section
            class="mt-6 rounded-xl border border-slate-200 bg-white p-5 shadow-sm"
        >
            <h2 class="font-semibold">Recent contact imports</h2>
            <div class="mt-3 overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead>
                        <tr class="border-b">
                            <th class="p-2">Run</th>
                            <th class="p-2">Status</th>
                            <th class="p-2">Processed</th>
                            <th class="p-2">Added</th>
                            <th class="p-2">Rejected</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="item in imports"
                            :key="item.id"
                            class="border-b"
                        >
                            <td class="p-2">{{ item.id }}</td>
                            <td class="p-2">{{ item.status }}</td>
                            <td class="p-2">{{ item.processed }}</td>
                            <td class="p-2">{{ item.accepted }}</td>
                            <td class="p-2">{{ item.rejected }}</td>
                        </tr>
                        <tr v-if="!imports.length">
                            <td colspan="5" class="p-4 text-slate-500">
                                No imports recorded.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>
        <section
            class="mt-6 rounded-xl border border-slate-200 bg-white p-5 shadow-sm"
        >
            <h2 class="font-semibold">System readiness</h2>
            <p class="mt-2 text-sm">
                Configured contact batch size: {{ batchSize }}
            </p>
            <p class="text-sm text-slate-600">
                Hosting limits awaiting verification. No mailbox connections or
                automated sending active.
            </p>
        </section>
        <details class="mt-4 rounded-xl border border-slate-200 bg-white p-4"><summary class="cursor-pointer font-semibold">Historical requirement review</summary><MedhorynRequirementReview /></details>
        
        <details class="mt-4 rounded-xl border border-slate-200 bg-white p-4"><summary class="cursor-pointer font-semibold">Reply review</summary><MedhorynReplyReview /></details>
    </AdminLayout>
</template>
