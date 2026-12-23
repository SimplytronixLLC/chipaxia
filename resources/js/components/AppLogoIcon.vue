<script setup lang="ts">
import type { HTMLAttributes } from 'vue';

defineOptions({
    inheritAttrs: false,
});

type Props = {
    className?: HTMLAttributes['class'];
};

defineProps<Props>();
</script>

<template>
    <svg
        xmlns="http://www.w3.org/2000/svg"
        viewBox="0 0 40 40"
        fill="none"
        :class="className"
        v-bind="$attrs"
    >
        <rect x="9" y="9" width="22" height="22" rx="3" stroke="currentColor" stroke-width="2.6" />
        <rect x="15" y="15" width="10" height="10" rx="1.5" fill="currentColor" />
        <path
            d="M15 3v6M25 3v6M15 31v6M25 31v6M3 15h6M3 25h6M31 15h6M31 25h6"
            stroke="currentColor"
            stroke-width="2.6"
            stroke-linecap="round"
        />
    </svg>
</template>
