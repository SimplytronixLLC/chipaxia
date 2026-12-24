<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { ref, watch } from 'vue';
import PartDetails from '@/components/Admin/PartDetails.vue';
import AdminLayout from '@/layouts/AdminLayout.vue';
import { formatNumber } from '@/lib/labels';

interface PartRow {
    id: number;
    part_number: string;
    slug?: string | null;
    manufacturer: string;
    category?: string | null;
    description?: string | null;
    lifecycle_status?: string | null;
    stock_offers_count?: number;
    replacements_count?: number;
}

const props = defineProps<{
    parts: {
        data: PartRow[];
        links: Array<{ url: string | null; label: string; active: boolean }>;
        total: number;
    };
    filters: { search: string; lifecycle: string };
}>();

const search = ref(props.filters.search ?? '');
const lifecycle = ref(props.filters.lifecycle ?? 'all');
let timer: ReturnType<typeof setTimeout> | null = null;

const applyFilters = () => {
    router.get(
        '/admin/parts',
        {
            search: search.value || undefined,
            lifecycle: lifecycle.value !== 'all' ? lifecycle.value : undefined,
        },
        { preserveState: true, replace: true },
    );
};

watch(search, () => {
    if (timer) clearTimeout(timer);
    timer = setTimeout(applyFilters, 250);
});

watch(lifecycle, applyFilters);

const detailsId = ref<number | null>(null);
const modalOpen = ref(false);
const editingId = ref<number | null>(null);

const form = useForm({
    part_number: '',
    manufacturer: '',
    category: '',
    description: '',
    lifecycle_status: 'active',
});

const openCreate = () => {
    editingId.value = null;
    form.reset();
    form.lifecycle_status = 'active';
    form.clearErrors();
    modalOpen.value = true;
};

const openEdit = (part: PartRow) => {
    editingId.value = part.id;
    form.clearErrors();
    form.part_number = part.part_number;
    form.manufacturer = part.manufacturer;
    form.category = part.category ?? '';
    form.description = part.description ?? '';
    form.lifecycle_status = part.lifecycle_status ?? 'active';
    modalOpen.value = true;
};

const submit = () => {
    const opts = {
        preserveScroll: true,
        onSuccess: () => {
            modalOpen.value = false;
            form.reset();
        },
    };
    if (editingId.value) {
        form.put(`/admin/parts/${editingId.value}`, opts);
    } else {
        form.post('/admin/parts', opts);
    }
};

const removePart = (part: PartRow) => {
    if (!confirm(`Delete ${part.part_number}?`)) return;
    router.delete(`/admin/parts/${part.id}`, { preserveScroll: true });
};

const badgeClass = (status?: string | null) => {
    switch (status) {
        case 'active':
            return 'bg-emerald-50 text-emerald-700 ring-1 ring-emerald-600/20';
        case 'nrnd':
            return 'bg-amber-50 text-amber-800 ring-1 ring-amber-600/20';
        case 'eol':
            return 'bg-orange-50 text-orange-800 ring-1 ring-orange-600/20';
        case 'obsolete':
            return 'bg-red-50 text-red-700 ring-1 ring-red-600/20';
        default:
            return 'bg-slate-100 text-slate-700 ring-1 ring-slate-300';
    }
};
</script>

