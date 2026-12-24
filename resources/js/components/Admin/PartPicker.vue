<script setup lang="ts">
import { ref } from 'vue';

type PartOption = { id: number; part_number: string; manufacturer: string };

const props = defineProps<{ modelValue: number | ''; initial?: string }>();
const emit = defineEmits<{ 'update:modelValue': [value: number | ''] }>();

const text = ref(props.initial ?? '');
const results = ref<PartOption[]>([]);
let timer: ReturnType<typeof setTimeout> | null = null;

const search = () => {
    // Typing again discards the earlier choice.
    emit('update:modelValue', '');

    if (timer) {
        clearTimeout(timer);
    }

    timer = setTimeout(async () => {
        const term = text.value;
        const response = await fetch(
            `/admin/parts-lookup?q=${encodeURIComponent(term)}`,
            { headers: { Accept: 'application/json' } },
        );

        // Ignore answers that arrive after the text has moved on.
        if (response.ok && term === text.value) {
            results.value = await response.json();
        }
    }, 250);
};

const choose = (part: PartOption) => {
    text.value = `${part.part_number} — ${part.manufacturer}`;
    results.value = [];
    emit('update:modelValue', part.id);
};
</script>

<template>
    <div class="relative">
        <input
            v-model="text"
            type="text"
            required
            autocomplete="off"
            placeholder="Type a part number…"
            class="mt-1 w-full rounded-md border border-slate-300 bg-white px-3 py-2 text-sm text-slate-950"
            @input="search"
        />
        <ul
            v-if="results.length"
            class="absolute z-10 mt-1 max-h-56 w-full overflow-y-auto rounded-md border border-slate-300 bg-white shadow-lg"
        >
            <li v-for="part in results" :key="part.id">
                <button
                    type="button"
                    class="w-full px-3 py-2 text-left text-sm text-slate-950 hover:bg-slate-100"
                    @click="choose(part)"
                >
                    {{ part.part_number }} — {{ part.manufacturer }}
                </button>
            </li>
        </ul>
        <p v-if="text && modelValue === ''" class="mt-1 text-xs text-slate-500">
            Pick a part from the list.
        </p>
    </div>
</template>
