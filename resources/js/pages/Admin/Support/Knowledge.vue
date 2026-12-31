<script setup lang="ts">
import AdminLayout from '@/layouts/AdminLayout.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
type Article = {
    id: number;
    title: string;
    category: string;
    audience: string;
    body: string;
    destination: string | null;
    published: boolean | number;
};
defineProps<{
    articles: {
        data: Article[];
        prev_page_url: string | null;
        next_page_url: string | null;
    };
    destinations: string[];
}>();
const editing = ref<number | null>(null);
const form = useForm({
    title: '',
    category: '',
    audience: 'all',
    body: '',
    destination: null as string | null,
    published: false,
});
function select(a: Article) {
    editing.value = a.id;
    form.title = a.title;
    form.category = a.category;
    form.audience = a.audience;
    form.body = a.body;
    form.destination = a.destination;
    form.published = Boolean(a.published);
    form.clearErrors();
}
function reset() {
    editing.value = null;
    form.reset();
    form.clearErrors();
}
function save() {
    const options = { preserveScroll: true, onSuccess: reset };
    if (editing.value === null) form.post('/admin/knowledge-base', options);
    else form.put(`/admin/knowledge-base/${editing.value}`, options);
}
</script>
<template>
    <Head title="Knowledge Base" /><AdminLayout title="Knowledge Base"
        ><div class="space-y-5 p-4">
            <form class="space-y-3 rounded border p-4" @submit.prevent="save">
                <h2 class="font-semibold">
                    {{ editing === null ? 'New article' : 'Edit article' }}
                </h2>
                <label class="block"
                    >Title<input
                        v-model="form.title"
                        required
                        maxlength="180"
                        class="block w-full rounded border bg-background p-2" /></label
                ><label class="block"
                    >Category<input
                        v-model="form.category"
                        required
                        maxlength="80"
                        class="block w-full rounded border bg-background p-2" /></label
                ><label class="block"
                    >Audience<select
                        v-model="form.audience"
                        class="block rounded border p-2"
                    >
                        <option
                            v-for="a in ['all', 'buyer', 'vendor', 'admin']"
                            :key="a"
                        >
                            {{ a }}
                        </option>
                    </select></label
                ><label class="block"
                    >Article content<textarea
                        v-model="form.body"
                        required
                        maxlength="12000"
                        rows="6"
                        class="block w-full rounded border bg-background p-2"
                    /></label
                ><label class="block"
                    >Feature link<select
                        v-model="form.destination"
                        class="block rounded border p-2"
                    >
                        <option :value="null">None</option>
                        <option v-for="d in destinations" :key="d">
                            {{ d }}
                        </option>
                    </select></label
                ><label class="flex gap-2"
                    ><input
                        v-model="form.published"
                        type="checkbox"
                    />Published</label
                >
                <p
                    v-for="(e, k) in form.errors"
                    :key="k"
                    class="text-sm text-red-600"
                >
                    {{ e }}
                </p>
                <button
                    :disabled="form.processing"
                    class="rounded bg-blue-700 px-4 py-2 text-white"
                >
                    Save article</button
                ><button type="button" class="ml-3 underline" @click="reset">
                    New / reset
                </button>
            </form>
            <div
                v-for="a in articles.data"
                :key="a.id"
                class="flex flex-wrap items-center justify-between gap-2 rounded border p-3"
            >
                <div>
                    <strong>{{ a.title }}</strong>
                    <p class="text-sm">
                        {{ a.category }} · {{ a.audience }} ·
                        {{ a.published ? 'Published' : 'Draft' }}
                    </p>
                </div>
                <button class="underline" @click="select(a)">Edit</button>
            </div>
            <div class="flex gap-4">
                <Link
                    v-if="articles.prev_page_url"
                    :href="articles.prev_page_url"
                    >Previous</Link
                ><Link
                    v-if="articles.next_page_url"
                    :href="articles.next_page_url"
                    >Next</Link
                >
            </div>
        </div></AdminLayout
    >
</template>
