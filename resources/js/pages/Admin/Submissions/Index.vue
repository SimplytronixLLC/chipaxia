<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import AdminLayout from '@/layouts/AdminLayout.vue';
import { formatMoney, formatNumber } from '@/lib/labels';

const props = defineProps<{
    selectionIds: number[];
    vendors: Array<{ id: number; name: string; company: string | null }>;
    vendor: number | string | null;
    submissions: {
        total: number;
        data: Array<{
            id: number;
            part_number: string;
            manufacturer: string;
            quantity: number;
            unit_price: string | null;
            date_code: string | null;
            user: { name: string; company: string | null; email: string };
        }>;
        links: Array<{ url: string | null; label: string; active: boolean }>;
    };
}>();

const selected = ref<number[]>([]);
const busy = ref(false);
const pageIds = computed(() => props.submissions.data.map((row) => row.id));
const allPage = computed(
    () =>
        pageIds.value.length > 0 &&
        pageIds.value.every((id) => selected.value.includes(id)),
);
watch(
    () => props.submissions.data,
    () => {
        selected.value = [];
    },
);
const togglePage = () => {
    selected.value = allPage.value ? [] : [...pageIds.value];
};
const filterVendor = (event: Event) => {
    const vendor = (event.target as HTMLSelectElement).value;
    router.get('/admin/submissions', vendor ? { vendor } : {}, {
        preserveScroll: true,
    });
};
const bulk = (status: 'approved' | 'rejected') => {
    if (busy.value || !selected.value.length) return;
    const detail =
        status === 'approved'
            ? 'Priced lots will be listed; unpriced lots will be approved for sourcing.'
            : 'Selected pending lots will be rejected.';
    if (
        !window.confirm(
            `${selected.value.length} submissions: ${detail} Continue?`,
        )
    )
        return;
    busy.value = true;
    router.post(
        '/admin/submissions/bulk',
        { ids: selected.value, status },
        {
            preserveScroll: true,
            onSuccess: () => {
                selected.value = [];
            },
            onFinish: () => {
                busy.value = false;
            },
        },
    );
};

const decide = (id: number, status: 'approved' | 'rejected') =>
    router.patch(
        `/admin/submissions/${id}`,
        { status },
        { preserveScroll: true },
    );
</script>

<template>
    <Head title="Stock Submissions — Chipaxia Admin" />
    <AdminLayout>
        <template #title>Stock Submissions</template>

        <div
            class="mb-4 flex flex-wrap items-center gap-3 rounded-xl border border-slate-200 bg-white p-4 text-sm"
        >
            <label class="flex items-center gap-2"
                >Vendor
                <select
                    :value="vendor ?? ''"
                    :disabled="busy"
                    class="rounded border border-slate-300 px-2 py-1"
                    @change="filterVendor"
                >
                    <option value="">All vendors</option>
                    <option v-for="v in vendors" :key="v.id" :value="v.id">
                        {{ v.company || v.name }}
                    </option>
                </select>
            </label>
            <span
                >{{ selected.length }} selected /
                {{ submissions.total }} pending</span
            >
            <button
                type="button"
                class="text-xs font-semibold text-slate-700 underline disabled:opacity-50"
                :disabled="busy || !selectionIds.length"
                @click="selected = [...selectionIds]"
            >
                {{
                    submissions.total > 500
                        ? 'Select first 500 matching'
                        : 'Select all matching'
                }}
            </button>
            <button
                type="button"
                class="text-xs underline"
                :disabled="busy"
                @click="selected = []"
            >
                Clear
            </button>
            <button
                type="button"
                class="rounded bg-emerald-700 px-3 py-2 font-semibold text-white disabled:opacity-50"
                :disabled="busy || !selected.length"
                @click="bulk('approved')"
            >
                Approve selected
            </button>
            <button
                type="button"
                class="rounded bg-red-700 px-3 py-2 font-semibold text-white disabled:opacity-50"
                :disabled="busy || !selected.length"
                @click="bulk('rejected')"
            >
                Reject selected
            </button>
        </div>
        <div
            class="overflow-x-auto rounded-xl border border-slate-200 bg-white shadow-sm"
        >
            <table class="w-full text-left text-sm">
                <thead
                    class="border-b border-slate-200 bg-slate-50 text-[11px] font-semibold text-slate-600 uppercase"
                >
                    <tr>
                        <th class="px-3 py-3">
                            <input
                                type="checkbox"
                                aria-label="Select current page"
                                :checked="allPage"
                                :disabled="busy || !pageIds.length"
                                @change="togglePage"
                            />
                        </th>
                        <th class="px-5 py-3">Part</th>
                        <th class="px-5 py-3">From</th>
                        <th class="px-5 py-3 text-right">Qty</th>
                        <th class="px-5 py-3 text-right">Unit price</th>
                        <th class="px-5 py-3">Date code</th>
                        <th class="px-5 py-3 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200">
                    <tr v-for="row in submissions.data" :key="row.id">
                        <td class="px-3 py-3">
                            <input
                                v-model="selected"
                                type="checkbox"
                                :value="row.id"
                                :aria-label="`Select ${row.part_number}`"
                                :disabled="busy"
                            />
                        </td>
                        <td class="px-5 py-3">
                            <p class="font-mono font-semibold text-slate-950">
                                {{ row.part_number }}
                            </p>
                            <p class="text-xs text-slate-500">
                                {{ row.manufacturer }}
                            </p>
                        </td>
                        <td class="px-5 py-3 text-xs text-slate-700">
                            <p class="font-semibold">{{ row.user.company }}</p>
                            <p>{{ row.user.email }}</p>
                        </td>
                        <td class="px-5 py-3 text-right tabular-nums">
                            {{ formatNumber(row.quantity) }}
                        </td>
                        <td class="px-5 py-3 text-right tabular-nums">
                            {{
                                row.unit_price === null
                                    ? 'Request Price'
                                    : formatMoney(row.unit_price)
                            }}
                        </td>
                        <td class="px-5 py-3 text-xs text-slate-700">
                            {{ row.date_code ?? '—' }}
                        </td>
                        <td class="px-5 py-3 text-right whitespace-nowrap">
                            <button
                                type="button"
                                class="mr-3 text-xs font-semibold text-emerald-700 hover:underline"
                                :disabled="busy"
                                @click="decide(row.id, 'approved')"
                            >
                                {{
                                    row.unit_price === null
                                        ? 'Approve for sourcing'
                                        : 'List it'
                                }}
                            </button>
                            <button
                                type="button"
                                class="text-xs font-semibold text-red-600 hover:underline"
                                :disabled="busy"
                                @click="decide(row.id, 'rejected')"
                            >
                                Reject
                            </button>
                        </td>
                    </tr>
                    <tr v-if="!submissions.data.length">
                        <td
                            colspan="7"
                            class="px-5 py-10 text-center text-xs text-slate-500"
                        >
                            Nothing waiting for review.
                        </td>
                    </tr>
                </tbody>
            </table>
            <div
                v-if="submissions.links.length > 3"
                class="flex flex-wrap justify-end gap-1 border-t border-slate-200 bg-slate-50 px-5 py-3"
            >
                <Link
                    v-for="link in submissions.links"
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
    </AdminLayout>
</template>
