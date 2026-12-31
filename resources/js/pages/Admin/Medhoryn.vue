<script setup lang="ts">
import { ref } from 'vue';
import { Head } from '@inertiajs/vue3';
import AdminLayout from '@/layouts/AdminLayout.vue';
defineProps<{
    stats: {contacts:number; unverified:number; suppressed:number; imports:number};
    imports: {id:number;status:string;processed:number;accepted:number;rejected:number;created_at:string}[];
    batchSize:number;
}>();
const file = ref<File | null>(null);
const headerRow = ref(1);
const busy = ref(false);
const error = ref('');
const preview = ref<{headers:unknown[];sample:unknown[][];total_rows:number;contact_mapping:Record<string,number>;requirement_mapping:Record<string,number>} | null>(null);
function chooseFile(event: Event) {
    file.value = (event.target as HTMLInputElement).files?.[0] ?? null;
    preview.value = null;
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
        const token = document.cookie.split('; ').find(item => item.startsWith('XSRF-TOKEN='))?.slice(11);
        const response = await fetch('/admin/medhoryn/import/preview', {method:'POST',body:data,credentials:'same-origin',headers:{Accept:'application/json','X-XSRF-TOKEN':decodeURIComponent(token ?? '')}});
        if (!response.ok) throw new Error('Preview failed. Check file format, size and header row.');
        preview.value = await response.json();
    } catch (e) { error.value = e instanceof Error ? e.message : 'Preview failed.'; }
    finally { busy.value = false; }
}
</script>
<template>
    <Head title="MEDHORYN — Chipaxia" />
    <AdminLayout>
        <template #title>MEDHORYN Intelligence</template>
        <section class="mb-5 rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
            <p class="text-xs font-semibold uppercase tracking-widest text-amber-700">MEDHORYN</p>
            <h2 class="mt-2 text-xl font-semibold">Intelligence. Engineered to Evolve.</h2>
            <p class="mt-2 text-sm text-slate-600">Foundation &amp; Memory · Historical sync and outreach disabled.</p>
        </section>
        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <div v-for="metric in [{label:'Total contacts',value:stats.contacts},{label:'Unverified',value:stats.unverified},{label:'Suppressed',value:stats.suppressed},{label:'Import runs',value:stats.imports}]" :key="metric.label" class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                <p class="text-xs font-semibold uppercase text-slate-500">{{ metric.label }}</p>
                <p class="mt-2 text-3xl font-semibold tabular-nums">{{ metric.value.toLocaleString() }}</p>
            </div>
        </div>
        <section class="mt-6 rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
            <h2 class="font-semibold">Contact and historical requirement preview</h2>
            <form class="mt-3 flex flex-wrap items-end gap-3" @submit.prevent="inspectFile">
                <label class="text-sm">Spreadsheet<input class="mt-1 block max-w-full" type="file" accept=".xls,.xlsx,.csv" :disabled="busy" @change="chooseFile" /></label>
                <label class="text-sm">Header row<input v-model.number="headerRow" class="mt-1 block w-24 rounded border p-2" type="number" min="1" max="20" required :disabled="busy" /></label>
                <button class="rounded bg-amber-500 px-4 py-2 text-sm font-semibold disabled:opacity-50" :disabled="!file || busy">{{ busy ? 'Reading…' : 'Preview' }}</button>
            </form>
            <p v-if="error" role="alert" class="mt-3 text-sm text-red-700">{{ error }}</p>
            <div v-if="preview" class="mt-4 space-y-3">
                <p class="text-sm">{{ preview.total_rows }} data rows. Preview only; nothing imported.</p>
                <div class="grid gap-3 sm:grid-cols-2">
                    <div v-for="group in [{label:'Contact mapping',mapping:preview.contact_mapping},{label:'Requirement mapping',mapping:preview.requirement_mapping}]" :key="group.label">
                        <h3 class="text-sm font-semibold">{{ group.label }}</h3>
                        <p v-for="(index,field) in group.mapping" :key="field" class="text-xs">{{ field }} → {{ preview.headers[index] }}</p>
                        <p v-if="!Object.keys(group.mapping).length" class="text-xs text-slate-500">No fields recognized.</p>
                    </div>
                </div>
                <div class="overflow-x-auto"><table class="text-left text-xs"><thead><tr><th v-for="(header,i) in preview.headers" :key="i" class="border p-2">{{ header }}</th></tr></thead><tbody><tr v-for="(record,i) in preview.sample" :key="i"><td v-for="(cell,j) in record" :key="j" class="border p-2">{{ cell }}</td></tr></tbody></table></div>
            </div>
        </section>
        <section class="mt-6 rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
            <h2 class="font-semibold">Recent contact imports</h2>
            <div class="mt-3 overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead><tr class="border-b"><th class="p-2">Run</th><th class="p-2">Status</th><th class="p-2">Processed</th><th class="p-2">Added</th><th class="p-2">Rejected</th></tr></thead>
                    <tbody><tr v-for="item in imports" :key="item.id" class="border-b"><td class="p-2">{{ item.id }}</td><td class="p-2">{{ item.status }}</td><td class="p-2">{{ item.processed }}</td><td class="p-2">{{ item.accepted }}</td><td class="p-2">{{ item.rejected }}</td></tr><tr v-if="!imports.length"><td colspan="5" class="p-4 text-slate-500">No imports recorded.</td></tr></tbody>
                </table>
            </div>
        </section>
        <section class="mt-6 rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
            <h2 class="font-semibold">System readiness</h2>
            <p class="mt-2 text-sm">Configured contact batch size: {{ batchSize }}</p>
            <p class="text-sm text-slate-600">Hosting limits awaiting verification. No mailbox connections or automated sending active.</p>
        </section>
    </AdminLayout>
</template>
