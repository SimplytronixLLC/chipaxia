<script setup lang="ts">
import { ref } from 'vue';
import { Link } from '@inertiajs/vue3';
type Article = {
    id: number;
    title: string;
    body: string;
    destination: string | null;
};
type Turn = { question: string; answer: string; articles: Article[] };
const question = ref('');
const turns = ref<Turn[]>([]);
const busy = ref(false);
const error = ref('');
async function ask() {
    const q = question.value.trim();
    if (!q || busy.value) return;
    busy.value = true;
    error.value = '';
    try {
        const token = document.cookie
            .split('; ')
            .find((c) => c.startsWith('XSRF-TOKEN='))
            ?.slice(11);
        const response = await fetch('/help/assistant', {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-XSRF-TOKEN': decodeURIComponent(token ?? ''),
            },
            body: JSON.stringify({ question: q }),
        });
        if (!response.ok) throw new Error();
        const result = await response.json();
        turns.value.push({
            question: q,
            answer: result.answer,
            articles: result.articles,
        });
        if (turns.value.length > 20) turns.value.shift();
        question.value = '';
    } catch {
        error.value = 'Unable to retrieve help. Try again or contact support.';
    } finally {
        busy.value = false;
    }
}
</script>
<template>
    <div class="space-y-3">
        <p class="text-sm text-muted-foreground">
            Ask about navigation or workflows. This assistant searches approved
            help articles; it cannot check live orders or payments. Do not enter
            confidential information.
        </p>
        <div class="max-h-[45vh] space-y-3 overflow-y-auto" aria-live="polite">
            <div v-for="(t, i) in turns" :key="i" class="space-y-2">
                <p class="rounded bg-muted p-3 text-sm break-words">
                    {{ t.question }}
                </p>
                <p class="text-sm">{{ t.answer }}</p>
                <div
                    v-for="a in t.articles"
                    :key="a.id"
                    class="space-y-2 rounded border p-3 text-sm"
                >
                    <Link
                        :href="`/help/articles/${a.id}`"
                        class="font-semibold underline"
                        >{{ a.title }}</Link
                    >
                    <p class="line-clamp-4 break-words whitespace-pre-wrap">
                        {{ a.body }}
                    </p>
                    <Link
                        v-if="a.destination"
                        :href="a.destination"
                        class="underline"
                        >Open feature</Link
                    >
                </div>
            </div>
        </div>
        <form class="flex gap-2" @submit.prevent="ask">
            <input
                v-model="question"
                maxlength="1000"
                aria-label="Your question"
                placeholder="How do I submit an RFQ?"
                class="min-w-0 flex-1 rounded border bg-background p-2"
            /><button
                :disabled="busy || !question.trim()"
                class="rounded bg-primary px-3 text-primary-foreground disabled:opacity-50"
            >
                {{ busy ? 'Searching…' : 'Ask' }}
            </button>
        </form>
        <p v-if="error" role="alert" class="text-sm text-destructive">
            {{ error }}
        </p>
        <Link href="/support/tickets/create" class="text-sm underline"
            >Create a support ticket</Link
        >
    </div>
</template>
