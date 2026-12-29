<script setup lang="ts">
import {Head,Link,useForm} from '@inertiajs/vue3';
type Order={id:number;erp_order_reference:string;part_number:string;quantity:number;cost:string;status:string;inspection_status:string;carrier:string|null;tracking_number:string|null;company?:string};
defineProps<{admin:boolean;orders:Order[];eligible:{id:number;part_number:string;quantity:number}[]}>();
const issue=useForm({vendor_response_id:'',erp_order_reference:'',confirmed:false});
const action=useForm({action:'',carrier:'',tracking_number:''});
function update(id:number,name:string){action.action=name;action.post('/vendor/orders/'+id+'/update',{preserveScroll:true,onSuccess:()=>action.reset()});}
</script>
<template><Head title="Vendor Orders"/><main class="mx-auto max-w-6xl space-y-5 p-6">
<Link :href="admin?'/admin/vendor-network':'/vendor'">Back to workspace</Link><h1 class="text-3xl font-semibold">Purchase orders</h1>
<form v-if="admin" class="space-y-3 rounded border p-4" @submit.prevent="issue.post('/admin/vendor-orders',{onSuccess:()=>issue.reset()})">
<h2 class="font-semibold">Record existing Dolibarr purchase order</h2><p>Create and approve the actual PO in Dolibarr first. This form does not create an ERP order.</p>
<select v-model="issue.vendor_response_id" required class="block w-full rounded border p-2"><option value="">Select accepted offer</option><option v-for="o in eligible" :key="o.id" :value="String(o.id)">{{o.part_number}} · {{o.quantity}} Pcs</option></select>
<input v-model="issue.erp_order_reference" required placeholder="ERP purchase order reference" class="block w-full rounded border p-2"/>
<label><input v-model="issue.confirmed" type="checkbox" required/> I verified the approved PO, supplier, quantity and price in ERP.</label>
<p v-for="(e,k) in issue.errors" :key="k" class="text-red-600">{{e}}</p><button :disabled="issue.processing || !issue.confirmed" class="rounded bg-slate-900 p-2 text-white">Record purchase order</button></form>
<section v-for="o in orders" :key="o.id" class="space-y-2 rounded border p-4">
<strong>{{o.erp_order_reference}} · {{o.part_number}}</strong><p>{{o.company}} {{o.quantity}} Pcs · USD {{o.cost}}/pc</p><p>{{o.status}} · Inspection: {{o.inspection_status}}</p><p v-if="o.tracking_number">{{o.carrier}} · {{o.tracking_number}}</p>
<button v-if="!admin && o.status==='issued'" :disabled="action.processing" class="rounded border p-2" @click="update(o.id,'acknowledge')">Acknowledge</button>
<form v-if="!admin && o.status==='acknowledged'" class="space-y-2" @submit.prevent="update(o.id,'ship')"><input v-model="action.carrier" required placeholder="Carrier" class="rounded border p-2"/><input v-model="action.tracking_number" required placeholder="Tracking number" class="rounded border p-2"/><button :disabled="action.processing" class="rounded border p-2">Confirm shipment</button></form>
<button v-if="admin && o.status==='shipped'" :disabled="action.processing" class="rounded border p-2" @click="update(o.id,'receive')">Confirm receipt</button>
<div v-if="admin && o.status==='received' && o.inspection_status==='pending'" class="flex gap-2"><button :disabled="action.processing" class="rounded border p-2" @click="update(o.id,'pass')">Pass inspection</button><button :disabled="action.processing" class="rounded border p-2" @click="update(o.id,'fail')">Fail inspection</button></div>
</section><p v-for="(e,k) in action.errors" :key="k" class="text-red-600">{{e}}</p></main></template>
