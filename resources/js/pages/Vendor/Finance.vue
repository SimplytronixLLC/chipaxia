<script setup lang="ts">
import {Head,Link,useForm} from '@inertiajs/vue3';
defineProps<{admin:boolean;orders:{id:number;erp_order_reference:string}[];records:{data:{id:number;invoice_reference:string;erp_order_reference:string;amount_cents:number;paid_cents:number;due_date:string|null;verified_at:string}[];next_page_url:string|null;prev_page_url:string|null}}>();
const form=useForm({vendor_order_id:'',invoice_reference:'',amount_cents:0,paid_cents:0,due_date:'',confirmed:false});
const money=(c:number)=>new Intl.NumberFormat('en-US',{style:'currency',currency:'USD'}).format(c/100);
</script>
<template><Head title="Vendor Finance"/><main class="mx-auto max-w-6xl space-y-5 p-6"><Link :href="admin?'/admin/vendor-network':'/vendor'">Back to workspace</Link><h1 class="text-3xl font-semibold">Invoices and payments</h1><p>USD · Last manually verified ERP balances. This workspace does not initiate payments.</p>
<form v-if="admin" class="space-y-3 rounded border p-4" @submit.prevent="form.post('/admin/vendor-finance',{preserveScroll:true,onSuccess:()=>form.reset()})">
<h2 class="font-semibold">Record verified ERP invoice or update payment balance</h2>
<select v-model="form.vendor_order_id" required class="block w-full rounded border p-2"><option value="">Select purchase order</option><option v-for="o in orders" :key="o.id" :value="String(o.id)">{{o.erp_order_reference}}</option></select>
<input v-model="form.invoice_reference" required placeholder="ERP invoice reference" class="block w-full rounded border p-2"/>
<label>Invoice amount in US cents (100 = $1.00)<input v-model.number="form.amount_cents" type="number" min="1" required class="block w-full rounded border p-2"/></label>
<label>Total paid in US cents<input v-model.number="form.paid_cents" type="number" min="0" :max="form.amount_cents" required class="block w-full rounded border p-2"/></label>
<p>Invoice {{money(form.amount_cents)}} · Outstanding {{money(form.amount_cents-form.paid_cents)}}</p>
<label>Due date<input v-model="form.due_date" type="date" class="block rounded border p-2"/></label>
<label><input v-model="form.confirmed" type="checkbox" required/> I verified this invoice and cumulative payments in Dolibarr.</label>
<p v-for="(e,k) in form.errors" :key="k" class="text-red-600">{{e}}</p><button :disabled="form.processing || !form.confirmed" class="rounded bg-slate-900 p-2 text-white">Save verified balance</button></form>
<section v-for="r in records.data" :key="r.id" class="rounded border p-4"><strong>{{r.invoice_reference}} · {{r.erp_order_reference}}</strong><p>Invoice {{money(r.amount_cents)}} · Paid {{money(r.paid_cents)}} · Outstanding {{money(r.amount_cents-r.paid_cents)}}</p><p>{{r.paid_cents===r.amount_cents?'Paid':r.paid_cents>0?'Partially paid':'Unpaid'}} · Due {{r.due_date || 'Not recorded'}}</p><p class="text-sm">Last verified: {{r.verified_at}}</p></section><div class="flex gap-4"><Link v-if="records.prev_page_url" :href="records.prev_page_url">Previous</Link><Link v-if="records.next_page_url" :href="records.next_page_url">Next</Link></div></main></template>
