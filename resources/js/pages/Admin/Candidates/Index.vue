<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import AdminLayout from '@/layouts/AdminLayout.vue';

const props = defineProps<{
    candidates: {
        data: Array<{
            id: number;
            source: string;
            manufacturer: string;
            part_number: string;
            category: string | null;
            description: string | null;
            image_url: string | null;
            datasheet_url: string | null;
            source_url: string | null;
            specs: string[];
            digikey: Record<string, string> | null;
            digikey_publishes: boolean;
            suggestions: Array<{ name: string; value: string; line: string }>;
            also_listed_under: string[];
        }>;
        total: number;
        links: Array<{ url: string | null; label: string; active: boolean }>;
    };
}>();

const decide = (ids: number[], status: 'approved' | 'rejected') =>
    router.patch('/admin/candidates', { ids, status }, { preserveScroll: true });

const addSpecs = (id: number) => {
    const specs = window.prompt('Specs from the datasheet, as Name: value. Separate several with ;');

    if (specs) {
        router.post(
            `/admin/candidates/${id}/specs`,
            { specs: specs.replaceAll(';', '\n') },
            { preserveScroll: true },
        );
    }
};

const page = usePage();
const datasheetError = computed(() => (page.props.errors as Record<string, string>).datasheet);

const readDatasheet = (id: number, pdf?: File) =>
    router.post(`/admin/candidates/${id}/datasheet`, pdf ? { pdf } : {}, { preserveScroll: true });

const upload = (id: number, event: Event) => {
    const file = (event.target as HTMLInputElement).files?.[0];

    if (file) {
        readDatasheet(id, file);
    }
};

const accept = (id: number, name: string, value: string) =>
    router.post(`/admin/candidates/${id}/specs`, { specs: `${name}: ${value}` }, { preserveScroll: true });

const acceptAll = (id: number, suggestions: Array<{ name: string; value: string }>) =>
    router.post(
        `/admin/candidates/${id}/specs`,
        { specs: suggestions.map((s) => `${s.name}: ${s.value}`).join('\n') },
        { preserveScroll: true },
    );

const fromDigiKey = (ids: number[]) =>
    router.post('/admin/candidates/digikey', { ids }, { preserveScroll: true });

const approvePage = () => {
    const ids = props.candidates.data.map((row) => row.id);

    const flagged = props.candidates.data.filter((row) => row.also_listed_under.length).length;
    const warning = flagged ? ` ${flagged} may be duplicates.` : '';

    if (window.confirm(`Publish all ${ids.length} parts on this page?${warning}`)) {
        decide(ids, 'approved');
    }
};
</script>

