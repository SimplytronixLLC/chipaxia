<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import { House, Inbox, Package, Menu, ChevronRight, X } from '@lucide/vue';
const props = defineProps<{ modules: { key: string; label: string }[] }>();
const page = usePage();
const more = ref(false);
const path = computed(() => page.url.split('?')[0]);
watch(
    () => page.url,
    () => (more.value = false),
);
const tabs = [
    { label: 'Home', href: '/mobile-admin', icon: House },
    { label: 'RFQs', href: '/mobile-admin/modules/rfqs', icon: Inbox },
    { label: 'Orders', href: '/mobile-admin/modules/orders', icon: Package },
];
const groups = [
    {
        label: 'Commercial',
        keys: ['quotations', 'finance', 'inventory', 'catalog'],
    },
    {
        label: 'Network',
        keys: ['buyers', 'vendors', 'network', 'support', 'knowledge'],
    },
    {
        label: 'Operations',
        keys: ['alternates', 'erp', 'health', 'deliveries'],
    },
];
const grouped = computed(() =>
    groups.map((g) => ({
        ...g,
        items: props.modules.filter((m) => g.keys.includes(m.key)),
    })),
);
const other = computed(() =>
    props.modules.filter(
        (m) =>
            !['rfqs', 'orders', ...groups.flatMap((g) => g.keys)].includes(
                m.key,
            ),
    ),
);
</script>
<template>
    <div
        class="ios-shell min-h-screen bg-[#f2f2f7] text-[#1c1c1e] dark:bg-black dark:text-[#f5f5f7]"
    >
        <header
            class="sticky top-0 z-20 border-b border-black/5 bg-[#f2f2f7]/95 backdrop-blur-xl dark:border-white/10 dark:bg-black/95"
        >
            <div
                class="mx-auto flex max-w-xl items-center justify-between px-5 pt-[max(0.75rem,env(safe-area-inset-top))] pb-3"
            >
                <Link
                    href="/mobile-admin"
                    @click="more = false"
                    class="text-sm font-semibold tracking-tight"
                    >Chipaxia Admin</Link
                ><button
                    type="button"
                    class="min-h-11 px-2 text-sm font-medium text-blue-700 dark:text-blue-400"
                    @click="more = !more"
                    :aria-expanded="more"
                >
                    {{ more ? 'Done' : 'Menu' }}
                </button>
            </div>
        </header>
        <main
            class="mx-auto max-w-xl px-5 pt-5 pb-[calc(6rem+env(safe-area-inset-bottom))]"
        >
            <div v-if="more" class="space-y-6">
                <div class="flex items-center justify-between">
                    <h1 class="text-3xl font-bold tracking-tight">More</h1>
                    <button
                        type="button"
                        aria-label="Close menu"
                        class="min-h-11 min-w-11"
                        @click="more = false"
                    >
                        <X class="mx-auto size-5" />
                    </button>
                </div>
                <section v-for="g in grouped" :key="g.label">
                    <h2
                        class="mb-2 px-3 text-xs font-semibold tracking-wide text-zinc-500 uppercase dark:text-zinc-400"
                    >
                        {{ g.label }}
                    </h2>
                    <div class="ios-group">
                        <Link
                            v-for="m in g.items"
                            :key="m.key"
                            :href="'/mobile-admin/modules/' + m.key"
                            @click="more = false"
                            class="ios-row"
                            ><span>{{ m.label }}</span
                            ><ChevronRight
                                class="size-4 shrink-0 text-zinc-400"
                        /></Link>
                    </div>
                </section>
                <div v-if="other.length" class="ios-group">
                    <Link
                        v-for="m in other"
                        :key="m.key"
                        :href="'/mobile-admin/modules/' + m.key"
                        @click="more = false"
                        class="ios-row"
                        >{{ m.label }}</Link
                    >
                </div>
                <div class="ios-group">
                    <Link
                        href="/logout"
                        method="post"
                        as="button"
                        class="ios-row w-full text-red-700 dark:text-red-400"
                        >Sign out</Link
                    >
                </div>
            </div>
            <slot v-else />
        </main>
        <nav
            aria-label="Main navigation"
            class="fixed inset-x-0 bottom-0 z-30 border-t border-black/10 bg-white/95 pb-[env(safe-area-inset-bottom)] backdrop-blur-xl dark:border-white/10 dark:bg-[#1c1c1e]/95"
        >
            <div class="mx-auto grid max-w-xl grid-cols-4">
                <Link
                    v-for="t in tabs"
                    :key="t.href"
                    :href="t.href"
                    @click="more = false"
                    :aria-current="
                        !more && path === t.href ? 'page' : undefined
                    "
                    class="flex min-h-16 flex-col items-center justify-center gap-1 text-[11px] font-medium"
                    :class="
                        !more && path === t.href
                            ? 'text-blue-700 dark:text-blue-400'
                            : 'text-zinc-500 dark:text-zinc-400'
                    "
                    ><component :is="t.icon" class="size-5" />{{
                        t.label
                    }}</Link
                ><button
                    type="button"
                    @click="more = !more"
                    :aria-expanded="more"
                    class="flex min-h-16 flex-col items-center justify-center gap-1 text-[11px] font-medium"
                    :class="
                        more || !tabs.some((t) => t.href === path)
                            ? 'text-blue-700 dark:text-blue-400'
                            : 'text-zinc-500 dark:text-zinc-400'
                    "
                >
                    <Menu class="size-5" />More
                </button>
            </div>
        </nav>
    </div>
</template>
<style>
.ios-shell {
    font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif;
    -webkit-tap-highlight-color: transparent;
}
.ios-shell .ios-group {
    border-radius: 14px;
    background: #fff;
    overflow: hidden;
}
.dark .ios-shell .ios-group {
    background: #1c1c1e;
}
.ios-shell .ios-row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    min-height: 52px;
    padding: 12px 16px;
    text-align: left;
    overflow-wrap: anywhere;
}
.ios-shell .ios-row + .ios-row {
    border-top: 1px solid rgba(128, 128, 128, 0.18);
}
.ios-shell :focus-visible {
    outline: 2px solid #3b82f6;
    outline-offset: -3px;
}
</style>
