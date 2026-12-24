<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { ref, watch } from 'vue';
import AdminLayout from '@/layouts/AdminLayout.vue';
import { formatNumber } from '@/lib/labels';

interface PartOption {
    id: number;
    part_number: string;
    manufacturer: string;
}

interface ReplacementRow {
    id: number;
    original_part_id: number;
    replacement_part_id: number;
    compatibility?: string | null;
    confidence?: string | null;
    summary?: string | null;
    technical_notes?: string | null;
    verified_by?: string | null;
    verified_at?: string | null;
}

const props = defineProps<{
    replacements: {
        data: ReplacementRow[];
        links: Array<{ url: string | null; label: string; active: boolean }>;
        total: number;
    };
    parts: PartOption[];
    filters: { search: string };
}>();

const search = ref(props.filters.search ?? '');
let timer: ReturnType<typeof setTimeout> | null = null;

watch(search, (value) => {
    if (timer) clearTimeout(timer);
    timer = setTimeout(() => {
        router.get(
            '/admin/replacements',
            { search: value || undefined },
            { preserveState: true, replace: true },
        );
    }, 250);
});

const modalOpen = ref(false);
const form = useForm({
    original_part_id: '' as number | '',
    replacement_part_id: '' as number | '',
    compatibility: 'form_fit_function',
    confidence: 'candidate',
    summary: '',
    technical_notes: '',
    verified_by: '',
});

const partLabel = (id?: number | null) => {
    if (id == null) return 'Unlinked';
    const found = props.parts.find((p) => p.id === id);
    return found
        ? `${found.part_number} (${found.manufacturer})`
        : `Part #${id}`;
};

const submit = () => {
    form.post('/admin/replacements', {
        preserveScroll: true,
        onSuccess: () => {
            modalOpen.value = false;
            form.reset();
        },
    });
};

const removeRow = (row: ReplacementRow) => {
    if (!confirm('Remove this cross-reference?')) return;
    router.delete(`/admin/replacements/${row.id}`, { preserveScroll: true });
};
</script>

