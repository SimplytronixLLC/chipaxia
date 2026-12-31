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
    <img
        src="/images/chipaxia-icon.png?v=0ea28b52da5c"
        alt=""
        :class="className"
        v-bind="$attrs"
    />
</template>
