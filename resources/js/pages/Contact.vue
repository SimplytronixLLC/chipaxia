<script setup lang="ts">
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

const email = computed(() => usePage().props.contactEmail as string);

const form = useForm({ name: '', email: '', company: '', message: '' });
const submit = () =>
    form.post('/contact', {
        preserveScroll: true,
        onSuccess: () => form.reset(),
    });
</script>

<template>
    <Head title="Contact Us — Chipaxia" />

    <div class="mx-auto max-w-2xl px-4 py-12 sm:px-6">
        <h1 class="text-3xl font-semibold tracking-tight text-foreground">
            Contact us
        </h1>
        <p class="mt-3 text-sm text-muted-foreground">
            Email
            <a
                :href="`mailto:${email}`"
                class="font-semibold text-foreground underline"
                >{{ email }}</a
            >
            or use the form below. For part pricing, please
            <Link href="/rfq" class="font-semibold text-foreground underline"
                >submit an RFQ</Link
            >.
        </p>

        <form
            class="mt-8 space-y-4 rounded-xl border border-border bg-card p-6"
            @submit.prevent="submit"
        >
            <div>
                <label
                    for="name"
                    class="block text-xs font-semibold text-foreground"
                    >Name</label
                >
                <input
                    id="name"
                    v-model="form.name"
                    type="text"
                    required
                    class="mt-1.5 w-full rounded-md border border-input bg-background px-3 py-2.5 text-sm focus:ring-2 focus:ring-brand focus:outline-none"
                />
                <p
                    v-if="form.errors.name"
                    class="mt-1 text-xs text-destructive"
                >
                    {{ form.errors.name }}
                </p>
            </div>
            <div>
                <label
                    for="email"
                    class="block text-xs font-semibold text-foreground"
                    >Email</label
                >
                <input
                    id="email"
                    v-model="form.email"
                    type="email"
                    required
                    class="mt-1.5 w-full rounded-md border border-input bg-background px-3 py-2.5 text-sm focus:ring-2 focus:ring-brand focus:outline-none"
                />
                <p
                    v-if="form.errors.email"
                    class="mt-1 text-xs text-destructive"
                >
                    {{ form.errors.email }}
                </p>
            </div>
            <div>
                <label
                    for="company"
                    class="block text-xs font-semibold text-foreground"
                    >Company (optional)</label
                >
                <input
                    id="company"
                    v-model="form.company"
                    type="text"
                    class="mt-1.5 w-full rounded-md border border-input bg-background px-3 py-2.5 text-sm focus:ring-2 focus:ring-brand focus:outline-none"
                />
                <p
                    v-if="form.errors.company"
                    class="mt-1 text-xs text-destructive"
                >
                    {{ form.errors.company }}
                </p>
            </div>
            <div>
                <label
                    for="message"
                    class="block text-xs font-semibold text-foreground"
                    >Message</label
                >
                <textarea
                    id="message"
                    v-model="form.message"
                    rows="5"
                    required
                    maxlength="3000"
                    class="mt-1.5 w-full rounded-md border border-input bg-background px-3 py-2.5 text-sm focus:ring-2 focus:ring-brand focus:outline-none"
                />
                <p
                    v-if="form.errors.message"
                    class="mt-1 text-xs text-destructive"
                >
                    {{ form.errors.message }}
                </p>
            </div>
            <button
                type="submit"
                :disabled="form.processing"
                class="rounded-md bg-brand px-6 py-2.5 text-sm font-semibold text-brand-foreground disabled:opacity-60"
            >
                {{ form.processing ? 'Sending…' : 'Send message' }}
            </button>
        </form>
    </div>
</template>
