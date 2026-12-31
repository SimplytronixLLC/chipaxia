<script setup lang="ts">
import { computed, ref, onMounted, onUnmounted } from 'vue';
import { Link, usePage, router } from '@inertiajs/vue3';
import { Toaster } from '@/components/ui/sonner';
import {
    Bell,
    Boxes,
    Server,
    Cpu,
    GitCompareArrows,
    Inbox,
    FileText,
    LayoutDashboard,
    PackagePlus,
    RefreshCw,
    ArrowLeft,
    Users,
    Upload,
    Network,
    ShoppingCart,
    Wallet,
} from '@lucide/vue';

const page = usePage();
const notices = ref<Record<string, number>>({});
const noticeOpen = ref(false);
const noticeError = ref(false);
const noticeReady = ref(false);
const autoRefresh = ref(true);
const prefs = ref({
    desktop: false,
    sound: false,
    email: false,
    digest: false,
    auto_refresh: true,
    support_email: false,
});
const history = ref<
    {
        id: number;
        category: string;
        count: number;
        read_at: string | null;
        created_at: string;
    }[]
>([]);
const deliveries = ref<{ id: number; slot: string; status: string }[]>([]);
const unread = ref(0);
const settingsOpen = ref(false);
const historyOpen = ref(false);
const settingsError = ref('');
const saving = ref(false);
function savePreferences() {
    if (saving.value) return;
    saving.value = true;
    settingsError.value = '';
    router.post(
        '/admin/notifications/preferences',
        { ...prefs.value, auto_refresh: autoRefresh.value },
        {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => {
                settingsOpen.value = false;
            },
            onError: () => {
                settingsError.value = 'Unable to save preferences.';
            },
            onFinish: () => {
                saving.value = false;
                void refreshNotices();
            },
        },
    );
}
function markRead() {
    if (!history.value.length) return;
    router.post(
        '/admin/notifications/read',
        { through: history.value[0].id },
        {
            preserveScroll: true,
            preserveState: true,
            onFinish: () => {
                void refreshNotices();
            },
        },
    );
}
let audio: AudioContext | undefined;
async function enableSound() {
    try {
        audio ??= new AudioContext();
        await audio.resume();
    } catch {
        settingsError.value = 'Sound is unavailable in this browser.';
    }
}
async function enableDesktop() {
    if (!window.isSecureContext || !('Notification' in window)) {
        settingsError.value =
            'Desktop alerts require HTTPS and browser support.';
        return;
    }
    try {
        prefs.value.desktop =
            (await Notification.requestPermission()) === 'granted';
    } catch {
        settingsError.value = 'Desktop permission unavailable.';
    }
}
function alertIncrease() {
    if (
        prefs.value.desktop &&
        'Notification' in window &&
        Notification.permission === 'granted'
    ) {
        try {
            new Notification('Chipaxia: new pending activity', {
                body: 'Open the admin notification centre to review.',
            });
        } catch {
            /* browser may disallow desktop alerts */
        }
    }
    if (prefs.value.sound && audio?.state === 'running') {
        const oscillator = audio.createOscillator();
        const gain = audio.createGain();
        gain.gain.value = 0.05;
        oscillator.connect(gain);
        gain.connect(audio.destination);
        oscillator.start();
        oscillator.stop(audio.currentTime + 0.2);
    }
}
const loadingNotices = ref(false);
const categories = [
    { key: 'uncertain', label: 'Unresolved ERP writes', tab: 'reconciliation' },
    { key: 'failed', label: 'Failed synchronization', tab: 'reconciliation' },
    { key: 'delayed', label: 'Delayed jobs', tab: 'reconciliation' },
    { key: 'approvals', label: 'Contact approvals', tab: 'approvals' },
    { key: 'reviews', label: 'Identity reviews', tab: 'sync' },
    { key: 'skipped', label: 'Skipped unmapped RFQs', tab: 'sync' },
    { key: 'legacy', label: 'RFQs without history', tab: 'reconciliation' },
    { key: 'rfqs', label: 'Open RFQs', tab: 'rfqs' },
    {
        key: 'overdue_rfqs',
        label: 'RFQs awaiting quotation over 24h',
        tab: 'rfqs',
    },
    { key: 'support', label: 'Unread support tickets', tab: 'support' },
    {
        key: 'support_delivery',
        label: 'Support delivery issues',
        tab: 'support/deliveries',
    },
    { key: 'accounts', label: 'Pending account approvals', tab: 'users' },
];
const erpPending = computed(() =>
    categories
        .filter(
            (c) =>
                !['rfqs', 'users', 'support', 'support/deliveries'].includes(
                    c.tab,
                ),
        )
        .reduce((sum, c) => sum + (notices.value[c.key] ?? 0), 0),
);
const pending = computed(() =>
    Object.values(notices.value).reduce((sum, count) => sum + count, 0),
);
let timer: ReturnType<typeof setInterval> | undefined;
let stopped = false;
async function refreshNotices() {
    if (loadingNotices.value || stopped) return;
    loadingNotices.value = true;
    try {
        const response = await fetch('/admin/notifications', {
            headers: { Accept: 'application/json' },
            cache: 'no-store',
            credentials: 'same-origin',
        });
        if (!response.ok) throw new Error('Notification check failed');
        const payload = await response.json();
        const data = payload.counts;
        if (
            categories.some(
                (item) =>
                    !Number.isInteger(data[item.key]) || data[item.key] < 0,
            )
        )
            throw new Error('Invalid notification response');
        if (!stopped) {
            if (
                noticeReady.value &&
                categories.some(
                    (item) => data[item.key] > (notices.value[item.key] ?? 0),
                )
            )
                alertIncrease();
            if (!noticeReady.value) {
                prefs.value = payload.preferences;
                autoRefresh.value = payload.preferences.auto_refresh;
            }
            notices.value = data;
            history.value = payload.history;
            unread.value = payload.unread;
            deliveries.value = payload.deliveries;
            noticeReady.value = true;
            noticeError.value = false;
        }
    } catch {
        if (!stopped) noticeError.value = true;
    } finally {
        loadingNotices.value = false;
    }
}
onMounted(() => {
    void refreshNotices();
    timer = setInterval(() => {
        if (autoRefresh.value && document.visibilityState === 'visible')
            void refreshNotices();
    }, 15000);
});
onUnmounted(() => {
    stopped = true;
    clearInterval(timer);
});

