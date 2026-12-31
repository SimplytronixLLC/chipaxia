<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { ref, watch } from 'vue';
import { Search, ChevronRight } from '@lucide/vue';
import Shell from './Shell.vue';
const props = defineProps<{
    modules: { key: string; label: string }[];
    module: string;
    label: string;
    columns: string[];
    q: string;
    records: {
        data: Record<string, string | number | boolean | null>[];
        prev_page_url: string | null;
        next_page_url: string | null;
    };
}>();
const search = ref(props.q);
const expanded = ref<string | null>(null);
watch(
    () => props.q,
    (v) => (search.value = v),
);
watch(
    () => props.records,
    () => (expanded.value = null),
);
function submit() {
    router.get(
        '/mobile-admin/modules/' + props.module,
        { q: search.value },
        { preserveScroll: true },
    );
}
function format(
    key: string,
    value: string | number | boolean | null | undefined,
) {
    if (value == null) return '—';
    if (key.endsWith('_cents')) return '$' + (Number(value) / 100).toFixed(2);
    return String(value);
}
function primary(record: Record<string, string | number | boolean | null>) {
    const key = props.columns[0];
    return key ? format(key, record[key]) : '#' + record.id;
}
function secondary(record: Record<string, string | number | boolean | null>) {
    return props.columns
        .slice(1, 3)
        .filter((k) => record[k] != null)
        .map((k) => format(k, record[k]))
        .join(' · ');
}
</script>
<template>
    <Head :title="label" /><Shell :modules="modules"
        ><div class="space-y-5">
            <div>
                <h1 class="text-3xl font-bold tracking-tight">{{ label }}</h1>
                <p class="mt-1 text-xs text-zinc-500 dark:text-zinc-400">
                    Read-only monitoring
                </p>
            </div>
            <form
                class="flex items-center gap-2 rounded-xl bg-white px-3 dark:bg-zinc-900"
                @submit.prevent="submit"
            >
                <Search class="size-4 shrink-0 text-zinc-500" /><input
                    v-model="search"
                    maxlength="100"
                    :aria-label="'Search ' + label"
                    placeholder="Search"
                    class="min-h-12 min-w-0 flex-1 bg-transparent text-base outline-none"
                /><button
                    type="submit"
                    class="min-h-11 text-sm font-semibold text-blue-700 dark:text-blue-400"
                >
                    Search
                </button>
            </form>
            <div
                v-if="!records.data.length"
                class="py-12 text-center text-sm text-zinc-500"
            >
                No matching records.
            </div>
            <div v-else class="ios-group">
                <div
                    v-for="record in records.data"
                    :key="String(record.id)"
                    class="border-b border-black/10 last:border-b-0 dark:border-white/10"
                >
                    <button
                        type="button"
                        class="ios-row w-full"
                        :aria-expanded="expanded === String(record.id)"
                        @click="
                            expanded =
                                expanded === String(record.id)
                                    ? null
                                    : String(record.id)
                        "
                    >
                        <span class="min-w-0 flex-1"
                            ><span class="block truncate font-medium">{{
                                primary(record)
                            }}</span
                            ><span
                                class="mt-1 block truncate text-xs text-zinc-500 dark:text-zinc-400"
                                >{{
                                    secondary(record) || '#' + record.id
                                }}</span
                            ></span
                        ><ChevronRight
                            class="size-4 shrink-0 text-zinc-400 transition-transform"
                            :class="
                                expanded === String(record.id)
                                    ? 'rotate-90'
                                    : ''
                            "
                        />
                    </button>
                    <dl
                        v-if="expanded === String(record.id)"
                        class="space-y-3 border-t border-black/5 px-4 py-4 text-sm dark:border-white/10"
                    >
                        <div class="flex justify-between gap-4">
                            <dt class="text-zinc-500">Record ID</dt>
                            <dd>{{ record.id }}</dd>
                        </div>
                        <div
                            v-for="column in columns"
                            :key="column"
                            class="flex justify-between gap-4"
                        >
                            <dt
                                class="max-w-[45%] shrink-0 text-zinc-500 capitalize dark:text-zinc-400"
                            >
                                {{ column.replaceAll('_', ' ') }}
                            </dt>
                            <dd class="min-w-0 text-right break-words">
                                {{ format(column, record[column]) }}
                            </dd>
                        </div>
                    </dl>
                </div>
            </div>
            <div
                class="flex justify-between text-sm font-medium text-blue-700 dark:text-blue-400"
            >
                <Link
                    v-if="records.prev_page_url"
                    :href="records.prev_page_url"
                    class="px-2 py-3"
                    >Previous</Link
                ><Link
                    v-if="records.next_page_url"
                    :href="records.next_page_url"
                    class="ml-auto px-2 py-3"
                    >Next</Link
                >
            </div>
        </div></Shell
    >
</template>
