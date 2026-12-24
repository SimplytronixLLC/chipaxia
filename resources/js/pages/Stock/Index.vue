<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import { formatMoney, formatNumber } from '@/lib/labels';

defineProps<{
    submissions: Array<{
        id: number;
        part_number: string;
        manufacturer: string;
        quantity: number;
        unit_price: string;
        date_code: string | null;
        status: string;
    }>;
}>();

const statusLabels: Record<string, string> = {
    pending: 'In review',
    approved: 'Listed',
    rejected: 'Not accepted',
};

const form = useForm({
    part_number: '',
    manufacturer: '',
    quantity: '',
    unit_price: '',
    date_code: '',
});
const upload = useForm<{ file: File | null }>({ file: null });
const fileInput = ref<HTMLInputElement | null>(null);

const submit = () =>
    form.post('/my-stock', {
        preserveScroll: true,
        onSuccess: () => form.reset(),
    });

const submitFile = () =>
    upload.post('/my-stock/import', {
        preserveScroll: true,
        onSuccess: () => {
            upload.reset();
            if (fileInput.value) fileInput.value.value = '';
        },
    });

const fields = [
    { key: 'part_number', label: 'Part number', type: 'text', required: true },
    {
        key: 'manufacturer',
        label: 'Manufacturer',
        type: 'text',
        required: true,
    },
    { key: 'quantity', label: 'Quantity', type: 'number', required: true },
    {
        key: 'unit_price',
        label: 'Unit price (USD)',
        type: 'number',
        required: true,
    },
    { key: 'date_code', label: 'Date code', type: 'text', required: false },
] as const;
</script>

<template>
    <Head title="My Stock" />

    <div class="flex flex-col gap-6 p-4 sm:p-6 lg:p-8">
        <div>
            <h1 class="text-2xl font-semibold text-foreground">My Stock</h1>
            <p class="mt-1 text-sm text-muted-foreground">
                Each line is reviewed before it is listed. Your company name is
                never shown to buyers.
            </p>
        </div>

        <form
            class="grid gap-4 rounded-xl border border-border bg-card p-5 sm:grid-cols-3 lg:grid-cols-6"
            @submit.prevent="submit"
        >
            <label
                v-for="field in fields"
                :key="field.key"
                class="text-xs font-semibold text-foreground"
            >
                {{ field.label }}
                <input
                    v-model="form[field.key]"
                    :type="field.type"
                    :required="field.required"
                    :step="field.key === 'unit_price' ? '0.0001' : undefined"
                    min="0"
                    class="mt-1.5 w-full rounded-md border border-input bg-background px-3 py-2 text-sm font-normal"
                />
                <span
                    v-if="form.errors[field.key]"
                    class="mt-1 block text-destructive"
                    >{{ form.errors[field.key] }}</span
                >
            </label>
            <button
                type="submit"
                :disabled="form.processing"
                class="self-end rounded-md bg-brand px-4 py-2 text-sm font-semibold text-brand-foreground disabled:opacity-60"
            >
                Add line
            </button>
        </form>

        <form
            class="rounded-xl border border-border bg-card p-5"
            @submit.prevent="submitFile"
        >
            <p class="text-sm font-semibold text-foreground">
                Upload a CSV (up to 500 rows)
            </p>
            <p class="mt-1 font-mono text-xs text-muted-foreground">
                part_number,manufacturer,quantity,unit_price,date_code
            </p>
            <div class="mt-3 flex flex-wrap items-center gap-3">
                <input
                    ref="fileInput"
                    type="file"
                    accept=".csv,.txt"
                    required
                    class="text-sm"
                    @change="
                        upload.file =
                            ($event.target as HTMLInputElement).files?.[0] ??
                            null
                    "
                />
                <button
                    type="submit"
                    :disabled="upload.processing"
                    class="rounded-md bg-brand px-4 py-2 text-sm font-semibold text-brand-foreground disabled:opacity-60"
                >
                    Upload
                </button>
            </div>
            <p v-if="upload.errors.file" class="mt-2 text-xs text-destructive">
                {{ upload.errors.file }}
            </p>
        </form>

        <div class="overflow-x-auto rounded-xl border border-border bg-card">
            <table class="w-full text-left text-sm">
                <thead
                    class="border-b border-border text-xs text-muted-foreground uppercase"
                >
                    <tr>
                        <th class="px-5 py-3">Part</th>
                        <th class="px-5 py-3 text-right">Qty</th>
                        <th class="px-5 py-3 text-right">Unit price</th>
                        <th class="px-5 py-3">Date code</th>
                        <th class="px-5 py-3">Status</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border">
                    <tr v-for="row in submissions" :key="row.id">
                        <td class="px-5 py-3">
                            <span class="font-mono font-semibold">{{
                                row.part_number
                            }}</span>
                            <span class="block text-xs text-muted-foreground">{{
                                row.manufacturer
                            }}</span>
                        </td>
                        <td class="px-5 py-3 text-right tabular-nums">
                            {{ formatNumber(row.quantity) }}
                        </td>
                        <td class="px-5 py-3 text-right tabular-nums">
                            {{ formatMoney(row.unit_price) }}
                        </td>
                        <td class="px-5 py-3">{{ row.date_code ?? '—' }}</td>
                        <td class="px-5 py-3">
                            {{ statusLabels[row.status] }}
                        </td>
                    </tr>
                    <tr v-if="!submissions.length">
                        <td
                            colspan="5"
                            class="px-5 py-8 text-center text-muted-foreground"
                        >
                            Nothing uploaded yet.
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</template>
