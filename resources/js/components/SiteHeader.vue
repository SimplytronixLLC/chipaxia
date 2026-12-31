<script setup lang="ts">
import { Link, useForm, usePage } from '@inertiajs/vue3';
import { ArrowUpRight, Menu, Search, ShieldCheck, X } from '@lucide/vue';
import { computed, ref } from 'vue';

const page = usePage();
const user = computed(() => page.props.auth.user);
const mobileOpen = ref(false);
const lookup = useForm({ mpn: '' });
const searchPart = () => {
    if (!lookup.mpn.trim() || lookup.processing) return;
    lookup.mpn = lookup.mpn.trim();
    lookup.post('/parts/search', {
        onSuccess: () => {
            mobileOpen.value = false;
        },
    });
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
    <header
        class="sticky top-0 z-40 border-b border-border bg-background/95 backdrop-blur"
    >
        <div
            class="hidden border-b border-border/70 bg-ink text-slate-200 xl:block"
        >
            <div
                class="mx-auto flex h-8 max-w-7xl items-center justify-between px-6 text-[11px] tracking-wide"
            >
                <div class="flex items-center gap-5 uppercase">
                    <span class="flex items-center gap-1.5">
                        <span class="size-1.5 rounded-full bg-brand" />
                        Network-sourced semiconductor solutions
                    </span>
                    <span class="text-slate-400"
                        >EOL · Obsolete · Hard-to-Find · OEM Excess
                        Recovery</span
                    >
                </div>
                <span class="flex items-center gap-1.5 text-slate-300">
                    <ShieldCheck class="size-3.5 text-brand" />
                    Counterfeit-screened · Anonymous supply network
                </span>
            </div>
        </div>

        <div
            class="mx-auto flex h-16 max-w-7xl items-center justify-between gap-4 px-4 sm:px-6"
        >
            <Link
                href="/"
                class="flex items-center gap-2.5"
                @click="mobileOpen = false"
            >
                <img
                    src="/images/chipaxia-logo.png?v=93CC03183126"
                    alt="Chipaxia"
                    class="h-10 w-auto max-w-full object-contain dark:hidden"
                />
                <img
                    src="/images/chipaxia-logo-dark-bg.png?v=241E173A74FD"
                    alt="Chipaxia"
                    class="hidden h-10 w-auto max-w-full object-contain dark:block"
                />
            </Link>

            <nav class="hidden items-center gap-1 xl:flex">
                <Link
                    v-for="item in nav"
                    :key="item.href"
                    :href="item.href"
                    class="rounded-md px-3 py-2 text-sm font-medium text-muted-foreground transition hover:bg-muted hover:text-foreground"
                    :class="{
                        'text-foreground': page.url.startsWith(item.href),
                    }"
                >
                    {{ item.label }}
                </Link>
            </nav>

            <div class="hidden items-center gap-2 xl:flex">
                <div class="w-36 shrink-0 2xl:w-44">
                    <form
                        class="flex min-w-0 items-center gap-1 rounded-md border border-border bg-card px-2 py-1"
                        @submit.prevent="searchPart"
                    >
                        <input
                            v-model="lookup.mpn"
                            type="search"
                            maxlength="120"
                            required
                            aria-label="Find a part by part number"
                            placeholder="Find a part"
                            class="w-full min-w-0 bg-transparent px-1 py-1 text-xs outline-none focus:ring-1 focus:ring-brand"
                        />
                        <button
                            type="submit"
                            aria-label="Search part number"
                            :disabled="lookup.processing || !lookup.mpn.trim()"
                            class="shrink-0 rounded p-1 hover:bg-muted disabled:opacity-50"
                        >
                            <Search class="size-4" />
                        </button>
                    </form>
                    <p
                        v-if="lookup.errors.mpn"
                        role="alert"
                        class="text-xs text-red-600"
                    >
                        {{ lookup.errors.mpn }}
                    </p>
                </div>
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
                class="inline-flex size-9 items-center justify-center rounded-md border border-border text-foreground xl:hidden"
                aria-label="Toggle menu"
                @click="mobileOpen = !mobileOpen"
            >
                <X v-if="mobileOpen" class="size-5" />
                <Menu v-else class="size-5" />
            </button>
        </div>

        <div
            v-if="mobileOpen"
            class="border-t border-border bg-card px-4 py-4 xl:hidden"
        >
            <form
                class="flex min-w-0 items-center gap-1 rounded-md border border-border bg-card px-2 py-1"
                @submit.prevent="searchPart"
            >
                <input
                    v-model="lookup.mpn"
                    type="search"
                    maxlength="120"
                    required
                    aria-label="Find a part by part number"
                    placeholder="Find a part"
                    class="w-full min-w-0 bg-transparent px-1 py-1 text-xs outline-none focus:ring-1 focus:ring-brand"
                />
                <button
                    type="submit"
                    aria-label="Search part number"
                    :disabled="lookup.processing || !lookup.mpn.trim()"
                    class="shrink-0 rounded p-1 hover:bg-muted disabled:opacity-50"
                >
                    <Search class="size-4" />
                </button>
            </form>
            <p
                v-if="lookup.errors.mpn"
                role="alert"
                class="text-xs text-red-600"
            >
                {{ lookup.errors.mpn }}
            </p>
            <nav class="mt-3 flex flex-col gap-1">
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
