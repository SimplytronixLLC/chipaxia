<script setup lang="ts">
import { computed, ref } from 'vue';
const props = defineProps<{
    modelValue: string | number;
    options: { value: string | number; label: string }[];
    placeholder?: string;
    label: string;
}>();
const emit = defineEmits<{
    'update:modelValue': [value: string | number];
    change: [];
}>();
const open = ref(false);
const trigger = ref<HTMLButtonElement | null>(null);
const selected = computed(() =>
    props.options.find((o) => o.value === props.modelValue),
);
function choose(value: string | number) {
    emit('update:modelValue', value);
    emit('change');
    open.value = false;
    trigger.value?.focus();
}
function close() {
    open.value = false;
    trigger.value?.focus();
}
</script>
<template>
    <div
        class="relative"
        @keydown.esc.stop.prevent="close"
        @focusout="
            (e) => {
                if (
                    !(e.currentTarget as HTMLElement).contains(
                        e.relatedTarget as Node,
                    )
                )
                    open = false;
            }
        "
    >
        <button
            ref="trigger"
            type="button"
            :aria-label="
                label + ': ' + (selected?.label ?? placeholder ?? 'Select')
            "
            :aria-expanded="open"
            class="flex w-full items-center justify-between gap-2 rounded border border-slate-400 bg-white p-2 text-left text-slate-950"
            @click="open = !open"
        >
            <span class="truncate">{{
                selected?.label ?? placeholder ?? 'Select'
            }}</span
            ><span aria-hidden="true">▾</span>
        </button>
        <div
            v-if="open"
            role="group"
            :aria-label="label"
            class="absolute top-full left-0 z-50 mt-1 max-h-72 w-full min-w-48 overflow-y-auto rounded border border-slate-300 bg-white p-1 text-slate-950 shadow-lg"
            style="color-scheme: light; background: #fff; color: #0f172a"
        >
            <button
                v-for="option in options"
                :key="option.value"
                type="button"
                :aria-pressed="option.value === modelValue"
                class="block w-full rounded px-3 py-2 text-left text-sm hover:bg-blue-50 focus-visible:bg-blue-100 focus-visible:outline focus-visible:outline-blue-600"
                :class="
                    option.value === modelValue
                        ? 'bg-blue-100 font-semibold'
                        : ''
                "
                @click="choose(option.value)"
            >
                {{ option.label }}
            </button>
            <p v-if="!options.length" class="p-2 text-sm">
                No options available
            </p>
        </div>
    </div>
</template>