<template>
    <Head title="Drop-In Cross-Refs — Chipaxia Admin" />
    <AdminLayout>
        <template #title
            >Drop-In Cross-Refs ({{
                formatNumber(replacements.total)
            }})</template
        >
        <template #actions>
            <button
                type="button"
                @click="modalOpen = true"
                class="rounded-md bg-amber-500 px-4 py-2 text-xs font-semibold text-slate-950 hover:bg-amber-400"
            >
                + Add Cross-Ref
            </button>
        </template>

        <div class="mb-4">
            <input
                v-model="search"
                type="text"
                placeholder="Search summary, compatibility, or confidence..."
                class="w-full max-w-md rounded-md border border-slate-300 bg-white px-3.5 py-2 text-sm text-slate-950"
            />
        </div>

        <div
            class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm"
        >
            <table class="w-full text-left text-sm">
                <thead
                    class="border-b border-slate-200 bg-slate-50 text-[11px] font-semibold text-slate-600 uppercase"
                >
                    <tr>
                        <th class="px-5 py-3">Original Part</th>
                        <th class="px-5 py-3">Replacement Part</th>
                        <th class="px-5 py-3">Compatibility</th>
                        <th class="px-5 py-3">Confidence</th>
                        <th class="px-5 py-3">Summary</th>
                        <th class="px-5 py-3 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200">
                    <tr
                        v-for="row in replacements.data"
                        :key="row.id"
                        class="hover:bg-slate-50"
                    >
                        <td class="px-5 py-3 font-mono text-xs text-slate-950">
                            {{ partLabel(row.original_part_id) }}
                        </td>
                        <td class="px-5 py-3 font-mono text-xs text-slate-950">
                            {{ partLabel(row.replacement_part_id) }}
                        </td>
                        <td class="px-5 py-3 font-mono text-xs text-slate-700">
                            {{ row.compatibility ?? '—' }}
                        </td>
                        <td
                            class="px-5 py-3 text-xs font-semibold text-slate-800 uppercase"
                        >
                            {{ row.confidence ?? '—' }}
                        </td>
                        <td class="px-5 py-3 text-xs text-slate-600">
                            {{ row.summary ?? '—' }}
                        </td>
                        <td class="px-5 py-3 text-right">
                            <button
                                type="button"
                                @click="removeRow(row)"
                                class="text-xs font-semibold text-red-600 hover:underline"
                            >
                                Delete
                            </button>
                        </td>
                    </tr>
                    <tr v-if="!replacements.data.length">
                        <td
                            colspan="6"
                            class="px-5 py-10 text-center text-xs text-slate-500"
                        >
                            No cross-references found.
                        </td>
                    </tr>
                </tbody>
            </table>
            <div
                v-if="replacements.links.length > 3"
                class="flex flex-wrap justify-end gap-1 border-t border-slate-200 bg-slate-50 px-5 py-3"
            >
                <Link
                    v-for="link in replacements.links"
                    :key="link.label"
                    :href="link.url ?? ''"
                    v-html="link.label"
                    class="rounded px-2.5 py-1 text-xs font-medium"
                    :class="[
                        link.active
                            ? 'bg-[#0b1220] text-amber-400'
                            : 'text-slate-700 hover:bg-slate-200',
                        !link.url ? 'pointer-events-none opacity-40' : '',
                    ]"
                />
            </div>
        </div>

        <div
            v-if="modalOpen"
            class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/60 p-4"
            @click.self="modalOpen = false"
        >
            <div
                class="w-full max-w-lg rounded-xl border border-slate-200 bg-white p-6 shadow-xl"
            >
                <h2 class="text-base font-semibold text-slate-950">
                    Add Cross-Reference
                </h2>
                <form @submit.prevent="submit" class="mt-4 space-y-4">
                    <div>
                        <label
                            class="block text-xs font-semibold text-slate-700"
                            >Original Part</label
                        >
                        <select
                            v-model="form.original_part_id"
                            required
                            class="mt-1 w-full rounded-md border border-slate-300 bg-white px-3 py-2 text-sm text-slate-950"
                        >
                            <option value="" disabled>Select part...</option>
                            <option
                                v-for="p in parts"
                                :key="p.id"
                                :value="p.id"
                            >
                                {{ p.part_number }} — {{ p.manufacturer }}
                            </option>
                        </select>
                    </div>
                    <div>
                        <label
                            class="block text-xs font-semibold text-slate-700"
                            >Replacement Part</label
                        >
                        <select
                            v-model="form.replacement_part_id"
                            required
                            class="mt-1 w-full rounded-md border border-slate-300 bg-white px-3 py-2 text-sm text-slate-950"
                        >
                            <option value="" disabled>
                                Select replacement...
                            </option>
                            <option
                                v-for="p in parts"
                                :key="p.id"
                                :value="p.id"
                            >
                                {{ p.part_number }} — {{ p.manufacturer }}
                            </option>
                        </select>
                    </div>
                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <label
                                class="block text-xs font-semibold text-slate-700"
                                >Compatibility</label
                            >
                            <input
                                v-model="form.compatibility"
                                type="text"
                                class="mt-1 w-full rounded-md border border-slate-300 bg-white px-3 py-2 text-sm text-slate-950"
                            />
                        </div>
                        <div>
                            <label
                                class="block text-xs font-semibold text-slate-700"
                                >Confidence</label
                            >
                            <input
                                v-model="form.confidence"
                                type="text"
                                class="mt-1 w-full rounded-md border border-slate-300 bg-white px-3 py-2 text-sm text-slate-950"
                            />
                        </div>
                    </div>
                    <div>
                        <label
                            class="block text-xs font-semibold text-slate-700"
                            >Summary</label
                        >
                        <input
                            v-model="form.summary"
                            type="text"
                            class="mt-1 w-full rounded-md border border-slate-300 bg-white px-3 py-2 text-sm text-slate-950"
                        />
                    </div>
                    <div>
                        <label
                            class="block text-xs font-semibold text-slate-700"
                            >Verified By</label
                        >
                        <input
                            v-model="form.verified_by"
                            type="text"
                            class="mt-1 w-full rounded-md border border-slate-300 bg-white px-3 py-2 text-sm text-slate-950"
                        />
                    </div>
                    <p
                        v-if="form.errors.replacement_part_id"
                        class="text-xs text-red-600"
                    >
                        {{ form.errors.replacement_part_id }}
                    </p>
                    <div class="flex justify-end gap-3 pt-2">
                        <button
                            type="button"
                            @click="modalOpen = false"
                            class="rounded-md border border-slate-300 bg-white px-4 py-2 text-xs font-semibold text-slate-700"
                        >
                            Cancel
                        </button>
                        <button
                            type="submit"
                            :disabled="form.processing"
                            class="rounded-md bg-amber-500 px-4 py-2 text-xs font-semibold text-slate-950 hover:bg-amber-400"
                        >
                            Create
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </AdminLayout>
</template>