<template>
    <Head title="New Parts — Chipaxia Admin" />
    <AdminLayout>
        <template #title>New Parts ({{ candidates.total }})</template>
        <template #actions>
            <button
                v-if="candidates.data.length"
                type="button"
                class="rounded-md border border-slate-300 px-3.5 py-2 text-xs font-semibold text-slate-700"
                @click="fromDigiKey(candidates.data.map((row) => row.id))"
            >
                DigiKey specs for this page
            </button>
            <button
                v-if="candidates.data.length"
                type="button"
                class="rounded-md bg-[#0b1220] px-3.5 py-2 text-xs font-semibold text-amber-400"
                @click="approvePage"
            >
                Publish this page
            </button>
        </template>

        <p v-if="datasheetError" class="mb-4 rounded-lg border border-red-200 bg-red-50 p-3 text-xs text-red-700">
            {{ datasheetError }}
        </p>

        <div class="overflow-x-auto rounded-xl border border-slate-200 bg-white shadow-sm">
            <table class="w-full text-left text-sm">
                <thead class="border-b border-slate-200 bg-slate-50 text-[11px] font-semibold text-slate-600 uppercase">
                    <tr>
                        <th class="px-5 py-3">Part</th>
                        <th class="px-5 py-3">Details</th>
                        <th class="px-5 py-3">Source</th>
                        <th class="px-5 py-3 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200">
                    <tr v-for="row in candidates.data" :key="row.id" class="align-top">
                        <td class="px-5 py-3">
                            <div class="flex gap-3">
                                <img v-if="row.image_url" :src="row.image_url" :alt="row.part_number" class="size-12 object-contain" loading="lazy" />
                                <div>
                                    <p class="font-mono font-semibold text-slate-950">{{ row.part_number }}</p>
                                    <p class="text-xs text-slate-500">{{ row.manufacturer }}</p>
                                    <p v-if="row.also_listed_under.length" class="mt-1 text-xs font-semibold text-amber-700">
                                        Number already listed under {{ row.also_listed_under.join(', ') }}
                                    </p>
                                </div>
                            </div>
                        </td>
                        <td class="max-w-md px-5 py-3 text-xs text-slate-700">
                            <p class="font-semibold">{{ row.category }}</p>
                            <p>{{ row.description }}</p>
                            <details v-if="row.specs.length" class="mt-1">
                                <summary class="cursor-pointer text-slate-500">{{ row.specs.length }} specs</summary>
                                <p v-for="(spec, i) in row.specs" :key="i">{{ spec }}</p>
                            </details>
                            <p v-if="!row.specs.length" class="mt-1 font-semibold text-red-600">No specs, cannot publish</p>
                            <button type="button" class="mt-1 block font-semibold text-slate-700 underline" @click="addSpecs(row.id)">Add specs</button>
                            <button type="button" class="mt-1 block font-semibold text-slate-700 underline" @click="fromDigiKey([row.id])">DigiKey specs</button>
                            <details v-if="row.digikey" class="mt-1">
                                <summary class="cursor-pointer text-slate-500">
                                    DigiKey: {{ Object.keys(row.digikey).length }} specs{{ row.digikey_publishes ? '' : ' (not published)' }}
                                </summary>
                                <p v-for="(value, name) in row.digikey" :key="name">{{ name }}: {{ value }}</p>
                            </details>
                            <button v-if="row.datasheet_url" type="button" class="mt-1 block font-semibold text-slate-700 underline" @click="readDatasheet(row.id)">Read datasheet</button>
                            <label class="mt-1 block cursor-pointer font-semibold text-slate-700 underline">
                                Upload datasheet PDF
                                <input type="file" accept="application/pdf" class="hidden" @change="upload(row.id, $event)" />
                            </label>
                            <button v-if="row.suggestions.length > 1" type="button" class="mt-2 block font-semibold text-emerald-700 underline" @click="acceptAll(row.id, row.suggestions)">
                                Accept all {{ row.suggestions.length }}
                            </button>
                            <div v-for="s in row.suggestions" :key="s.name" class="mt-2 rounded border border-amber-200 bg-amber-50 p-2">
                                <p class="font-semibold">{{ s.name }}: {{ s.value }}</p>
                                <p class="text-slate-500">“{{ s.line }}”</p>
                                <button type="button" class="mt-1 font-semibold text-emerald-700 underline" @click="accept(row.id, s.name, s.value)">Accept</button>
                            </div>
                        </td>
                        <td class="px-5 py-3 text-xs text-slate-700">
                            <p class="capitalize">{{ row.source }}</p>
                            <a v-if="row.source_url" :href="row.source_url" target="_blank" rel="noopener noreferrer" class="block hover:underline">Product page</a>
                            <a v-if="row.datasheet_url" :href="row.datasheet_url" target="_blank" rel="noopener noreferrer" class="block hover:underline">Datasheet</a>
                        </td>
                        <td class="px-5 py-3 text-right whitespace-nowrap">
                            <button type="button" class="mr-3 text-xs font-semibold text-emerald-700 hover:underline disabled:opacity-40" :disabled="!row.specs.length" @click="decide([row.id], 'approved')">Publish</button>
                            <button type="button" class="text-xs font-semibold text-red-600 hover:underline" @click="decide([row.id], 'rejected')">Reject</button>
                        </td>
                    </tr>
                    <tr v-if="!candidates.data.length">
                        <td colspan="4" class="px-5 py-10 text-center text-xs text-slate-500">Nothing waiting for review.</td>
                    </tr>
                </tbody>
            </table>
            <div v-if="candidates.links.length > 3" class="flex flex-wrap justify-end gap-1 border-t border-slate-200 bg-slate-50 px-5 py-3">
                <Link v-for="link in candidates.links" :key="link.label" :href="link.url ?? ''" v-html="link.label" class="rounded px-2.5 py-1 text-xs font-medium" :class="[link.active ? 'bg-[#0b1220] text-amber-400' : 'text-slate-700 hover:bg-slate-200', !link.url ? 'pointer-events-none opacity-40' : '']" />
            </div>
        </div>
    </AdminLayout>
</template>
