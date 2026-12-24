<script setup lang="ts">
import { computed, onMounted, onUnmounted, ref } from 'vue';
import { formatMoney, formatNumber } from '@/lib/labels';

type Row = Record<string, any>;

const props = defineProps<{ partId: number }>();
const emit = defineEmits<{ close: [] }>();

const data = ref<{
    part: Row;
    offers: Row[];
    replacements: Row[];
    logs: Row[];
    requests: Row[];
    watchers: number;
} | null>(null);
const failed = ref(false);

const onKey = (event: KeyboardEvent) => {
    if (event.key === 'Escape') {
        emit('close');
    }
};

onMounted(async () => {
    window.addEventListener('keydown', onKey);

    try {
        const response = await fetch(`/admin/parts/${props.partId}/details`, {
            headers: { Accept: 'application/json' },
        });

        if (response.ok) {
            data.value = await response.json();
        } else {
            failed.value = true;
        }
    } catch {
        failed.value = true;
    }
});

onUnmounted(() => window.removeEventListener('keydown', onKey));

// Shown separately, so left out of the field list.
const separate = ['image_url', 'datasheet_url', 'specifications'];

const label = (key: string) =>
    key.replaceAll('_', ' ').replace(/^./, (c) => c.toUpperCase());

const show = (value: unknown) => {
    if (value === null || value === undefined || value === '') {
        return '—';
    }

    if (typeof value === 'boolean') {
        return value ? 'Yes' : 'No';
    }

    return String(value);
};

const fields = computed(() =>
    Object.entries(data.value?.part ?? {})
        // rohs_compliant defaults to true, so only rohs_status is meaningful.
        .filter(([key]) => ![...separate, 'rohs_compliant'].includes(key))
        .map(([key, value]) => [label(key), show(value)]),
);

const specs = computed(() =>
    Object.entries(data.value?.part.specifications ?? {}),
);

const isWebLink = (url: unknown) =>
    typeof url === 'string' && /^https?:\/\//i.test(url);
</script>

