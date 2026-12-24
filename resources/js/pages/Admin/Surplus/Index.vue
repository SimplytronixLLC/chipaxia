<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { ref, watch } from 'vue';
import AdminLayout from '@/layouts/AdminLayout.vue';
import { formatMoney, formatNumber, sourceTypeLabels } from '@/lib/labels';

interface PartOption {
    id: number;
    part_number: string;
    manufacturer: string;
}

interface StockOfferRow {
    id: number;
    part_id: number;
    lot_code: string;
    supplier_code: string;
    quantity: number;
    unit_price: string;
    date_code: string | null;
    source_type: string;
    is_verified: boolean;
    is_active: boolean;
    part: PartOption | null;
}

const props = defineProps<{
    offers: {
        data: StockOfferRow[];
        links: Array<{ url: string | null; label: string; active: boolean }>;
        total: number;
    };
    parts: PartOption[];
    filters: { search: string };
}>();

const search = ref(props.filters.search ?? '');
let searchTimeout: ReturnType<typeof setTimeout> | null = null;

watch(search, (value) => {
    if (searchTimeout) clearTimeout(searchTimeout);
    searchTimeout = setTimeout(() => {
        router.get(
            '/admin/surplus',
            { search: value || undefined },
            { preserveState: true, replace: true },
        );
    }, 250);
});

const modalOpen = ref(false);
const editingId = ref<number | null>(null);

const form = useForm({
    part_id: '' as number | '',
    lot_code: '',
    supplier_code: '',
    quantity: 1,
    unit_price: '',
    date_code: '',
    source_type: '',
    is_verified: false,
    is_active: true,
});

const openCreate = () => {
    editingId.value = null;
    form.reset();
    form.clearErrors();
    modalOpen.value = true;
};

const openEdit = (offer: StockOfferRow) => {
    editingId.value = offer.id;
    form.clearErrors();
    form.part_id = offer.part_id;
    form.lot_code = offer.lot_code;
    form.supplier_code = offer.supplier_code;
    form.quantity = offer.quantity;
    form.unit_price = offer.unit_price;
    form.date_code = offer.date_code ?? '';
    form.source_type = offer.source_type;
    form.is_verified = offer.is_verified;
    form.is_active = offer.is_active;
    modalOpen.value = true;
};

const submit = () => {
    const options = {
        preserveScroll: true,
        onSuccess: () => {
            modalOpen.value = false;
            form.reset();
        },
    };
    if (editingId.value) {
        form.put(`/admin/surplus/${editingId.value}`, options);
    } else {
        form.post('/admin/surplus', options);
    }
};

const removeOffer = (offer: StockOfferRow) => {
    if (!confirm(`Delete lot ${offer.lot_code}?`)) return;
    router.delete(`/admin/surplus/${offer.id}`, { preserveScroll: true });
};
</script>

