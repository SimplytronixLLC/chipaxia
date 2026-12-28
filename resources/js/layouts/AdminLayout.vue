<script setup lang="ts">
import { computed, ref, onMounted, onUnmounted } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import { Toaster } from '@/components/ui/sonner';
import {
    Bell,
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
const notices = ref<Record<string, number>>({});
const noticeOpen = ref(false);
const noticeError = ref(false);
const noticeReady = ref(false);
const autoRefresh = ref(true);
const loadingNotices = ref(false);
const categories = [
    { key: 'uncertain', label: 'Unresolved ERP writes', tab: 'reconciliation' },
    { key: 'failed', label: 'Failed synchronization', tab: 'reconciliation' },
    { key: 'delayed', label: 'Delayed jobs', tab: 'reconciliation' },
    { key: 'approvals', label: 'Contact approvals', tab: 'approvals' },
    { key: 'reviews', label: 'Identity reviews', tab: 'sync' },
    { key: 'skipped', label: 'Skipped unmapped RFQs', tab: 'sync' },
    { key: 'legacy', label: 'RFQs without history', tab: 'reconciliation' },
];
const pending = computed(() => Object.values(notices.value).reduce((sum, count) => sum + count, 0));
let timer: ReturnType<typeof setInterval> | undefined;
let stopped = false;
async function refreshNotices() {
    if (loadingNotices.value || stopped) return;
    loadingNotices.value = true;
    try {
        const response = await fetch('/admin/erp/notifications', { headers: { Accept: 'application/json' }, cache: 'no-store', credentials: 'same-origin' });
        if (!response.ok) throw new Error('Notification check failed');
        const data = await response.json();
        if (categories.some(item => !Number.isInteger(data[item.key]) || data[item.key] < 0)) throw new Error('Invalid notification response');
        if (!stopped) { notices.value = data; noticeReady.value = true; noticeError.value = false; }
    } catch { if (!stopped) noticeError.value = true; }
    finally { loadingNotices.value = false; }
}
onMounted(() => {
    void refreshNotices();
    timer = setInterval(() => { if (autoRefresh.value && document.visibilityState === 'visible') void refreshNotices(); }, 15000);
});
onUnmounted(() => { stopped = true; clearInterval(timer); });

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
                    <span v-if="item.href === '/admin/erp' && pending" class="ml-auto rounded-full bg-amber-400 px-2 py-0.5 text-xs font-bold text-slate-950">{{ pending }}</span>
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
                    <div class="relative">
                        <button type="button" aria-label="ERP notifications" :aria-expanded="noticeOpen" @click="noticeOpen = !noticeOpen; if (noticeOpen) refreshNotices()" class="relative rounded-md border border-slate-200 bg-white p-2 text-slate-900">
                            <Bell class="size-5" />
                            <span v-if="pending" class="absolute -right-2 -top-2 rounded-full bg-amber-400 px-1.5 text-xs font-bold text-slate-950">{{ pending }}</span>
                        </button>
                        <div v-if="noticeOpen" class="absolute right-0 top-12 z-50 w-80 max-w-[85vw] rounded-xl border border-slate-200 bg-white p-3 shadow-xl">
                            <div class="flex items-center justify-between"><strong>ERP notifications</strong><button type="button" @click="noticeOpen = false" class="text-xs text-slate-600">Close</button></div>
                            <p class="my-2 text-xs text-slate-500">Outstanding items, not unique RFQs. Alerts remain until resolved.</p>
                            <p v-if="noticeError" role="alert" class="text-sm text-red-800">Unable to refresh. Counts may be stale.</p>
                            <p v-else-if="!noticeReady" class="text-sm">Checking…</p>
                            <p v-else-if="!pending" class="text-sm text-emerald-800">No outstanding items.</p>
                            <Link v-for="item in categories.filter(c => notices[c.key] > 0)" :key="item.key" :href="'/admin/erp?tab=' + item.tab + '&notice=' + item.key" @click="noticeOpen = false" class="flex items-center justify-between border-t border-slate-100 py-2 text-sm hover:bg-slate-50"><span>{{ item.label }}</span><strong :class="['uncertain','failed','delayed'].includes(item.key) ? 'text-red-800' : 'text-amber-800'">{{ notices[item.key] }}</strong></Link>
                            <div class="mt-2 flex items-center justify-between border-t pt-2 text-xs"><label class="flex items-center gap-1"><input v-model="autoRefresh" type="checkbox" /> Auto refresh (15s)</label><button type="button" :disabled="loadingNotices" @click="refreshNotices" class="font-semibold text-slate-900">Refresh</button></div>
                        </div>
                    </div>
                </div>
            </header>

            <Toaster />
            <main class="flex-1 p-6">
                <slot />
            </main>
        </div>
    </div>
</template>