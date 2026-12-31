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
        unit_price: string | null;
        date_code: string | null;
        status: string;
    }>;
}>();

const statusLabels: Record<string, string> = {
    pending: 'In review',
    approved: 'Approved',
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

const dragging = ref(false);

const selectFile = (file: File | null) => {
    upload.clearErrors();
    upload.file = null;

    if (!file) return;

    if (!/\.(xlsx|csv|txt)$/i.test(file.name)) {
        upload.setError('file', 'Please select an Excel or CSV file.');
        return;
    }

    if (file.size > 2 * 1024 * 1024) {
        upload.setError('file', 'Maximum file size is 2 MB.');
        return;
    }

    upload.file = file;
};

const removeFile = () => {
    upload.reset();
    upload.clearErrors();
    if (fileInput.value) fileInput.value.value = '';
};

const dropFile = (event: DragEvent) => {
    dragging.value = false;
    if (upload.processing) return;
    if (fileInput.value) fileInput.value.value = '';
    selectFile(event.dataTransfer?.files?.[0] ?? null);
};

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
        label: 'Unit price (USD, optional)',
        type: 'number',
        required: false,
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
                Each line is reviewed before approval. Unpriced stock is
                retained for sourcing. Your company name is never shown to
                buyers.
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
            class="rounded-xl border border-border bg-card p-4"
            @submit.prevent="submitFile"
        >
            <h2 class="text-lg font-semibold text-foreground">
                Bulk Inventory Upload
            </h2>

            <p class="mt-1 text-sm text-muted-foreground">
                Upload your existing inventory spreadsheet. Column names are
                detected automatically.
            </p>

            <div
                class="mt-3 flex flex-wrap items-center justify-center gap-3 rounded-lg border border-dashed p-3 transition-colors"
                :class="
                    dragging
                        ? 'border-brand bg-brand/10'
                        : 'border-muted-foreground/40 bg-background'
                "
                @dragover.prevent="dragging = true"
                @dragleave.prevent="dragging = false"
                @drop.prevent="dropFile"
            >
                <svg
                    class="h-7 w-7 shrink-0 text-brand"
                    viewBox="0 0 24 24"
                    fill="none"
                    stroke="currentColor"
                    stroke-width="1.5"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                    aria-hidden="true"
                >
                    <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4" />
                    <path d="m17 8-5-5-5 5" />
                    <path d="M12 3v12" />
                </svg>

                <p class="font-semibold text-foreground">
                    Drop your inventory file here
                </p>

                <p class="mt-1 text-sm text-muted-foreground">or</p>

                <input
                    ref="fileInput"
                    type="file"
                    accept=".xlsx,.csv,.txt"
                    class="hidden"
                    @change="
                        selectFile(
                            ($event.target as HTMLInputElement).files?.[0] ??
                                null,
                        )
                    "
                />

                <button
                    type="button"
                    :disabled="upload.processing"
                    class="rounded-md bg-brand px-4 py-2 text-sm font-semibold text-brand-foreground disabled:opacity-50"
                    @click="fileInput?.click()"
                >
                    Browse Files
                </button>

                <p class="w-full text-center text-xs text-muted-foreground">
                    Excel (.xlsx), CSV or TXT | Max 2 MB | Up to 500 rows
                </p>
            </div>

            <div
                v-if="upload.file"
                class="mt-4 flex flex-wrap items-center justify-between gap-3 rounded-lg border border-border bg-background p-4"
            >
                <div class="min-w-0">
                    <p class="text-xs text-muted-foreground">Selected file</p>
                    <p class="text-sm font-semibold break-all text-foreground">
                        {{ upload.file.name }}
                    </p>
                    <p class="text-xs text-muted-foreground">
                        {{ (upload.file.size / 1024).toFixed(1) }} KB
                    </p>
                </div>

                <button
                    type="button"
                    :disabled="upload.processing"
                    class="rounded-md border border-border px-3 py-2 text-sm text-destructive"
                    @click="removeFile"
                >
                    Remove
                </button>
            </div>

            <p
                v-if="upload.errors.file"
                role="alert"
                class="mt-3 rounded-lg border border-destructive/30 bg-destructive/10 p-3 text-sm text-destructive"
            >
                {{ upload.errors.file }}
            </p>

            <div v-if="upload.progress" class="mt-4">
                <div
                    class="mb-2 flex justify-between text-xs text-muted-foreground"
                >
                    <span>Uploading inventory...</span>
                    <span>{{ upload.progress.percentage }}%</span>
                </div>
                <div class="h-2 overflow-hidden rounded-full bg-muted">
                    <div
                        class="h-full rounded-full bg-brand transition-all"
                        :style="{ width: `${upload.progress.percentage}%` }"
                    ></div>
                </div>
            </div>

            <div class="mt-2 text-xs leading-relaxed text-muted-foreground">
                <p>
                    <strong>Required:</strong> Part number, manufacturer and
                    quantity.
                </p>
                <p>
                    <strong>Optional:</strong> Unit price (USD) and date code.
                </p>
                <p class="mt-1">
                    All submitted inventory is subject to admin approval.
                </p>
            </div>

            <button
                type="submit"
                :disabled="!upload.file || upload.processing"
                class="mt-3 rounded-md bg-brand px-5 py-2 text-sm font-semibold text-brand-foreground disabled:cursor-not-allowed disabled:opacity-50"
            >
                {{
                    upload.processing
                        ? 'Processing inventory...'
                        : 'Upload Inventory'
                }}
            </button>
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
                            {{
                                row.unit_price === null
                                    ? 'Request Price'
                                    : formatMoney(row.unit_price)
                            }}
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
