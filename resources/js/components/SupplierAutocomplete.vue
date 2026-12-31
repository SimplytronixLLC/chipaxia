<script setup lang="ts">
import { computed, ref, watch } from 'vue';
type Supplier = {
    supplier_reference: string;
    supplier_name: string;
    erp_supplier_code: string;
    active: boolean | number;
};
const props = defineProps<{
    modelValue: string;
    suppliers: Supplier[];
    readonly?: boolean;
}>();
const emit = defineEmits<{ 'update:modelValue': [value: string] }>();
const display = () =>
    props.suppliers.find((s) => s.supplier_reference === props.modelValue)
        ?.supplier_name ?? props.modelValue;
const query = ref(display());
const open = ref(false);
watch(
    () => props.modelValue,
    (value) => {
        if (value || !open.value) query.value = display();
    },
);
const matches = computed(() =>
    props.suppliers
        .filter((s) =>
            [s.supplier_name, s.erp_supplier_code, s.supplier_reference].some(
                (v) =>
                    v.toLowerCase().includes(query.value.toLowerCase().trim()),
            ),
        )
        .slice(0, 20),
);
function change(e: Event) {
    query.value = (e.target as HTMLInputElement).value;
    open.value = true;
    emit('update:modelValue', '');
}
function select(s: Supplier) {
    query.value = s.supplier_name;
    open.value = false;
    emit('update:modelValue', s.supplier_reference);
}
function close() {
    open.value = false;
    query.value = display();
}
function handleFocusOut(e: FocusEvent) {
    const container = e.currentTarget;
    const next = e.relatedTarget;

    if (!(container instanceof HTMLElement)) return;

    if (!(next instanceof Node) || !container.contains(next)) {
        close();
    }
}
</script>
<template>
    <div class="relative" @focusout="handleFocusOut">
        <input
            :value="query"
            :readonly="readonly"
            placeholder="Search supplier name"
            autocomplete="off"
            aria-label="Supplier name"
            class="block w-full rounded border p-2"
            @input="change"
            @focus="!readonly && (open = true)"
            @keydown.escape="close"
            @keydown.enter.prevent="
                open && matches.length === 1 && select(matches[0])
            "
        />
        <div
            v-if="open && !readonly"
            class="absolute z-30 max-h-56 w-full overflow-auto rounded border bg-white shadow-lg"
        >
            <button
                v-for="s in matches"
                :key="s.supplier_reference"
                type="button"
                class="block w-full px-3 py-2 text-left hover:bg-slate-100"
                @click="select(s)"
            >
                <span class="block">{{ s.supplier_name }}</span>
                <span class="text-xs text-slate-500"
                    >{{ s.erp_supplier_code
                    }}{{ s.active ? '' : ' · Sync inactive' }}</span
                >
            </button>
            <p v-if="!matches.length" class="p-2 text-sm text-slate-500">
                No mapped suppliers found.
            </p>
        </div>
    </div>
</template>