const nav = [
    { label: 'Overview', href: '/admin', icon: LayoutDashboard },
    { label: 'MEDHORYN', href: '/admin/medhoryn', icon: Cpu },
    { label: 'ERP Integration', href: '/admin/erp', icon: Server },
    { label: 'Parts Catalog', href: '/admin/parts', icon: Cpu },
    { label: 'Data Collection', href: '/admin/harvest', icon: RefreshCw },
    { label: 'New Parts', href: '/admin/candidates', icon: PackagePlus },
    { label: 'Surplus Lots', href: '/admin/surplus', icon: Boxes },
    {
        label: 'Drop-In Cross-Refs',
        href: '/admin/replacements',
        icon: GitCompareArrows,
    },
    { label: 'RFQ Queue', href: '/admin/rfqs', icon: Inbox },
    { label: 'Sales Quotations', href: '/admin/quotations', icon: FileText },
    { label: 'Users', href: '/admin/users', icon: Users },
    { label: 'Stock Submissions', href: '/admin/submissions', icon: Upload },
    { label: 'Vendor Network', href: '/admin/vendor-network', icon: Network },
    {
        label: 'Vendor Orders',
        href: '/admin/vendor-orders',
        icon: ShoppingCart,
    },
    { label: 'Vendor Finance', href: '/admin/vendor-finance', icon: Wallet },
    { label: 'Support Tickets', href: '/admin/support', icon: Inbox },
    { label: 'Knowledge Base', href: '/admin/knowledge-base', icon: FileText },
];

const isActive = (href: string) =>
    href === '/admin' ? page.url === '/admin' : page.url.startsWith(href);
</script>

