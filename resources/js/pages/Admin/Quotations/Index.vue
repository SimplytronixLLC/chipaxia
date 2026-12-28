<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import AdminLayout from '@/layouts/AdminLayout.vue';
import AdminChoice from '@/components/AdminChoice.vue';

type Rfq = {id:number;reference:string;company:string;contact_name:string;contact_email:string;country_code:string|null;part_number:string;manufacturer:string|null;quantity:number};
type Line = {part_number:string;manufacturer:string;quantity:number;date_code:string;lead_time:string;part_condition:string;supplier_reference:string;cost:string;price:string};
const props=defineProps<{rfqs:Rfq[];quotations:{id:number;customer_company:string;currency:string;status:string;valid_until:string}[]}>();
const blank=():Line=>({part_number:'',manufacturer:'',quantity:1,date_code:'',lead_time:'',part_condition:'Original New',supplier_reference:'',cost:'',price:''});
const date=new Date(); date.setDate(date.getDate()+7);
const form=useForm({rfq_id:0,currency:'USD',valid_until:date.toISOString().slice(0,10),payment_terms:'',delivery_terms:'',lines:[blank()]});
const selected=computed(()=>props.rfqs.find(r=>r.id===Number(form.rfq_id)));
function populate(){const r=selected.value;if(r&&form.lines.length===1&&!form.lines[0].part_number){Object.assign(form.lines[0],{part_number:r.part_number,manufacturer:r.manufacturer??'',quantity:r.quantity});}}
function submit(){form.post('/admin/quotations',{preserveScroll:true,onSuccess:()=>{form.reset();}});}
function scaled(value:string):number|null {
    if(!/^\d{1,7}(\.\d{1,4})?$/.test(value)) return null;
    const [whole,fraction='']=value.split('.');
    const n=Number(whole)*10000+Number(fraction.padEnd(4,'0'));
    return n<=10000000000?n:null;
}
function amounts(line:Line){
    const cost=scaled(line.cost),price=scaled(line.price),q=Number(line.quantity);
    if(cost===null||price===null||price===0||!Number.isInteger(q)||q<1||q>1000000)return null;
    return {cost:BigInt(cost)*BigInt(q),revenue:BigInt(price)*BigInt(q)};
}
const totals=computed(()=>{
    let cost=0n,revenue=0n;
    for(const line of form.lines){const a=amounts(line);if(!a)return null;cost+=a.cost;revenue+=a.revenue;}
    return {cost,revenue,profit:revenue-cost,margin:revenue?Number((revenue-cost)*10000n/revenue)/100:0};
});
function money(value:bigint){const abs=value<0n?-value:value;return (value<0n?'-':'')+String(abs/10000n)+'.'+String(abs%10000n).padStart(4,'0');}
const targetMargin=ref('20');
function calculatePrice(line:Line){
    const cost=scaled(line.cost),m=Number(targetMargin.value);
    if(cost===null||cost===0||!/^\d{1,2}(\.\d{1,2})?$/.test(targetMargin.value)||m<0||m>95)return;
    const d=10000-Math.round(m*100),p=Math.ceil(cost*10000/d);
    if(p<=10000000000)line.price=(p/10000).toFixed(4);
}
const conditions=['Original New','NOS','Original New - Open Packaging','Refurbished','Used/Pulled','Other'];
const fields=[{key:'part_number',label:'Part number'},{key:'manufacturer',label:'Manufacturer'},{key:'date_code',label:'Date code'},{key:'lead_time',label:'Lead time'},{key:'supplier_reference',label:'Supplier reference (internal)'},{key:'cost',label:'Unit cost (internal)'},{key:'price',label:'Unit selling price'}] as const;
</script>
<template>
<Head title="Quotations"/>
<AdminLayout>
<div class="space-y-5 p-4 text-slate-900">
<h1 class="text-xl font-semibold">Sales quotations</h1>
<p class="text-sm text-slate-600">Local drafts only. No ERP writes or email dispatch.</p>
<form class="space-y-4 rounded-lg border bg-white p-4" @submit.prevent="submit">
<div class="grid gap-3 md:grid-cols-3">
<label class="text-sm">RFQ<AdminChoice label="RFQ" :model-value="form.rfq_id" :options="rfqs.map(r=>({value:r.id,label:r.reference+' · '+r.company+' · '+r.part_number}))" placeholder="Select RFQ" @update:model-value="form.rfq_id=Number($event);populate()"/></label>
<label class="text-sm">Currency<AdminChoice label="Currency" :model-value="form.currency" :options="['USD','INR'].map(v=>({value:v,label:v}))" @update:model-value="form.currency=String($event)"/></label>
<label class="text-sm">Valid until<input v-model="form.valid_until" type="date" required class="block w-full rounded border p-2"/></label>
</div>
<p v-if="selected" class="text-sm">{{selected.company}} · {{selected.contact_name}} · {{selected.contact_email}} · {{selected.country_code}}</p>
<p class="text-xs text-slate-600">Enter costs and prices in the selected currency. Changing currency does not convert values.</p>
<label class="block text-sm">Target gross margin (%)<input v-model="targetMargin" type="number" min="0" max="95" step="0.01" class="ml-2 w-24 rounded border p-2"/></label>
<div v-for="(line,i) in form.lines" :key="i" class="space-y-2 rounded border p-3">
<div class="flex justify-between"><strong>Line {{i+1}}</strong><button type="button" :disabled="form.lines.length===1" class="text-red-700 disabled:opacity-40" @click="form.lines.splice(i,1)">Remove</button></div>
<div class="grid gap-3 md:grid-cols-3">
<label v-for="field in fields" :key="field.key" class="text-sm">{{field.label}}<input v-model="line[field.key]" :required="field.key!=='supplier_reference'" class="block w-full rounded border p-2"/></label>
<label class="text-sm">Quantity<input v-model.number="line.quantity" type="number" min="1" max="1000000" required class="block w-full rounded border p-2"/></label>
<label class="text-sm">Condition<AdminChoice label="Condition" :model-value="line.part_condition" :options="conditions.map(v=>({value:v,label:v}))" @update:model-value="line.part_condition=String($event)"/></label>
</div>
<button type="button" class="rounded border px-3 py-1 text-sm" @click="calculatePrice(line)">Calculate selling price</button>
<p v-if="amounts(line)" class="text-sm">Line subtotal: {{form.currency}} {{money(amounts(line)!.revenue)}} · Profit: {{money(amounts(line)!.revenue-amounts(line)!.cost)}}</p>
<p v-if="amounts(line)&&amounts(line)!.revenue<amounts(line)!.cost" class="text-sm font-semibold text-red-700">Warning: selling below cost.</p>
</div>
<button type="button" :disabled="form.lines.length>=100" class="rounded border px-3 py-2" @click="form.lines.push(blank())">Add line</button>
<div class="grid gap-3 md:grid-cols-2"><label class="text-sm">Payment terms<textarea v-model="form.payment_terms" class="block w-full rounded border p-2"/></label><label class="text-sm">Delivery terms<textarea v-model="form.delivery_terms" class="block w-full rounded border p-2"/></label></div>
<div v-if="totals" class="grid gap-2 rounded border bg-slate-50 p-3 text-sm md:grid-cols-4"><div>Purchase cost<br/><strong>{{form.currency}} {{money(totals.cost)}}</strong></div><div>Subtotal<br/><strong>{{form.currency}} {{money(totals.revenue)}}</strong></div><div>Gross profit<br/><strong>{{form.currency}} {{money(totals.profit)}}</strong></div><div>Gross margin<br/><strong>{{totals.margin.toFixed(2)}}%</strong></div></div>
<p v-else class="text-sm text-slate-600">Enter valid quantities and prices to calculate totals.</p>
<p class="text-xs text-slate-600">Totals exclude tax and freight.</p>
<div v-if="form.hasErrors" class="text-sm text-red-700"><p v-for="(error,key) in form.errors" :key="key">{{key}}: {{error}}</p></div>
<button :disabled="form.processing" class="rounded bg-blue-700 px-4 py-2 text-white disabled:opacity-50">Save draft</button>
</form>
<div class="rounded border bg-white p-4"><h2 class="font-semibold">Recent quotations</h2><div v-for="q in quotations" :key="q.id" class="border-b py-2 text-sm">Draft #{{q.id}} · {{q.customer_company}} · {{q.currency}} · {{q.status}} · Valid until {{q.valid_until}}</div><p v-if="!quotations.length" class="text-sm text-slate-500">No quotations yet.</p></div>
</div>
</AdminLayout>
</template>
