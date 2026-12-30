<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
const props=defineProps<{links:{user_id:number;supplier_reference:string}[];mappings:{supplier_reference:string;erp_supplier_code:string}[];vendors:{id:number;company:string;name:string}[];rfqs:{id:number;reference:string;part_number:string;quantity:number}[];offers:{id:number;user_id:number;company:string;part_number:string;reference:string;available_quantity:number;cost:string;lead_time:string;status:string}[]}>();
const form=useForm({rfq_id:'',vendor_ids:[] as number[]});
const mapping=useForm({user_id:'',supplier_reference:''});
const acceptance=useForm({supplier_reference:''});
function linked(id:number){return props.links.find(l=>l.user_id===id)?.supplier_reference || '';}
function accept(id:number,userId:number){const supplier=linked(userId);if(!supplier || !window.confirm('Accept this offer and queue supplier proposal synchronization?'))return;acceptance.supplier_reference=supplier;acceptance.post('/admin/vendor-network/offers/'+id+'/accept',{preserveScroll:true});}
const recommendations=ref<{id:number;company:string;historical_offers:number;last_offer_at:string}[]>([]);
const recommendationError=ref('');
const recommendationLoading=ref(false);
async function recommend(){
    if(!form.rfq_id)return;
    const rfq=form.rfq_id;
    recommendationLoading.value=true;recommendationError.value='';recommendations.value=[];
    try{
        const response=await fetch('/admin/vendor-network/recommend?rfq_id='+encodeURIComponent(rfq),{headers:{Accept:'application/json'},credentials:'same-origin'});
        if(!response.ok)throw new Error('Unable to load recommendations.');
        const data=await response.json();
        if(form.rfq_id===rfq)recommendations.value=data.matches;
    }catch{recommendationError.value='Unable to load recommendations.';}finally{recommendationLoading.value=false;}
}
</script>
<template><Head title="Vendor Network Administration"/>
<main class="mx-auto max-w-6xl space-y-6 p-6">
<Link href="/admin">Admin dashboard</Link><h1 class="text-3xl font-semibold">Vendor Network</h1><nav class="flex gap-4"><Link href="/admin/vendor-orders">Purchase orders</Link><Link href="/admin/vendor-finance">Vendor finance</Link></nav>
<form class="space-y-3 rounded-lg border p-4" @submit.prevent="mapping.post('/admin/vendor-network/link',{preserveScroll:true,onSuccess:()=>mapping.reset()})">
<h2 class="text-xl font-semibold">Link vendor to ERP supplier</h2>
<select v-model="mapping.user_id" required class="w-full rounded border p-2"><option value="">Select vendor</option><option v-for="v in vendors" :key="v.id" :value="String(v.id)" :disabled="!!linked(v.id)">{{v.company || v.name}} {{linked(v.id)}}</option></select>
<select v-model="mapping.supplier_reference" required class="w-full rounded border p-2"><option value="">Select active ERP mapping</option><option v-for="m in mappings" :key="m.supplier_reference" :value="m.supplier_reference">{{m.supplier_reference}} · {{m.erp_supplier_code}}</option></select>
<p v-for="(error,key) in mapping.errors" :key="key" class="text-red-600">{{error}}</p>
<button :disabled="mapping.processing" class="rounded bg-slate-900 px-4 py-2 text-white">Confirm supplier identity and link</button></form>
<form class="space-y-4 rounded-lg border p-4" @submit.prevent="form.post('/admin/vendor-network/invite',{preserveScroll:true,onSuccess:()=>form.reset()})">
<h2 class="text-xl font-semibold">Distribute requirement</h2>
<select v-model="form.rfq_id" @change="recommendations=[];form.vendor_ids=[]" required class="w-full rounded border p-2"><option value="">Select RFQ</option><option v-for="r in rfqs" :key="r.id" :value="String(r.id)">{{r.reference}} · {{r.part_number}} · {{r.quantity}} Pcs</option></select>
<button type="button" :disabled="!form.rfq_id || recommendationLoading" class="rounded border px-3 py-2" @click="recommend">Find matching vendors</button>
<p v-if="recommendationError" class="text-red-600">{{recommendationError}}</p>
<div v-if="recommendations.length" class="space-y-2 rounded border p-3"><p>Historical matches, not confirmed stock.</p><label v-for="v in recommendations" :key="v.id" class="block"><input v-model="form.vendor_ids" type="checkbox" :value="v.id"/> {{v.company}} · {{v.historical_offers}} previous offers</label></div>
<div class="max-h-64 overflow-auto"><label v-for="v in vendors" :key="v.id" class="block p-2"><input v-model="form.vendor_ids" type="checkbox" :value="v.id"/> {{v.company || v.name}}</label></div>
<p v-for="(error,key) in form.errors" :key="key" class="text-red-600">{{error}}</p>
<button :disabled="form.processing || !form.vendor_ids.length" class="rounded bg-slate-900 px-4 py-2 text-white">Assign to selected vendors</button>
</form><h2 class="text-xl font-semibold">Received offers</h2>
<div class="overflow-x-auto"><table class="w-full text-left text-sm"><thead><tr><th>RFQ</th><th>Vendor</th><th>Part</th><th>Quantity</th><th>USD/pc</th><th>Lead time</th><th>Status</th><th>Action</th></tr></thead><tbody><tr v-for="o in offers" :key="o.id" class="border-t"><td>{{o.reference}}</td><td>{{o.company}}</td><td>{{o.part_number}}</td><td>{{o.available_quantity}}</td><td>{{o.cost}}</td><td>{{o.lead_time}}</td><td>{{o.status}}</td><td><button v-if="o.status==='submitted' && linked(o.user_id)" :disabled="acceptance.processing" class="rounded border px-2 py-1" @click="accept(o.id,o.user_id)">Accept</button><span v-else-if="o.status==='submitted'">Link supplier first</span></td></tr></tbody></table></div>
<p v-for="(error,key) in acceptance.errors" :key="key" class="text-red-600">{{error}}</p></main></template>
