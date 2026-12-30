<script setup lang="ts">
import { Download, FileText } from '@lucide/vue';

defineProps<{
    attachment: {
        id: number;
        original_name: string;
        size_bytes: number;
        mime_type: string;
    };
}>();

function formatSize(bytes: number): string {
    if (bytes >= 1024 * 1024) {
        return `${(bytes / (1024 * 1024)).toFixed(1)} MB`;
    }

    if (bytes >= 1024) {
        return `${(bytes / 1024).toFixed(1)} KB`;
    }

    return `${bytes} B`;
}
</script>

<template>
    <a
        :href="`/support/attachments/${attachment.id}/download`"
        :aria-label="`Download ${attachment.original_name}`"
        class="flex min-w-0 items-center gap-3 rounded-lg
               border p-3 transition hover:opacity-80
               focus-visible:outline focus-visible:outline-2"
        download
    >
        <FileText class="size-5 shrink-0 opacity-70" />

        <div class="min-w-0 flex-1">
            <p class="break-all text-sm font-medium">
                {{ attachment.original_name }}
            </p>

            <p class="mt-1 text-xs opacity-70">
                {{ formatSize(attachment.size_bytes) }}
            </p>
        </div>

        <Download class="size-4 shrink-0" />
    </a>
</template>