<template>
    <div
        class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/60 p-4"
        @click.self="emit('close')"
    >
        <div
            role="dialog"
            aria-modal="true"
            class="max-h-[90vh] w-full max-w-4xl overflow-y-auto rounded-xl border border-slate-200 bg-white text-slate-950 shadow-xl"
        >
            <div
                class="sticky top-0 flex items-center justify-between gap-4 border-b border-slate-200 bg-white px-6 py-4"
            >
                <div>
                    <h2 class="font-mono text-lg font-semibold">
                        {{ data?.part.part_number ?? 'Part details' }}
                    </h2>
                    <p class="text-xs text-slate-500">
                        {{ data?.part.manufacturer }}
                    </p>
                </div>
                <button
                    type="button"
                    class="rounded-md border border-slate-300 px-3 py-1.5 text-xs font-semibold hover:bg-slate-50"
                    @click="emit('close')"
                >
                    Close
                </button>
            </div>

            <p v-if="failed" class="p-6 text-sm text-red-600">
                Could not load this part.
            </p>
            <p v-else-if="!data" class="p-6 text-sm text-slate-500">Loading…</p>

            <div v-else class="space-y-6 p-6">
                <div class="flex flex-wrap items-start gap-4">
                    <img
                        v-if="isWebLink(data.part.image_url)"
                        :src="data.part.image_url"
                        :alt="data.part.part_number"
                        class="h-40 w-52 rounded-lg border border-slate-200 object-contain p-2"
                    />
                    <div class="flex flex-col gap-2 text-sm">
                        <a
                            v-if="isWebLink(data.part.datasheet_url)"
                            :href="data.part.datasheet_url"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="font-semibold text-amber-700 hover:underline"
                        >
                            Open datasheet
                        </a>
                        <a
                            :href="`/catalog/${data.part.id}`"
                            target="_blank"
                            class="font-semibold text-amber-700 hover:underline"
                        >
                            View public page
                        </a>
                        <span class="text-xs text-slate-500">
                            On {{ data.watchers }} watchlist(s)
                        </span>
                    </div>
                </div>

                <section>
                    <h3 class="mb-2 text-sm font-semibold">Part record</h3>
                    <dl class="grid gap-x-6 sm:grid-cols-2">
                        <div
                            v-for="[key, value] in fields"
                            :key="key"
                            class="grid grid-cols-2 gap-3 border-b border-slate-100 py-1.5 text-sm"
                        >
                            <dt class="text-slate-500">{{ key }}</dt>
                            <dd class="break-words">{{ value }}</dd>
                        </div>
                    </dl>
                </section>

                <section>
                    <h3 class="mb-2 text-sm font-semibold">Specifications</h3>
                    <p v-if="!specs.length" class="text-sm text-slate-500">
                        None stored for this part.
                    </p>
                    <dl v-else class="grid gap-x-6 sm:grid-cols-2">
                        <div
                            v-for="[key, value] in specs"
                            :key="key"
                            class="grid grid-cols-2 gap-3 border-b border-slate-100 py-1.5 text-sm"
                        >
                            <dt class="text-slate-500">{{ key }}</dt>
                            <dd class="break-words">{{ value }}</dd>
                        </div>
                    </dl>
                </section>

                <section>
                    <h3 class="mb-2 text-sm font-semibold">
                        Surplus lots ({{ data.offers.length }})
                    </h3>
                    <p
                        v-for="offer in data.offers"
                        :key="offer.id"
                        class="border-b border-slate-100 py-1.5 text-sm"
                    >
                        <span class="font-mono">{{ offer.lot_code }}</span> ·
                        {{ offer.supplier_code }} ·
                        {{ formatNumber(offer.quantity) }} pcs ·
                        {{ formatMoney(offer.unit_price) }} · date code
                        {{ show(offer.date_code) }} ·
                        {{ offer.is_active ? 'Listed' : 'Hidden' }} ·
                        {{ offer.is_verified ? 'Verified' : 'Unverified' }}
                    </p>
                    <p
                        v-if="!data.offers.length"
                        class="text-sm text-slate-500"
                    >
                        None.
                    </p>
                </section>

                <section>
                    <h3 class="mb-2 text-sm font-semibold">
                        Cross-references ({{ data.replacements.length }})
                    </h3>
                    <p
                        v-for="item in data.replacements"
                        :key="item.id"
                        class="border-b border-slate-100 py-1.5 text-sm"
                    >
                        <span class="font-mono">{{
                            item.original_part?.part_number
                        }}</span>
                        →
                        <span class="font-mono">{{
                            item.replacement_part?.part_number
                        }}</span>
                        · {{ label(item.compatibility) }} ·
                        {{ label(item.confidence) }} · {{ item.summary }}
                    </p>
                    <p
                        v-if="!data.replacements.length"
                        class="text-sm text-slate-500"
                    >
                        None.
                    </p>
                </section>

                <section>
                    <h3 class="mb-2 text-sm font-semibold">
                        Sourcing log ({{ data.logs.length }})
                    </h3>
                    <p
                        v-for="log in data.logs"
                        :key="log.id"
                        class="border-b border-slate-100 py-1.5 text-sm"
                    >
                        {{ log.created_at.slice(0, 10) }} ·
                        {{ log.vendor_name }} · {{ label(log.channel) }} ·
                        {{ label(log.status) }} · qty
                        {{ show(log.quoted_qty) }} ·
                        {{ formatMoney(log.unit_price) }}
                        <span v-if="log.notes" class="text-slate-500">
                            · {{ log.notes }}
                        </span>
                    </p>
                    <p v-if="!data.logs.length" class="text-sm text-slate-500">
                        None.
                    </p>
                </section>

                <section>
                    <h3 class="mb-2 text-sm font-semibold">
                        Sourcing requests ({{ data.requests.length }})
                    </h3>
                    <p
                        v-for="request in data.requests"
                        :key="request.id"
                        class="border-b border-slate-100 py-1.5 text-sm"
                    >
                        <span class="font-mono">{{ request.reference }}</span> ·
                        {{ request.company }} · {{ request.contact_email }} ·
                        qty {{ formatNumber(request.quantity) }} ·
                        {{ label(request.status) }}
                    </p>
                    <p
                        v-if="!data.requests.length"
                        class="text-sm text-slate-500"
                    >
                        None.
                    </p>
                </section>
            </div>
        </div>
    </div>
</template>
