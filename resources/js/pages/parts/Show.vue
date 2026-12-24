<script setup>
import { Head } from '@inertiajs/vue3';

const props = defineProps({
    part: { type: Object, required: true },
    seo: { type: Object, required: true },
});
</script>

<template>
    <Head :title="`${part.mpn} — Chipaxia`">
        <meta name="robots" :content="seo.robots" />
        <link rel="canonical" :href="seo.canonical" />
    </Head>

    <main class="mx-auto max-w-5xl space-y-6 px-6 py-10">
        <div
            class="flex flex-wrap items-start justify-between gap-4 border-b pb-5"
        >
            <div>
                <p class="text-xs tracking-wider text-gray-500 uppercase">
                    {{ part.manufacturer || 'Manufacturer Pending' }}
                </p>
                <h1 class="text-3xl font-semibold tracking-tight">
                    {{ part.mpn }}
                </h1>
            </div>

            <div class="flex items-center gap-2 text-xs font-medium">
                <span class="rounded bg-gray-100 px-2.5 py-1 text-gray-800">
                    Enrichment: {{ part.status }}
                </span>
                <span
                    class="rounded px-2.5 py-1"
                    :class="
                        seo.is_indexable
                            ? 'bg-emerald-100 text-emerald-900'
                            : 'bg-amber-100 text-amber-900'
                    "
                >
                    {{ seo.robots }}
                </span>
            </div>
        </div>

        <section class="space-y-2 rounded-lg border p-5">
            <h2 class="text-lg font-medium">
                Engineering &amp; Lifecycle Notes
            </h2>
            <p class="text-sm text-gray-700">
                {{
                    part.engineering_summary ||
                    'On-demand datasheet extraction queued. Check back shortly for verified EOL/PCN notes and pin-to-pin deltas.'
                }}
            </p>
            <p v-if="part.pcn_eol_notes" class="text-sm text-amber-800">
                PCN / EOL: {{ part.pcn_eol_notes }}
            </p>
        </section>

        <section class="space-y-3 rounded-lg border p-5">
            <h2 class="text-lg font-medium">Pin-to-Pin Replacements</h2>
            <div
                v-if="part.pin_to_pin_replacements.length"
                class="grid gap-3 sm:grid-cols-2"
            >
                <div
                    v-for="alt in part.pin_to_pin_replacements"
                    :key="alt.mpn"
                    class="rounded border p-3 text-sm"
                >
                    <div class="font-semibold">{{ alt.mpn }}</div>
                    <div class="text-gray-500">{{ alt.manufacturer }}</div>
                    <p v-if="alt.delta_notes" class="mt-1 text-gray-700">
                        {{ alt.delta_notes }}
                    </p>
                </div>
            </div>
            <p v-else class="text-sm text-gray-500">
                No verified drop-in alternates indexed yet. Submit an RFQ to
                trigger brokerage sourcing.
            </p>
        </section>
    </main>
</template>
