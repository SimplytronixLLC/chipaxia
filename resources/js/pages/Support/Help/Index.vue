<script setup lang="ts">
import AppLayout from '@/layouts/AppLayout.vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { ref } from 'vue';
const props = defineProps<{
    articles: {
        data: { id: number; title: string; category: string; body: string }[];
        prev_page_url: string | null;
        next_page_url: string | null;
    };
    filters: { q?: string; category?: string };
    categories: string[];
}>();
const q = ref(props.filters.q ?? '');
const category = ref(props.filters.category ?? '');
function search() {
    router.get(
        '/help',
        { q: q.value, category: category.value },
        { preserveState: true },
    );
}
</script>
<template>
    <Head title="Help Centre" /><AppLayout
        ><div class="mx-auto w-full max-w-5xl space-y-5 p-6">
            <h1 class="text-3xl font-semibold">Help Centre</h1>
            <p class="text-muted-foreground">
                Find guidance for your Chipaxia workspace.
            </p>
            <div class="flex flex-wrap gap-3">
                <Link
                    class="rounded bg-primary px-4 py-2 text-primary-foreground"
                    href="/help/assistant"
                    >Ask Help Assistant</Link
                ><Link
                    class="rounded border px-4 py-2"
                    href="/support/tickets/create"
                    >Contact support</Link
                >
            </div>
            <form class="flex flex-wrap gap-2" @submit.prevent="search">
                <input
                    v-model="q"
                    maxlength="200"
                    aria-label="Search articles"
                    placeholder="Search articles"
                    class="min-w-0 flex-1 rounded border bg-background p-2"
                /><select
                    v-model="category"
                    aria-label="Category"
                    class="rounded border bg-background p-2"
                >
                    <option value="">All categories</option>
                    <option v-for="c in categories" :key="c">
                        {{ c }}
                    </option></select
                ><button class="rounded border px-4">Search</button>
            </form>
            <div v-if="!articles.data.length">No matching articles.</div>
            <Link
                v-for="a in articles.data"
                :key="a.id"
                :href="`/help/articles/${a.id}`"
                class="block rounded-lg border p-4 hover:bg-muted"
                ><div class="text-xs text-muted-foreground">
                    {{ a.category }}
                </div>
                <h2 class="font-semibold">{{ a.title }}</h2>
                <p class="line-clamp-2 text-sm text-muted-foreground">
                    {{ a.body }}
                </p></Link
            >
            <div class="flex gap-4">
                <Link
                    v-if="articles.prev_page_url"
                    :href="articles.prev_page_url"
                    >Previous</Link
                ><Link
                    v-if="articles.next_page_url"
                    :href="articles.next_page_url"
                    >Next</Link
                >
            </div>
        </div></AppLayout
    >
</template>