<template>
    <Head title="Parts Catalog — Chipaxia Admin" />

    <AdminLayout>
        <template #title
            >Parts Catalog ({{ formatNumber(parts.total) }})</template
        >
        <template #actions>
            <button
                type="button"
                @click="openCreate"
                class="rounded-md bg-amber-500 px-4 py-2 text-xs font-semibold text-slate-950 transition hover:bg-amber-400"
            >
                + Add Part
            </button>
        </template>

        <!-- Filters -->
        <div class="mb-4 flex flex-wrap items-center gap-3">
            <input
                v-model="search"
                type="text"
                placeholder="Search MPN, manufacturer, or category..."
                class="w-full max-w-md rounded-md border border-slate-300 bg-white px-3.5 py-2 text-sm text-slate-950 placeholder:text-slate-400 focus:border-amber-500 focus:ring-2 focus:ring-amber-500/20 focus:outline-none"
            />
            <select
                v-model="lifecycle"
                class="rounded-md border border-slate-300 bg-white px-3 py-2 text-sm text-slate-950 focus:border-amber-500 focus:outline-none"
            >
                <option value="all">All lifecycles</option>
                <option value="active">Active</option>
                <option value="nrnd">NRND</option>
                <option value="eol">EOL</option>
                <option value="obsolete">Obsolete</option>
            </select>
        </div>

        <!-- Catalog Table -->
        <div
            class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm"
        >
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead
                        class="border-b border-slate-200 bg-slate-50 text-[11px] font-semibold tracking-[0.1em] text-slate-600 uppercase"
                    >
                        <tr>
                            <th class="px-5 py-3">MPN</th>
                            <th class="px-5 py-3">Manufacturer</th>
                            <th class="px-5 py-3">Category</th>
                            <th class="px-5 py-3">Lifecycle</th>
                            <th class="px-5 py-3 text-right">Lots</th>
                            <th class="px-5 py-3 text-right">Cross-Refs</th>
                            <th class="px-5 py-3 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-200">
                        <tr
                            v-for="part in parts.data"
                            :key="part.id"
                            class="hover:bg-slate-50"
                        >
                            <td
                                class="px-5 py-3 font-mono font-semibold text-slate-950"
                            >
                                <button
                                    type="button"
                                    class="text-left hover:text-amber-700 hover:underline"
                                    @click="detailsId = part.id"
                                >
                                    {{ part.part_number }}
                                </button>
                            </td>
                            <td class="px-5 py-3 text-slate-800">
                                {{ part.manufacturer }}
                            </td>
                            <td class="px-5 py-3 text-xs text-slate-600">
                                {{ part.category || '—' }}
                            </td>
                            <td class="px-5 py-3">
                                <span
                                    class="inline-flex rounded-full px-2.5 py-0.5 text-[11px] font-semibold uppercase"
                                    :class="badgeClass(part.lifecycle_status)"
                                >
                                    {{ part.lifecycle_status || 'unknown' }}
                                </span>
                            </td>
                            <td
                                class="px-5 py-3 text-right text-slate-900 tabular-nums"
                            >
                                {{ formatNumber(part.stock_offers_count ?? 0) }}
                            </td>
                            <td
                                class="px-5 py-3 text-right text-slate-900 tabular-nums"
                            >
                                {{ formatNumber(part.replacements_count ?? 0) }}
                            </td>
                            <td class="px-5 py-3 text-right whitespace-nowrap">
                                <button
                                    type="button"
                                    @click="openEdit(part)"
                                    class="mr-3 text-xs font-semibold text-amber-700 hover:underline"
                                >
                                    Edit
                                </button>
                                <button
                                    type="button"
                                    @click="removePart(part)"
                                    class="text-xs font-semibold text-red-600 hover:underline"
                                >
                                    Delete
                                </button>
                            </td>
                        </tr>
                        <tr v-if="!parts.data.length">
                            <td
                                colspan="7"
                                class="px-5 py-10 text-center text-xs text-slate-500"
                            >
                                No parts match your current filter.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div
                v-if="parts.links.length > 3"
                class="flex flex-wrap justify-end gap-1 border-t border-slate-200 bg-slate-50 px-5 py-3"
            >
                <Link
                    v-for="link in parts.links"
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

        <PartDetails
            v-if="detailsId !== null"
            :part-id="detailsId"
            @close="detailsId = null"
        />

        <!-- Add / Edit Modal -->
        <div
            v-if="modalOpen"
            class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/60 p-4"
            @click.self="modalOpen = false"
        >
            <div
                class="w-full max-w-md rounded-xl border border-slate-200 bg-white p-6 shadow-xl"
            >
                <h2 class="text-base font-semibold text-slate-950">
                    {{ editingId ? 'Edit Part' : 'Add Part' }}
                </h2>

                <form @submit.prevent="submit" class="mt-4 space-y-4">
                    <div>
                        <label
                            class="block text-xs font-semibold text-slate-700"
                            >Part Number (MPN)</label
                        >
                        <input
                            v-model="form.part_number"
                            type="text"
                            required
                            class="mt-1 w-full rounded-md border border-slate-300 bg-white px-3 py-2 font-mono text-sm text-slate-950 uppercase"
                        />
                        <p
                            v-if="form.errors.part_number"
                            class="mt-1 text-xs text-red-600"
                        >
                            {{ form.errors.part_number }}
                        </p>
                    </div>

                    <div>
                        <label
                            class="block text-xs font-semibold text-slate-700"
                            >Manufacturer</label
                        >
                        <input
                            v-model="form.manufacturer"
                            type="text"
                            required
                            class="mt-1 w-full rounded-md border border-slate-300 bg-white px-3 py-2 text-sm text-slate-950"
                        />
                        <p
                            v-if="form.errors.manufacturer"
                            class="mt-1 text-xs text-red-600"
                        >
                            {{ form.errors.manufacturer }}
                        </p>
                    </div>

                    <div>
                        <label
                            class="block text-xs font-semibold text-slate-700"
                            >Description</label
                        >
                        <input
                            v-model="form.description"
                            type="text"
                            maxlength="255"
                            class="mt-1 w-full rounded-md border border-slate-300 bg-white px-3 py-2 text-sm text-slate-950"
                        />
                    </div>

                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <label
                                class="block text-xs font-semibold text-slate-700"
                                >Category</label
                            >
                            <input
                                v-model="form.category"
                                type="text"
                                placeholder="e.g. MCU, PMIC"
                                class="mt-1 w-full rounded-md border border-slate-300 bg-white px-3 py-2 text-sm text-slate-950 placeholder:text-slate-400"
                            />
                        </div>
                        <div>
                            <label
                                class="block text-xs font-semibold text-slate-700"
                                >Lifecycle</label
                            >
                            <select
                                v-model="form.lifecycle_status"
                                class="mt-1 w-full rounded-md border border-slate-300 bg-white px-3 py-2 text-sm text-slate-950"
                            >
                                <option value="active">Active</option>
                                <option value="nrnd">NRND</option>
                                <option value="eol">EOL</option>
                                <option value="obsolete">Obsolete</option>
                                <option value="hard_to_find">
                                    Hard to Find
                                </option>
                            </select>
                        </div>
                    </div>

                    <div class="flex justify-end gap-3 pt-2">
                        <button
                            type="button"
                            @click="modalOpen = false"
                            class="rounded-md border border-slate-300 bg-white px-4 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50"
                        >
                            Cancel
                        </button>
                        <button
                            type="submit"
                            :disabled="form.processing"
                            class="rounded-md bg-amber-500 px-4 py-2 text-xs font-semibold text-slate-950 hover:bg-amber-400 disabled:opacity-50"
                        >
                            {{ editingId ? 'Save Changes' : 'Create Part' }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </AdminLayout>
</template>
