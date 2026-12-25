<script setup>
import { Head, Link } from '@inertiajs/vue3';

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

    <main class="mx-auto max-w-5xl px-6 py-10 space-y-6">
        <div class="flex flex-wrap items-start justify-between gap-4 border-b pb-5">
            <div>
                <p class="text-xs uppercase tracking-wider text-gray-500">
                    {{ part.manufacturer || 'Manufacturer not specified' }}
                </p>
                <h1 class="text-3xl font-semibold tracking-tight">{{ part.mpn }}</h1>
            </div>

            <Link
                :href="`/rfq?part=${encodeURIComponent(part.mpn)}`"
                class="rounded-md bg-amber-500 px-4 py-2 text-sm font-semibold text-slate-950 hover:bg-amber-400"
            >
                Request a quote
            </Link>
        </div>

        <section class="rounded-lg border p-5 space-y-2">
            <h2 class="text-lg font-medium">Engineering &amp; Lifecycle Notes</h2>
            <p class="text-sm text-gray-700">
                {{ part.engineering_summary || 'This part is not in our catalog yet. Request a quote and we will check sourcing and replacement options.' }}
            </p>
            <p v-if="part.pcn_eol_notes" class="text-sm text-amber-800">
                PCN / EOL: {{ part.pcn_eol_notes }}
            </p>
        </section>

        <section class="rounded-lg border p-5 space-y-3">
            <h2 class="text-lg font-medium">Pin-to-Pin Replacements</h2>
            <div v-if="part.pin_to_pin_replacements.length" class="grid gap-3 sm:grid-cols-2">
                <div
                    v-for="alt in part.pin_to_pin_replacements"
                    :key="alt.mpn"
                    class="rounded border p-3 text-sm"
                >
                    <div class="font-semibold">{{ alt.mpn }}</div>
                    <div class="text-gray-500">{{ alt.manufacturer }}</div>
                    <p v-if="alt.delta_notes" class="mt-1 text-gray-700">{{ alt.delta_notes }}</p>
                </div>
            </div>
            <p v-else class="text-sm text-gray-500">
                No verified drop-in replacements are listed for this part yet.
            </p>
        </section>
    </main>
</template>