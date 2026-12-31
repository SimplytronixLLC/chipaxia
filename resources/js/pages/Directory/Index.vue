<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';

type Group = { name: string; total: number; url: string };
type Part = {
    id: number;
    part_number: string;
    manufacturer: string;
    category: string | null;
    description: string | null;
};
type Listing<T> = {
    data: T[];
    total: number;
    current_page: number;
    last_page: number;
    prev_page_url: string | null;
    next_page_url: string | null;
};
const props = defineProps<{
    type: 'manufacturers' | 'categories';
    name: string | null;
    groups: Listing<Group> | null;
    parts: Listing<Part> | null;
    filters?: { q: string; sort: string };
}>();
const q = ref(props.filters?.q ?? '');
const sort = ref(props.filters?.sort ?? 'az');
watch(
    () => props.filters,
    (filters) => {
        q.value = filters?.q ?? '';
        sort.value = filters?.sort ?? 'az';
    },
);
const apply = () =>
    router.get(
        '/directory/' + props.type,
        {
            q: q.value.trim() || undefined,
            sort: sort.value === 'az' ? undefined : sort.value,
        },
        { preserveScroll: true },
    );
const reset = () => {
    q.value = '';
    sort.value = 'az';
    apply();
};
const heading = computed(
    () =>
        props.name ??
        (props.type === 'manufacturers' ? 'Manufacturers' : 'Categories'),
);
const listing = computed(() => props.groups ?? props.parts);
</script>

<template>
    <section class="border-b border-border bg-panel/60">
        <div class="mx-auto max-w-7xl px-4 py-10 sm:px-6">
            <nav
                aria-label="Breadcrumb"
                class="flex flex-wrap gap-2 text-sm text-muted-foreground"
            >
                <Link href="/" class="hover:text-brand">Home</Link
                ><span>/</span>
                <Link href="/catalog" class="hover:text-brand">Catalog</Link
                ><span>/</span>
                <Link :href="'/directory/' + type" class="hover:text-brand">{{
                    type === 'manufacturers' ? 'Manufacturers' : 'Categories'
                }}</Link>
                <template v-if="name"
                    ><span>/</span><span>{{ name }}</span></template
                >
            </nav>
            <p
                class="mt-5 text-xs font-semibold tracking-[0.18em] text-brand uppercase"
            >
                Component directory
            </p>
            <h1
                class="mt-2 text-3xl font-semibold tracking-tight break-words text-foreground sm:text-4xl"
            >
                {{ heading }}
            </h1>
            <p
                class="mt-3 max-w-3xl text-sm leading-relaxed text-muted-foreground sm:text-base"
            >
                Explore electronic component specifications and sourcing
                options. Stock, pricing and lead times are subject to
                confirmation.
            </p>
            <div class="mt-5 flex flex-wrap gap-3">
                <Link
                    href="/directory/manufacturers"
                    class="rounded-md border border-border bg-card px-4 py-2 text-sm font-medium hover:text-brand"
                    >Manufacturers</Link
                >
                <Link
                    href="/directory/categories"
                    class="rounded-md border border-border bg-card px-4 py-2 text-sm font-medium hover:text-brand"
                    >Categories</Link
                >
                <Link
                    href="/rfq"
                    class="rounded-md bg-brand px-4 py-2 text-sm font-medium text-white"
                    >Request a quote</Link
                >
            </div>
        </div>
    </section>
    <section class="mx-auto max-w-7xl px-4 py-8 sm:px-6">
        <form
            v-if="groups"
            class="mb-6 flex flex-wrap items-end gap-3 rounded-xl border border-border bg-card p-4 shadow-sm"
            @submit.prevent="apply"
        >
            <label class="min-w-0 flex-1 basis-56 text-sm font-medium"
                >Search {{ type }}
                <input
                    v-model="q"
                    maxlength="150"
                    type="search"
                    :placeholder="'Search ' + type + '…'"
                    class="mt-1 w-full rounded-md border border-input bg-background px-3 py-2.5 text-sm"
                />
            </label>
            <label class="text-sm font-medium"
                >Sort by
                <select
                    v-model="sort"
                    class="mt-1 block rounded-md border border-input bg-background px-3 py-2.5 text-sm"
                >
                    <option value="az">Name A–Z</option>
                    <option value="za">Name Z–A</option>
                    <option value="most">Most components</option>
                    <option value="least">Fewest components</option>
                </select>
            </label>
            <button
                type="submit"
                class="rounded-md bg-brand px-4 py-2.5 text-sm font-medium text-white"
            >
                Apply filters
            </button>
            <button
                type="button"
                class="rounded-md border border-border px-4 py-2.5 text-sm"
                @click="reset"
            >
                Reset
            </button>
        </form>
        <p
            v-if="groups && !groups.data.length"
            class="mb-5 rounded-xl border border-border bg-card p-5 text-sm text-muted-foreground"
        >
            No matching {{ type }}. Try another search or reset filters.
        </p>
        <p v-if="listing" class="mb-5 text-sm text-muted-foreground">
            {{ listing.total.toLocaleString('en-US') }}
            {{ groups ? type : 'components' }}
        </p>
        <div v-if="groups" class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            <Link
                v-for="group in groups.data"
                :key="group.name"
                :href="group.url"
                class="rounded-xl border border-border bg-card p-5 shadow-sm transition hover:border-brand"
            >
                <h2 class="font-semibold break-words text-foreground">
                    {{ group.name }}
                </h2>
                <p class="mt-2 text-sm text-muted-foreground">
                    {{ group.total.toLocaleString('en-US') }} parts
                </p>
                <span class="mt-3 block text-sm font-medium text-brand"
                    >Browse components →</span
                >
            </Link>
        </div>
        <div v-if="parts" class="grid gap-4 sm:grid-cols-2">
            <article
                v-for="part in parts.data"
                :key="part.id"
                class="min-w-0 rounded-xl border border-border bg-card p-5 shadow-sm"
            >
                <h2 class="text-lg font-semibold break-words">
                    <Link
                        :href="'/catalog/' + part.id"
                        class="text-brand hover:underline"
                        >{{ part.part_number }}</Link
                    >
                </h2>
                <p class="mt-2 text-sm break-words text-muted-foreground">
                    {{ part.manufacturer }} · {{ part.category }}
                </p>
                <p class="mt-3 text-sm break-words text-foreground">
                    {{ part.description }}
                </p>
                <Link
                    :href="'/catalog/' + part.id"
                    class="mt-4 inline-block text-sm font-medium text-brand"
                    >View component →</Link
                >
            </article>
        </div>
        <nav
            v-if="listing && listing.last_page > 1"
            aria-label="Pagination"
            class="mt-8 flex flex-wrap items-center justify-between gap-3 border-t border-border pt-5 text-sm"
        >
            <Link
                v-if="listing.prev_page_url"
                :href="listing.prev_page_url"
                class="rounded-md border border-border px-4 py-2 hover:text-brand"
                >Previous</Link
            >
            <span v-else />
            <span class="text-muted-foreground"
                >Page {{ listing.current_page }} of
                {{ listing.last_page }}</span
            >
            <Link
                v-if="listing.next_page_url"
                :href="listing.next_page_url"
                class="rounded-md border border-border px-4 py-2 hover:text-brand"
                >Next</Link
            >
            <span v-else />
        </nav>
    </section>
</template>
