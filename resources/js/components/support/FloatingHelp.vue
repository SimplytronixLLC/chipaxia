<script setup lang="ts">
import { ref, watch } from 'vue';
import { usePage } from '@inertiajs/vue3';
import HelpChat from './HelpChat.vue';
const open = ref(false);
const page = usePage();
watch(
    () => page.url,
    () => {
        open.value = false;
    },
);
</script>
<template>
    <Teleport to="body"
        ><div
            v-if="!page.url.startsWith('/help/assistant')"
            class="fixed right-4 bottom-4 z-40"
            @keydown.esc="open = false"
        >
            <section
                v-if="open"
                class="mb-2 max-h-[80vh] w-[min(24rem,calc(100vw-2rem))] overflow-y-auto rounded-xl border bg-background p-4 text-foreground shadow-xl"
                aria-label="Help assistant"
            >
                <div class="mb-3 flex items-center justify-between">
                    <h2 class="font-semibold">Chipaxia Help</h2>
                    <button
                        aria-label="Close help"
                        class="rounded border px-2"
                        @click="open = false"
                    >
                        Close
                    </button>
                </div>
                <HelpChat />
            </section>
            <button
                :aria-expanded="open"
                class="ml-auto block rounded-full bg-primary px-5 py-3 text-primary-foreground shadow-lg"
                @click="open = !open"
            >
                {{ open ? 'Hide help' : 'Help & Support' }}
            </button>
        </div></Teleport
    >
</template>
