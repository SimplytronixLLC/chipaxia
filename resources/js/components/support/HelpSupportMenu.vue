<script setup lang="ts">
import { computed } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import {
    CircleHelp,
    ChevronDown,
    Ticket,
    PlusCircle,
} from '@lucide/vue';

import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
const page = usePage();
const unread = computed(() => Number(page.props.supportUnread ?? 0));
</script>

<template>
    <DropdownMenu>
        <DropdownMenuTrigger as-child>
            <button
                type="button"
                aria-label="Help and Support"
                class="inline-flex h-9 items-center justify-center
                       gap-2 rounded-md px-2 text-sm font-medium
                       transition-colors hover:bg-muted
                       focus-visible:outline-none
                       focus-visible:ring-2 focus-visible:ring-ring
                       sm:px-3"
            >
                <CircleHelp class="size-5 shrink-0" />
                <span v-if="unread > 0" class="rounded-full bg-primary px-2 text-xs text-primary-foreground" :aria-label="`${unread} unread support tickets`">{{ unread }}</span>

                <span class="hidden md:inline">
                    Help &amp; Support
                </span>

                <ChevronDown
                    class="hidden size-3 text-muted-foreground md:block"
                />
            </button>
        </DropdownMenuTrigger>

        <DropdownMenuContent
            align="end"
            :side-offset="8"
            class="w-64"
        >
            <DropdownMenuLabel>
                Help &amp; Support
            </DropdownMenuLabel>

            <DropdownMenuSeparator />
            <DropdownMenuItem as-child><Link href="/help">Help Centre</Link></DropdownMenuItem>
            <DropdownMenuItem as-child><Link href="/help/assistant">Help Assistant</Link></DropdownMenuItem>

            <DropdownMenuItem as-child>
                <Link
                    href="/support/tickets"
                    class="flex cursor-pointer items-center gap-3 p-3"
                >
                    <Ticket class="size-5 shrink-0" />

                    <div class="flex flex-col gap-1">
                        <span class="text-sm font-medium">
                            My Support Tickets
                        </span>

                        <span class="text-xs text-muted-foreground">
                            Track and manage your requests
                        </span>
                    </div>
                </Link>
            </DropdownMenuItem>

            <DropdownMenuItem as-child>
                <Link
                    href="/support/tickets/create"
                    class="flex cursor-pointer items-center gap-3 p-3"
                >
                    <PlusCircle class="size-5 shrink-0" />

                    <div class="flex flex-col gap-1">
                        <span class="text-sm font-medium">
                            Create Support Ticket
                        </span>

                        <span class="text-xs text-muted-foreground">
                            Contact our support team
                        </span>
                    </div>
                </Link>
            </DropdownMenuItem>
        </DropdownMenuContent>
    </DropdownMenu>
</template>