<template>
    <div class="chipaxia-admin flex min-h-screen bg-[#f8f9fb] text-slate-950">
        <!-- Sidebar -->
        <aside
            class="hidden w-64 shrink-0 flex-col border-r border-slate-800 bg-[#0b1220] text-white md:flex"
        >
            <div class="border-b border-slate-800 px-5 py-5">
                <Link href="/admin" class="block">
                    <img
                        src="/images/chipaxia-logo-dark-bg.png"
                        alt="Chipaxia"
                        width="504"
                        height="120"
                        class="h-9 w-auto"
                    />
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
                            ? 'border border-amber-400/30 bg-amber-500/15 text-amber-300'
                            : 'border border-transparent text-slate-300 hover:bg-slate-800/80 hover:text-white'
                    "
                >
                    <component :is="item.icon" class="size-4 shrink-0" />
                    {{ item.label }}
                    <span
                        v-if="item.href === '/admin/erp' && erpPending"
                        class="ml-auto rounded-full bg-amber-400 px-2 py-0.5 text-xs font-bold text-slate-950"
                        >{{ erpPending }}</span
                    >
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
            <a
                href="/mobile-admin"
                class="block bg-slate-900 px-4 py-3 text-white md:hidden"
                >← Mobile command centre</a
            >
            <header
                class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-200 bg-white px-3 py-4 md:px-6"
            >
                <h1 class="text-lg font-semibold text-slate-950">
                    <slot name="title">Admin Console</slot>
                </h1>
                <div class="flex items-center gap-3">
                    <slot name="actions" />
                    <div class="relative">
                        <button
                            type="button"
                            aria-label="Admin notifications"
                            :aria-expanded="noticeOpen"
                            @click="
                                noticeOpen = !noticeOpen;
                                if (noticeOpen) refreshNotices();
                            "
                            class="relative rounded-md border border-slate-200 bg-white p-2 text-slate-900"
                        >
                            <Bell class="size-5" />
                            <span
                                v-if="pending"
                                class="absolute -top-2 -right-2 rounded-full bg-amber-400 px-1.5 text-xs font-bold text-slate-950"
                                >{{ pending }}</span
                            >
                        </button>
                        <div
                            v-if="noticeOpen"
                            class="absolute top-12 right-0 z-50 max-h-[75vh] w-96 max-w-[85vw] overflow-auto rounded-xl border border-slate-200 bg-white p-3 shadow-xl"
                        >
                            <div class="flex items-center justify-between">
                                <strong>Admin notifications</strong
                                ><button
                                    type="button"
                                    @click="noticeOpen = false"
                                    class="text-xs text-slate-600"
                                >
                                    Close
                                </button>
                            </div>
                            <p class="my-2 text-xs text-slate-500">
                                Outstanding items, not unique RFQs. Alerts
                                remain until resolved.
                            </p>
                            <p
                                v-if="noticeError"
                                role="alert"
                                class="text-sm text-red-800"
                            >
                                Unable to refresh. Counts may be stale.
                            </p>
                            <p v-else-if="!noticeReady" class="text-sm">
                                Checking…
                            </p>
                            <p
                                v-else-if="!pending"
                                class="text-sm text-emerald-800"
                            >
                                No outstanding items.
                            </p>
                            <Link
                                v-for="item in categories.filter(
                                    (c) => notices[c.key] > 0,
                                )"
                                :key="item.key"
                                :href="
                                    [
                                        'rfqs',
                                        'users',
                                        'support',
                                        'support/deliveries',
                                    ].includes(item.tab)
                                        ? '/admin/' + item.tab
                                        : '/admin/erp?tab=' +
                                          item.tab +
                                          '&notice=' +
                                          item.key
                                "
                                @click="noticeOpen = false"
                                class="flex items-center justify-between border-t border-slate-100 py-2 text-sm hover:bg-slate-50"
                                ><span>{{ item.label }}</span
                                ><strong
                                    :class="
                                        [
                                            'uncertain',
                                            'failed',
                                            'delayed',
                                        ].includes(item.key)
                                            ? 'text-red-800'
                                            : 'text-amber-800'
                                    "
                                    >{{ notices[item.key] }}</strong
                                ></Link
                            >
                            <div
                                class="mt-2 flex flex-wrap gap-3 border-t pt-2 text-xs"
                            >
                                <button
                                    type="button"
                                    @click="settingsOpen = !settingsOpen"
                                >
                                    Preferences
                                </button>
                                <button
                                    type="button"
                                    @click="historyOpen = !historyOpen"
                                >
                                    History ({{ unread }} unread)
                                </button>
                                <button type="button" @click="markRead">
                                    Mark history read
                                </button>
                            </div>
                            <div
                                v-if="settingsOpen"
                                class="mt-2 space-y-2 rounded-md border border-slate-200 p-2 text-sm"
                            >
                                <label class="block"
                                    ><input
                                        v-model="prefs.desktop"
                                        type="checkbox"
                                        @change="
                                            prefs.desktop && enableDesktop()
                                        "
                                    />
                                    Desktop alerts</label
                                >
                                <label class="block"
                                    ><input
                                        v-model="prefs.sound"
                                        type="checkbox"
                                        @change="prefs.sound && enableSound()"
                                    />
                                    Sound alerts</label
                                >
                                <button
                                    v-if="prefs.sound"
                                    type="button"
                                    @click="enableSound"
                                    class="text-xs underline"
                                >
                                    Activate sound for this page
                                </button>
                                <label class="block"
                                    ><input
                                        v-model="prefs.email"
                                        type="checkbox"
                                    />
                                    Hourly critical email reminders</label
                                >
                                <label class="block"
                                    ><input
                                        v-model="prefs.support_email"
                                        type="checkbox"
                                    />
                                    Support ticket email alerts</label
                                >
                                <label class="block"
                                    ><input
                                        v-model="prefs.digest"
                                        type="checkbox"
                                    />
                                    Daily email summary</label
                                >
                                <p
                                    v-if="settingsError"
                                    class="text-xs text-red-800"
                                >
                                    {{ settingsError }}
                                </p>
                                <button
                                    type="button"
                                    :disabled="saving"
                                    @click="savePreferences"
                                    class="rounded bg-slate-900 px-3 py-1 text-white"
                                >
                                    Save preferences
                                </button>
                            </div>
                            <div
                                v-if="historyOpen"
                                class="mt-2 max-h-56 overflow-auto text-xs"
                            >
                                <p v-if="!history.length">
                                    No recorded history yet.
                                </p>
                                <div
                                    v-for="event in history"
                                    :key="event.id"
                                    class="border-t py-2"
                                    :class="
                                        !event.read_at ? 'font-semibold' : ''
                                    "
                                >
                                    {{
                                        categories.find(
                                            (c) => c.key === event.category,
                                        )?.label ?? event.category
                                    }}: {{ event.count }} ·
                                    {{ event.created_at }}
                                </div>
                                <p class="mt-2 font-semibold">
                                    Recent email delivery attempts
                                </p>
                                <p
                                    v-for="delivery in deliveries"
                                    :key="delivery.id"
                                >
                                    {{ delivery.slot }} · {{ delivery.status }}
                                </p>
                            </div>
                            <div
                                class="mt-2 flex items-center justify-between border-t pt-2 text-xs"
                            >
                                <label class="flex items-center gap-1"
                                    ><input
                                        v-model="autoRefresh"
                                        type="checkbox"
                                    />
                                    Auto refresh (15s)</label
                                ><button
                                    type="button"
                                    :disabled="loadingNotices"
                                    @click="refreshNotices"
                                    class="font-semibold text-slate-900"
                                >
                                    Refresh
                                </button>
                            </div>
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
<style>
.chipaxia-admin input[type='checkbox'] {
    color-scheme: light;
    accent-color: #2563eb;
    appearance: auto;
}
.chipaxia-admin select {
    color-scheme: light;
    background-color: #ffffff;
    color: #0f172a;
}
.chipaxia-admin select option,
.chipaxia-admin select optgroup {
    background-color: #ffffff;
    color: #0f172a;
}
.chipaxia-admin select option:disabled {
    color: #64748b;
}
</style>
