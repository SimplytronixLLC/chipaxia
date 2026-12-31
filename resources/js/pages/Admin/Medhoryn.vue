<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import AdminLayout from '@/layouts/AdminLayout.vue';
defineProps<{
    stats: {contacts:number; unverified:number; suppressed:number; imports:number};
    imports: {id:number;status:string;processed:number;accepted:number;rejected:number;created_at:string}[];
    batchSize:number;
}>();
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
