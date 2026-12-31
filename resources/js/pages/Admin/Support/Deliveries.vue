<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import AdminLayout from '@/layouts/AdminLayout.vue';
defineProps<{
    outbox: Record<string, number>;
    deliveries: {
        data: {
            id: number;
            support_ticket_event_id: number;
            user_id: number;
            status: string;
            attempts: number;
            error_code: string | null;
            updated_at: string;
        }[];
        links: { url: string | null; label: string; active: boolean }[];
    };
}>();
</script>
<template>
    <Head title="Support delivery monitoring" />
    <AdminLayout>
        <template #title>Support delivery monitoring</template>
        <div class="space-y-4 p-4">
            <Link href="/admin/support" class="text-sm underline"
                >Back to support tickets</Link
            >
            <div class="grid grid-cols-2 gap-3 md:grid-cols-5">
                <div
                    v-for="(count, status) in outbox"
                    :key="status"
                    class="rounded border p-3"
                >
                    <div class="capitalize">{{ status }}</div>
                    <strong>{{ count }}</strong>
                </div>
            </div>
            <p class="text-sm">
                Uncertain deliveries require manual investigation. Do not resend
                automatically.
            </p>
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Event</th>
                            <th>User</th>
                            <th>Status</th>
                            <th>Attempts</th>
                            <th>Error</th>
                            <th>Updated</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="d in deliveries.data"
                            :key="d.id"
                            class="border-t"
                        >
                            <td>{{ d.id }}</td>
                            <td>{{ d.support_ticket_event_id }}</td>
                            <td>{{ d.user_id }}</td>
                            <td>{{ d.status }}</td>
                            <td>{{ d.attempts }}</td>
                            <td>{{ d.error_code }}</td>
                            <td>{{ d.updated_at }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <div class="flex flex-wrap gap-3">
                <template v-for="(link, i) in deliveries.links" :key="i"
                    ><Link
                        v-if="link.url"
                        :href="link.url"
                        :class="link.active ? 'font-bold' : ''"
                        >{{
                            link.label
                                .replace('&laquo;', '')
                                .replace('&raquo;', '')
                        }}</Link
                    ></template
                >
            </div>
        </div>
    </AdminLayout>
</template>
