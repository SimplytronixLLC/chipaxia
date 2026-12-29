<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
defineProps<{vendors:{id:number;company:string;name:string}[];rfqs:{id:number;reference:string;part_number:string;quantity:number}[];offers:{id:number;company:string;part_number:string;reference:string;available_quantity:number;cost:string;lead_time:string;status:string}[]}>();
const form=useForm({rfq_id:'',vendor_ids:[] as number[]});
</script>
<template><Head title="Vendor Network Administration"/>
<main class="mx-auto max-w-6xl space-y-6 p-6">
<Link href="/admin">Admin dashboard</Link><h1 class="text-3xl font-semibold">Vendor Network</h1>
<form class="space-y-4 rounded-lg border p-4" @submit.prevent="form.post('/admin/vendor-network/invite',{preserveScroll:true,onSuccess:()=>form.reset()})">
<h2 class="text-xl font-semibold">Distribute requirement</h2>
<select v-model="form.rfq_id" required class="w-full rounded border p-2"><option value="">Select RFQ</option><option v-for="r in rfqs" :key="r.id" :value="String(r.id)">{{r.reference}} · {{r.part_number}} · {{r.quantity}} Pcs</option></select>
<div class="max-h-64 overflow-auto"><label v-for="v in vendors" :key="v.id" class="block p-2"><input v-model="form.vendor_ids" type="checkbox" :value="v.id"/> {{v.company || v.name}}</label></div>
<p v-for="(error,key) in form.errors" :key="key" class="text-red-600">{{error}}</p>
<button :disabled="form.processing || !form.vendor_ids.length" class="rounded bg-slate-900 px-4 py-2 text-white">Assign to selected vendors</button>
</form><h2 class="text-xl font-semibold">Received offers</h2>
<div class="overflow-x-auto"><table class="w-full text-left text-sm"><thead><tr><th>RFQ</th><th>Vendor</th><th>Part</th><th>Quantity</th><th>USD/pc</th><th>Lead time</th><th>Status</th></tr></thead><tbody><tr v-for="o in offers" :key="o.id" class="border-t"><td>{{o.reference}}</td><td>{{o.company}}</td><td>{{o.part_number}}</td><td>{{o.available_quantity}}</td><td>{{o.cost}}</td><td>{{o.lead_time}}</td><td>{{o.status}}</td></tr></tbody></table></div>
</main></template>