<template>
    <Head title="Surplus Lots — Chipaxia Admin" />
    <AdminLayout>
        <template #title
            >Surplus Lots ({{ formatNumber(offers.total) }})</template
        >
        <template #actions>
            <button
                type="button"
                @click="openCreate"
                class="rounded-md bg-amber-500 px-4 py-2 text-xs font-semibold text-slate-950 hover:bg-amber-400"
            >
                + Add Surplus Lot
            </button>
        </template>

        <div class="mb-4">
            <input
                v-model="search"
                type="text"
                placeholder="Search by MPN, manufacturer, lot code, or supplier..."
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
                        <th class="px-5 py-3">Part / MPN</th>
                        <th class="px-5 py-3">Lot Code</th>
                        <th class="px-5 py-3">Supplier</th>
                        <th class="px-5 py-3">Date Code</th>
                        <th class="px-5 py-3 text-right">Qty</th>
                        <th class="px-5 py-3 text-right">Unit Price</th>
                        <th class="px-5 py-3 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200">
                    <tr
                        v-for="offer in offers.data"
                        :key="offer.id"
                        class="hover:bg-slate-50"
                    >
                        <td class="px-5 py-3">
                            <p class="font-mono font-semibold text-slate-950">
                                {{ offer.part?.part_number ?? 'Unlinked' }}
                            </p>
                            <p class="text-xs text-slate-500">
                                {{ offer.part?.manufacturer ?? '—' }}
                            </p>
                        </td>
                        <td class="px-5 py-3 font-mono text-xs text-slate-900">
                            {{ offer.lot_code }}
                        </td>
                        <td class="px-5 py-3 font-mono text-xs text-slate-700">
                            {{ offer.supplier_code }}
                        </td>
                        <td class="px-5 py-3 text-xs text-slate-700">
                            {{ offer.date_code ?? '—' }}
                        </td>
                        <td class="px-5 py-3 text-right tabular-nums">
                            {{ formatNumber(offer.quantity) }}
                        </td>
                        <td
                            class="px-5 py-3 text-right font-semibold tabular-nums"
                        >
                            {{ formatMoney(offer.unit_price) }}
                        </td>
                        <td class="px-5 py-3 text-right whitespace-nowrap">
                            <button
                                type="button"
                                @click="openEdit(offer)"
                                class="mr-3 text-xs font-semibold text-amber-700 hover:underline"
                            >
                                Edit
                            </button>
                            <button
                                type="button"
                                @click="removeOffer(offer)"
                                class="text-xs font-semibold text-red-600 hover:underline"
                            >
                                Delete
                            </button>
                        </td>
                    </tr>
                    <tr v-if="!offers.data.length">
                        <td
                            colspan="7"
                            class="px-5 py-10 text-center text-xs text-slate-500"
                        >
                            No surplus lots found.
                        </td>
                    </tr>
                </tbody>
            </table>
            <div
                v-if="offers.links.length > 3"
                class="flex flex-wrap justify-end gap-1 border-t border-slate-200 bg-slate-50 px-5 py-3"
            >
                <Link
                    v-for="link in offers.links"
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
                    {{ editingId ? 'Edit Surplus Lot' : 'Add Surplus Lot' }}
                </h2>
                <form @submit.prevent="submit" class="mt-4 space-y-4">
                    <div>
                        <label
                            class="block text-xs font-semibold text-slate-700"
                            >Part (MPN)</label
                        >
                        <select
                            v-model="form.part_id"
                            required
                            class="mt-1 w-full rounded-md border border-slate-300 bg-white px-3 py-2 text-sm text-slate-950"
                        >
                            <option value="" disabled>Select a part...</option>
                            <option
                                v-for="part in parts"
                                :key="part.id"
                                :value="part.id"
                            >
                                {{ part.part_number }} — {{ part.manufacturer }}
                            </option>
                        </select>
                    </div>
                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <label
                                class="block text-xs font-semibold text-slate-700"
                                >Lot Code</label
                            >
                            <input
                                v-model="form.lot_code"
                                type="text"
                                required
                                class="mt-1 w-full rounded-md border border-slate-300 bg-white px-3 py-2 text-sm text-slate-950"
                            />
                        </div>
                        <div>
                            <label
                                class="block text-xs font-semibold text-slate-700"
                                >Supplier Code</label
                            >
                            <input
                                v-model="form.supplier_code"
                                type="text"
                                required
                                class="mt-1 w-full rounded-md border border-slate-300 bg-white px-3 py-2 text-sm text-slate-950"
                            />
                        </div>
                    </div>
                    <div class="grid grid-cols-3 gap-4">
                        <div>
                            <label
                                class="block text-xs font-semibold text-slate-700"
                                >Quantity</label
                            >
                            <input
                                v-model.number="form.quantity"
                                type="number"
                                min="1"
                                required
                                class="mt-1 w-full rounded-md border border-slate-300 bg-white px-3 py-2 text-sm text-slate-950"
                            />
                        </div>
                        <div>
                            <label
                                class="block text-xs font-semibold text-slate-700"
                                >Unit Price</label
                            >
                            <input
                                v-model="form.unit_price"
                                type="number"
                                step="0.0001"
                                min="0"
                                required
                                class="mt-1 w-full rounded-md border border-slate-300 bg-white px-3 py-2 text-sm text-slate-950"
                            />
                        </div>
                        <div>
                            <label
                                class="block text-xs font-semibold text-slate-700"
                                >Date Code</label
                            >
                            <input
                                v-model="form.date_code"
                                type="text"
                                class="mt-1 w-full rounded-md border border-slate-300 bg-white px-3 py-2 text-sm text-slate-950"
                            />
                        </div>
                    </div>
                    <div>
                        <label
                            class="block text-xs font-semibold text-slate-700"
                            >Source Type</label
                        >
                        <select
                            v-model="form.source_type"
                            required
                            class="mt-1 w-full rounded-md border border-slate-300 bg-white px-3 py-2 text-sm text-slate-950"
                        >
                            <option value="" disabled>
                                Select a source type...
                            </option>
                            <option
                                v-for="(label, value) in sourceTypeLabels"
                                :key="value"
                                :value="value"
                            >
                                {{ label }}
                            </option>
                        </select>
                    </div>
                    <div class="flex gap-6 text-xs text-slate-700">
                        <label class="flex items-center gap-2"
                            ><input
                                v-model="form.is_verified"
                                type="checkbox"
                            />
                            Verified</label
                        >
                        <label class="flex items-center gap-2"
                            ><input v-model="form.is_active" type="checkbox" />
                            Visible on the public site</label
                        >
                    </div>
                    <p
                        v-if="Object.keys(form.errors).length"
                        class="text-xs text-red-600"
                    >
                        {{ Object.values(form.errors)[0] }}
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
                            {{ editingId ? 'Save Changes' : 'Create Lot' }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </AdminLayout>
</template>
