<script setup lang="ts">
import { computed } from 'vue';
import {
    confidenceLabels,
    lifecycleLabels,
    lifecycleNeedLabels,
    lifecycleStyles,
    replacementLabel,
    requestStatusLabels,
    requestStatusStyles,
    sourceTypeLabels,
    urgencyLabels,
    verificationLabels,
} from '@/lib/labels';

type Kind =
    | 'lifecycle'
    | 'request_status'
    | 'confidence'
    | 'source'
    | 'urgency'
    | 'need'
    | 'verification'
    | 'plain';

const props = withDefaults(
    defineProps<{
        kind?: Kind;
        value?: string;
        label?: string;
        tone?: 'brand' | 'emerald' | 'sky' | 'amber' | 'rose' | 'neutral';
    }>(),
    { kind: 'plain', value: '', tone: 'neutral' },
);

const toneClasses: Record<string, string> = {
    brand: 'border-brand/40 bg-brand/15 text-foreground',
    emerald:
        'border-emerald-500/30 bg-emerald-500/10 text-emerald-700 dark:text-emerald-300',
    sky: 'border-sky-500/30 bg-sky-500/10 text-sky-800 dark:text-sky-300',
    amber: 'border-amber-500/35 bg-amber-500/10 text-amber-800 dark:text-amber-300',
    rose: 'border-rose-500/30 bg-rose-500/10 text-rose-700 dark:text-rose-300',
    neutral: 'border-border bg-muted/70 text-muted-foreground',
};

const text = computed(() => {
    if (props.label) return props.label;
    switch (props.kind) {
        case 'lifecycle':
            return lifecycleLabels[props.value] ?? props.value;
        case 'request_status':
            return requestStatusLabels[props.value] ?? props.value;
        case 'confidence':
            return (
                confidenceLabels[props.value] ?? replacementLabel(props.value)
            );
        case 'source':
            return sourceTypeLabels[props.value] ?? props.value;
        case 'urgency':
            return urgencyLabels[props.value] ?? props.value;
        case 'need':
            return lifecycleNeedLabels[props.value] ?? props.value;
        case 'verification':
            return verificationLabels[props.value] ?? props.value;
        default:
            return props.value;
    }
});

const classes = computed(() => {
    if (props.kind === 'lifecycle') {
        return lifecycleStyles[props.value] ?? toneClasses.neutral;
    }
    if (props.kind === 'request_status') {
        return requestStatusStyles[props.value] ?? toneClasses.neutral;
    }
    if (props.kind === 'confidence') {
        if (props.value === 'verified') return toneClasses.emerald;
        if (props.value === 'engineering_review') return toneClasses.amber;
        return toneClasses.sky;
    }
    return toneClasses[props.tone] ?? toneClasses.neutral;
});
</script>

<template>
    <span
        class="inline-flex items-center gap-1 rounded border px-2 py-0.5 text-[11px] leading-tight font-semibold tracking-wide whitespace-nowrap uppercase"
        :class="classes"
    >
        <slot />
        {{ text }}
    </span>
</template>
