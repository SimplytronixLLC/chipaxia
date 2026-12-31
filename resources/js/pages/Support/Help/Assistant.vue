<script setup lang="ts">
import AppLayout from '@/layouts/AppLayout.vue';
import HelpChat from '@/components/support/HelpChat.vue';
import { Head, Link } from '@inertiajs/vue3';
</script>
<template>
    <Head title="Help Assistant" /><AppLayout
        ><div class="mx-auto w-full max-w-3xl space-y-4 p-6">
            <Link href="/help" class="underline">Help Centre</Link>
            <h1 class="text-3xl font-semibold">Help Assistant</h1>
            <HelpChat /></div
    ></AppLayout>
</template>
