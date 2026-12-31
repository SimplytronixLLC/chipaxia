<script setup lang="ts">
import AppLayout from '@/layouts/AppLayout.vue';
import { Head, Link } from '@inertiajs/vue3';
defineProps<{
    article: {
        title: string;
        category: string;
        body: string;
        destination: string | null;
    };
}>();
</script>
<template>
    <Head :title="article.title" /><AppLayout
        ><article class="mx-auto w-full max-w-3xl space-y-5 p-6">
            <Link href="/help" class="text-sm underline"
                >Back to Help Centre</Link
            >
            <p class="text-muted-foreground">{{ article.category }}</p>
            <h1 class="text-3xl font-semibold">{{ article.title }}</h1>
            <p class="break-words whitespace-pre-wrap">{{ article.body }}</p>
            <div class="flex flex-wrap gap-4">
                <Link
                    v-if="article.destination"
                    :href="article.destination"
                    class="rounded bg-primary px-4 py-2 text-primary-foreground"
                    >Open feature</Link
                ><Link
                    href="/support/tickets/create"
                    class="rounded border px-4 py-2"
                    >Still need help?</Link
                >
            </div>
        </article></AppLayout
    >
</template>
