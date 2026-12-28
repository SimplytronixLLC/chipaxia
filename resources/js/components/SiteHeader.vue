<script setup lang="ts">
import { Link, router, usePage } from '@inertiajs/vue3';
import { ArrowUpRight, Menu, Search, ShieldCheck, X } from '@lucide/vue';
import { computed, ref } from 'vue';

const page = usePage();
const user = computed(() => page.props.auth.user);
const mobileOpen = ref(false);
const partSearch = ref('');
const searchPart = () => {
    const q = partSearch.value.trim();
    if (!q) return;
    mobileOpen.value = false;
    router.get('/catalog', { q, direct: 1 });
};

const nav = [
    { label: 'Sourcing Catalog', href: '/catalog' },
    { label: 'Drop-In Replacements', href: '/replacements' },
    { label: 'OEM Surplus', href: '/surplus' },
    { label: 'Our Model', href: '/model' },
    { label: 'Contact', href: '/contact' },
];
</script>

<template>
    <header class="sticky top-0 z-40 border-b border-border bg-background/95 backdrop-blur">
        <div class="hidden border-b border-border/70 bg-ink text-slate-200 lg:block">
            <div class="mx-auto flex h-8 max-w-7xl items-center justify-between px-6 text-[11px] tracking-wide">
                <div class="flex items-center gap-5 uppercase">
                    <span class="flex items-center gap-1.5">
                        <span class="size-1.5 rounded-full bg-brand" />
                        Zero-inventory semiconductor brokerage
                    </span>
                    <span class="text-slate-400">EOL · Obsolete · Hard-to-Find · OEM Excess Recovery</span>
                </div>
                <span class="flex items-center gap-1.5 text-slate-300">
                    <ShieldCheck class="size-3.5 text-brand" />
                    Counterfeit-screened · Anonymous supply network
                </span>
            </div>
        </div>

        <div class="mx-auto flex h-16 max-w-7xl items-center justify-between gap-4 px-4 sm:px-6">
            <Link href="/" class="flex items-center gap-2.5" @click="mobileOpen = false">
                <img src="/images/chipaxia-logo.png" alt="Chipaxia" width="504" height="120" class="h-10 w-auto dark:hidden" />
                <img src="/images/chipaxia-logo-dark-bg.png" alt="Chipaxia" width="504" height="120" class="hidden h-10 w-auto dark:block" />
            </Link>

            <nav class="hidden items-center gap-1 lg:flex">
                <Link
                    v-for="item in nav"
                    :key="item.href"
                    :href="item.href"
                    class="rounded-md px-3 py-2 text-sm font-medium text-muted-foreground transition hover:bg-muted hover:text-foreground"
                    :class="{ 'text-foreground': page.url.startsWith(item.href) }"
                >
                    {{ item.label }}
                </Link>
            </nav>

            <div class="hidden items-center gap-2 lg:flex">
                <form class="flex w-32 shrink-0 items-center gap-1.5 rounded-md border border-border bg-card px-2 py-2 text-xs" @submit.prevent="searchPart">
                    <Search class="size-3.5 shrink-0 text-muted-foreground" />
                    <input v-model="partSearch" type="search" maxlength="120" aria-label="Find a part" placeholder="Find a part" class="min-w-0 w-full bg-transparent outline-none" />
                </form>
                <Link
                    v-if="user"
                    href="/dashboard"
                    class="rounded-md border border-border px-3.5 py-2 text-sm font-medium text-foreground transition hover:bg-muted"
                >
                    Workspace
                </Link>
                <Link
                    v-else
                    href="/login"
                    class="rounded-md px-3 py-2 text-sm font-medium text-muted-foreground transition hover:text-foreground"
                >
                    Log in
                </Link>
                <Link
                    href="/rfq"
                    class="inline-flex items-center gap-1.5 rounded-md bg-brand px-4 py-2 text-sm font-semibold text-brand-foreground shadow-sm transition hover:brightness-95"
                >
                    Submit RFQ
                    <ArrowUpRight class="size-4" />
                </Link>
            </div>

            <button
                type="button"
                class="inline-flex size-9 items-center justify-center rounded-md border border-border text-foreground lg:hidden"
                aria-label="Toggle menu"
                @click="mobileOpen = !mobileOpen"
            >
                <X v-if="mobileOpen" class="size-5" />
                <Menu v-else class="size-5" />
            </button>
        </div>

        <div v-if="mobileOpen" class="border-t border-border bg-card px-4 py-4 lg:hidden">
            <form class="mb-3 flex items-center gap-2 rounded-md border border-border px-3 py-2 text-sm" @submit.prevent="searchPart">
                <Search class="size-4 shrink-0" />
                <input v-model="partSearch" type="search" maxlength="120" aria-label="Find a part" placeholder="Find a part" class="w-full bg-transparent outline-none" />
            </form>
            <nav class="flex flex-col gap-1">
                <Link
                    v-for="item in nav"
                    :key="item.href"
                    :href="item.href"
                    class="rounded-md px-3 py-2.5 text-sm font-medium text-foreground hover:bg-muted"
                    @click="mobileOpen = false"
                >
                    {{ item.label }}
                </Link>
            </nav>
            <div class="mt-3 flex flex-col gap-2 border-t border-border pt-3">
                <Link
                    v-if="user"
                    href="/dashboard"
                    class="rounded-md border border-border px-3 py-2 text-center text-sm font-medium"
                    @click="mobileOpen = false"
                >
                    Workspace
                </Link>
                <Link
                    v-else
                    href="/login"
                    class="rounded-md border border-border px-3 py-2 text-center text-sm font-medium"
                    @click="mobileOpen = false"
                >
                    Log in
                </Link>
                <Link
                    href="/rfq"
                    class="rounded-md bg-brand px-3 py-2 text-center text-sm font-semibold text-brand-foreground"
                    @click="mobileOpen = false"
                >
                    Submit RFQ
                </Link>
            </div>
        </div>
    </header>
</template>
