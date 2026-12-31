<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import AdminLayout from '@/layouts/AdminLayout.vue';

defineProps<{
    users: {
        data: Array<{
            id: number;
            name: string;
            email: string;
            company: string | null;
            phone: string | null;
            account_type: string;
            account_status: string;
            email_verified_at: string | null;
            created_at: string;
        }>;
        links: Array<{ url: string | null; label: string; active: boolean }>;
    };
    types: string[];
    statuses: string[];
    filters: { type: string };
}>();

const label = (value: string) =>
    value === 'oem' ? 'OEM' : value.charAt(0).toUpperCase() + value.slice(1);

const valueOf = (event: Event) => (event.target as HTMLSelectElement).value;

const filterBy = (type: string) =>
    router.get('/admin/users', { type: type || undefined });

const update = (id: number, data: Record<string, string>) =>
    router.patch(`/admin/users/${id}`, data, { preserveScroll: true });
</script>

<template>
    <Head title="Users — Chipaxia Admin" />
    <AdminLayout>
        <template #title>Users</template>
        <template #actions>
            <select
                :value="filters.type"
                class="rounded-md border border-slate-300 bg-white px-3 py-2 text-xs text-slate-950"
                @change="filterBy(valueOf($event))"
            >
                <option value="">All types</option>
                <option v-for="type in types" :key="type" :value="type">
                    {{ label(type) }}
                </option>
            </select>
        </template>

        <div
            class="overflow-x-auto rounded-xl border border-slate-200 bg-white shadow-sm"
        >
            <table class="w-full text-left text-sm">
                <thead
                    class="border-b border-slate-200 bg-slate-50 text-[11px] font-semibold text-slate-600 uppercase"
                >
                    <tr>
                        <th class="px-5 py-3">Company</th>
                        <th class="px-5 py-3">Contact</th>
                        <th class="px-5 py-3">Signed up</th>
                        <th class="px-5 py-3">Type</th>
                        <th class="px-5 py-3">Status</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200">
                    <tr v-for="user in users.data" :key="user.id">
                        <td class="px-5 py-3">
                            <p class="font-semibold text-slate-950">
                                {{ user.company ?? '—' }}
                            </p>
                            <p class="text-xs text-slate-500">
                                {{ user.name }}
                            </p>
                        </td>
                        <td class="px-5 py-3 text-xs text-slate-700">
                            <p>
                                {{ user.email }}
                                <span
                                    v-if="!user.email_verified_at"
                                    class="text-amber-700"
                                    >(unverified)</span
                                >
                            </p>
                            <p>{{ user.phone ?? '—' }}</p>
                        </td>
                        <td class="px-5 py-3 text-xs text-slate-700">
                            {{ user.created_at.slice(0, 10) }}
                        </td>
                        <td class="px-5 py-3">
                            <select
                                :value="user.account_type"
                                class="rounded-md border border-slate-300 bg-white px-2 py-1 text-xs text-slate-950"
                                @change="
                                    update(user.id, {
                                        account_type: valueOf($event),
                                    })
                                "
                            >
                                <option
                                    v-for="type in types"
                                    :key="type"
                                    :value="type"
                                >
                                    {{ label(type) }}
                                </option>
                            </select>
                        </td>
                        <td class="px-5 py-3">
                            <select
                                :value="user.account_status"
                                class="rounded-md border border-slate-300 bg-white px-2 py-1 text-xs text-slate-950"
                                @change="
                                    update(user.id, {
                                        account_status: valueOf($event),
                                    })
                                "
                            >
                                <option
                                    v-for="status in statuses"
                                    :key="status"
                                    :value="status"
                                >
                                    {{ label(status) }}
                                </option>
                            </select>
                        </td>
                    </tr>
                    <tr v-if="!users.data.length">
                        <td
                            colspan="5"
                            class="px-5 py-10 text-center text-xs text-slate-500"
                        >
                            No users found.
                        </td>
                    </tr>
                </tbody>
            </table>
            <div
                v-if="users.links.length > 3"
                class="flex flex-wrap justify-end gap-1 border-t border-slate-200 bg-slate-50 px-5 py-3"
            >
                <Link
                    v-for="link in users.links"
                    :key="link.label"
                    :href="link.url ?? ''"
                    v-html="link.label"
                    class="rounded px-2.5 py-1 text-xs font-medium"
                    :class="[
                        link.active
                            ? 'bg-[#0b1220] text-amber-400'
                            : 'text-slate-700 hover:bg-slate-200',
                        !link.url ? 'pointer-events-none opacity-40' : '',
                    ]"
                />
            </div>
        </div>
    </AdminLayout>
</template>
