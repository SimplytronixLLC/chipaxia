<script setup lang="ts">
import { computed, ref } from 'vue';
import {
    Paperclip,
    FileText,
    X,
    Upload,
} from '@lucide/vue';

const props = withDefaults(defineProps<{
    modelValue: File[];
    disabled?: boolean;
    errors?: string[];
    progress?: number | null;
}>(), {
    disabled: false,
    errors: () => [],
    progress: null,
});

const emit = defineEmits<{
    'update:modelValue': [files: File[]];
}>();

const input = ref<HTMLInputElement | null>(null);
const localErrors = ref<string[]>([]);

const maxFiles = 5;
const maxSize = 10 * 1024 * 1024;

const allowedExtensions = [
    'png', 'jpg', 'jpeg', 'pdf', 'txt', 'log',
];

const remaining = computed(
    () => maxFiles - props.modelValue.length
);

function formatSize(bytes: number): string {
    if (bytes >= 1024 * 1024) {
        return `${(bytes / (1024 * 1024)).toFixed(1)} MB`;
    }

    if (bytes >= 1024) {
        return `${(bytes / 1024).toFixed(1)} KB`;
    }

    return `${bytes} B`;
}

function selectFiles(event: Event) {
    const target = event.target as HTMLInputElement;
    const selected = Array.from(target.files ?? []);
    const files = [...props.modelValue];

    localErrors.value = [];

    for (const file of selected) {
        const extension = file.name
            .split('.')
            .pop()
            ?.toLowerCase() ?? '';

        if (!allowedExtensions.includes(extension)) {
            localErrors.value.push(
                `${file.name}: unsupported file type.`
            );
            continue;
        }

        if (file.size > maxSize) {
            localErrors.value.push(
                `${file.name}: exceeds the 10 MB limit.`
            );
            continue;
        }

        if (files.length >= maxFiles) {
            localErrors.value.push(
                'A maximum of five attachments is allowed.'
            );
            break;
        }

        const duplicate = files.some(
            existing =>
                existing.name === file.name &&
                existing.size === file.size &&
                existing.lastModified === file.lastModified
        );

        if (duplicate) {
            continue;
        }

        files.push(file);
    }

    emit('update:modelValue', files);
    target.value = '';
}

function removeFile(index: number) {
    if (props.disabled) return;

    emit(
        'update:modelValue',
        props.modelValue.filter((_, i) => i !== index)
    );

    localErrors.value = [];
}
</script>

<template>
    <div class="space-y-3">
        <div class="flex items-center justify-between gap-2">
            <label class="flex items-center gap-2 text-sm font-medium">
                <Paperclip class="size-4" />
                Attachments (optional)
            </label>

            <span class="text-xs opacity-70">
                {{ modelValue.length }} / {{ maxFiles }}
            </span>
        </div>

        <input
            ref="input"
            type="file"
            multiple
            accept=".png,.jpg,.jpeg,.pdf,.txt,.log"
            class="hidden"
            :disabled="disabled || remaining <= 0"
            @change="selectFiles"
        />

        <button
            type="button"
            :disabled="disabled || remaining <= 0"
            class="flex w-full flex-col items-center gap-2
                   rounded-lg border border-dashed p-5
                   text-sm transition hover:opacity-80
                   disabled:cursor-not-allowed disabled:opacity-50"
            @click="input?.click()"
        >
            <Upload class="size-6 opacity-60" />

            <span class="font-medium">
                {{ remaining > 0
                    ? 'Choose files'
                    : 'Attachment limit reached' }}
            </span>

            <span class="text-center text-xs opacity-70">
                PNG, JPG, JPEG, PDF, TXT, LOG
                <br />
                Maximum 5 files, 10 MB each
            </span>
        </button>

        <div v-if="modelValue.length" class="space-y-2">
            <div
                v-for="(file, index) in modelValue"
                :key="`${file.name}-${file.lastModified}-${index}`"
                class="flex items-center gap-3 rounded-md border p-3"
            >
                <FileText class="size-5 shrink-0 opacity-60" />

                <div class="min-w-0 flex-1">
                    <p class="break-all text-sm font-medium">
                        {{ file.name }}
                    </p>

                    <p class="text-xs opacity-70">
                        {{ formatSize(file.size) }}
                    </p>
                </div>

                <button
                    type="button"
                    :disabled="disabled"
                    :aria-label="`Remove ${file.name}`"
                    class="rounded-md p-1.5
                           hover:bg-red-500/10
                           hover:text-red-600
                           disabled:opacity-50"
                    @click="removeFile(index)"
                >
                    <X class="size-4" />
                </button>
            </div>
        </div>

        <div v-if="progress !== null" class="space-y-1">
            <div class="flex justify-between text-xs">
                <span>Uploading attachments...</span>
                <span>{{ progress }}%</span>
            </div>

            <div class="h-2 overflow-hidden rounded-full bg-gray-200">
                <div
                    class="h-full rounded-full bg-blue-600 transition-all"
                    :style="{
                        width: `${Math.max(0, Math.min(100, progress))}%`
                    }"
                />
            </div>
        </div>

        <div
            v-if="localErrors.length || errors.length"
            class="space-y-1 rounded-md border border-red-500/30
                   bg-red-500/5 p-3 text-xs text-red-600"
            role="alert"
        >
            <p
                v-for="(error, index) in [...localErrors, ...errors]"
                :key="index"
            >
                {{ error }}
            </p>
        </div>

        <p class="text-xs opacity-70">
            Do not upload passwords, authentication codes
            or sensitive payment credentials.
        </p>
    </div>
</template>