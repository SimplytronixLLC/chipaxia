<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
type Requirement = { id:number; part_number:string; manufacturer:string; quantity:number };
defineProps<{approved:boolean; requirements:{data:Requirement[];next_page_url:string|null;prev_page_url:string|null}|null; offers:{id:number;part_number:string;available_quantity:number;cost:string;status:string}[]}>();
const selected=ref<number|null>(null);
const form=useForm({available_quantity:1,cost:'',date_code:'',lead_time:'',part_condition:'Original New',packaging:''});
function submit(id:number){form.post('/vendor/requirements/'+id+'/offer',{preserveScroll:true,onSuccess:()=>{selected.value=null;form.reset();}});}
</script>
<template>
<Head title="Vendor Workspace"/>
<main class="mx-auto max-w-6xl space-y-6 p-6">
<h1 class="text-3xl font-semibold">Vendor Workspace</h1>
<p v-if="!approved">Access requires an approved stockist or distributor account. Contact Chipaxia for account review.</p>
<template v-else>
<Link href="/my-stock" class="inline-block rounded bg-slate-900 px-4 py-2 text-white">Manage inventory</Link>
<nav class="flex gap-4"><Link href="/vendor/orders">Purchase orders</Link><Link href="/vendor/finance">Invoices and payments</Link></nav><h2 class="text-xl font-semibold">Incoming requirements</h2>
<p v-if="!requirements?.data.length">No open requirements.</p>
<section v-for="r in requirements?.data" :key="r.id" class="space-y-3 rounded-lg border p-4">
<div class="flex flex-wrap items-center justify-between gap-2"><div><strong>{{r.part_number}}</strong><p>{{r.manufacturer}} · {{r.quantity}} Pcs</p></div><button class="rounded border px-3 py-2" @click="selected=r.id;form.reset();form.clearErrors()">Submit offer</button></div>
<form v-if="selected===r.id" class="grid gap-3 sm:grid-cols-2" @submit.prevent="submit(r.id)">
<label>Available quantity<input v-model.number="form.available_quantity" type="number" min="1" required class="block w-full rounded border p-2"/></label>
<label>Unit cost USD<input v-model="form.cost" type="number" min="0.0001" step="0.0001" required class="block w-full rounded border p-2"/></label>
<label>Date code<input v-model="form.date_code" required class="block w-full rounded border p-2"/></label>
<label>Lead time<input v-model="form.lead_time" required class="block w-full rounded border p-2"/></label>
<label>Condition<select v-model="form.part_condition" class="block w-full rounded border p-2"><option v-for="c in ['Original New','NOS','Original New - Open Packaging','Refurbished','Used/Pulled','Other']" :key="c">{{c}}</option></select></label>
<label>Packaging<input v-model="form.packaging" class="block w-full rounded border p-2"/></label>
<p v-for="(error,key) in form.errors" :key="key" class="text-red-600">{{error}}</p>
<button :disabled="form.processing" class="rounded bg-slate-900 p-2 text-white">Send offer</button>
</form></section>
<div class="flex gap-4"><Link v-if="requirements?.prev_page_url" :href="requirements.prev_page_url">Previous</Link><Link v-if="requirements?.next_page_url" :href="requirements.next_page_url">Next</Link></div>
<h2 class="text-xl font-semibold">My offers</h2>
<div v-for="o in offers" :key="o.id" class="rounded border p-3">{{o.part_number}} · {{o.available_quantity}} Pcs · USD {{o.cost}} · {{o.status}}</div>
</template></main></template>
