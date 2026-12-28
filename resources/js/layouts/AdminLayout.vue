<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { Toaster } from '@/components/ui/sonner';
import {
    Boxes,
    Server,
    Cpu,
    GitCompareArrows,
    Inbox,
    LayoutDashboard,
    PackagePlus,
    RefreshCw,
    ArrowLeft,
    Users,
    Upload,
} from '@lucide/vue';

const page = usePage();

const nav = [
    { label: 'Overview', href: '/admin', icon: LayoutDashboard },
    { label: 'ERP Integration', href: '/admin/erp', icon: Server },
    { label: 'Parts Catalog', href: '/admin/parts', icon: Cpu },
    { label: 'Data Collection', href: '/admin/harvest', icon: RefreshCw },
    { label: 'New Parts', href: '/admin/candidates', icon: PackagePlus },
    { label: 'Surplus Lots', href: '/admin/surplus', icon: Boxes },
    { label: 'Drop-In Cross-Refs', href: '/admin/replacements', icon: GitCompareArrows },
    { label: 'RFQ Queue', href: '/admin/rfqs', icon: Inbox },
    { label: 'Users', href: '/admin/users', icon: Users },
    { label: 'Stock Submissions', href: '/admin/submissions', icon: Upload },
];

const isActive = (href: string) =>
    href === '/admin'
        ? page.url === '/admin'
        : page.url.startsWith(href);
</script>

<template>
    <div class="flex min-h-screen bg-[#f8f9fb] text-slate-950">
        <!-- Sidebar -->
        <aside class="flex w-64 shrink-0 flex-col border-r border-slate-800 bg-[#0b1220] text-white">
            <div class="border-b border-slate-800 px-5 py-5">
                <Link href="/admin" class="block">
                    <img src="/images/chipaxia-logo-dark-bg.png" alt="Chipaxia" width="504" height="120" class="h-9 w-auto" />
                    <span class="mt-0.5 block text-xs text-slate-400">
                        Brokerage Admin
                    </span>
                </Link>
            </div>

            <nav class="flex-1 space-y-1 px-3 py-4">
                <Link
                    v-for="item in nav"
                    :key="item.href"
                    :href="item.href"
                    class="flex items-center gap-3 rounded-md px-3 py-2.5 text-sm font-medium transition"
                    :class="
                        isActive(item.href)
                            ? 'bg-amber-500/15 text-amber-300 border border-amber-400/30'
                            : 'text-slate-300 hover:bg-slate-800/80 hover:text-white border border-transparent'
                    "
                >
                    <component :is="item.icon" class="size-4 shrink-0" />
                    {{ item.label }}
                </Link>
            </nav>

            <div class="border-t border-slate-800 p-4">
                <Link
                    href="/"
                    class="flex items-center gap-2 rounded-md px-3 py-2 text-xs font-medium text-slate-400 transition hover:bg-slate-800 hover:text-white"
                >
                    <ArrowLeft class="size-3.5" />
                    Back to storefront
                </Link>
            </div>
        </aside>

        <!-- Main content -->
        <div class="flex min-w-0 flex-1 flex-col">
            <header class="flex items-center justify-between border-b border-slate-200 bg-white px-6 py-4">
                <h1 class="text-lg font-semibold text-slate-950">
                    <slot name="title">Admin Console</slot>
                </h1>
                <div class="flex items-center gap-3">
                    <slot name="actions" />
                </div>
            </header>

            <Toaster />
            <main class="flex-1 p-6">
                <slot />
            </main>
        </div>
    </div>
</template>