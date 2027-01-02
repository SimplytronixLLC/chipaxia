<script setup lang="ts">
import { ref } from 'vue';
type Draft = {id:number;email:string;subject:string;body:string;status:string;contact_status:string;history_score:number|null;review_due_at:string|null};
const rows=ref<Draft[]>([]), status=ref('pending_review'), page=ref(1), last=ref(1), busy=ref(false), error=ref(''), reason=ref(''), delay=ref(7);
async function load(p=1) {
 if(busy.value)return; busy.value=true; error.value='';
 try {const r=await fetch(`/admin/medhoryn/commercial?status=${status.value}&page=${p}`,{headers:{Accept:'application/json'},cache:'no-store'}); if(!r.ok||r.redirected)throw Error('Unable to load drafts'); const d=await r.json(); rows.value=d.data; page.value=d.current_page; last.value=d.last_page;}catch(e){error.value=String(e);}finally{busy.value=false;}
}
async function decide(id:number,action:string){
 if(busy.value||!reason.value.trim())return; busy.value=true; error.value='';
 try {const token=document.cookie.split('; ').find(x=>x.startsWith('XSRF-TOKEN='))?.slice(11)??''; const r=await fetch(`/admin/medhoryn/commercial/${id}`,{method:'POST',headers:{Accept:'application/json','Content-Type':'application/json','X-XSRF-TOKEN':decodeURIComponent(token)},body:JSON.stringify({action,reason:reason.value,delay_days:delay.value})}); if(!r.ok||r.redirected){const d=await r.json().catch(()=>({}));throw Error(d.message??'Review failed');} reason.value=''; busy.value=false; await load(page.value);}catch(e){error.value=String(e);}finally{busy.value=false;}
}
</script>
<template>
<section class="my-4 rounded-xl border bg-white p-4">
<h2 class="font-semibold">Commercial review queue</h2><p class="text-sm">Review only. No email transmission. Review dates are not send dates.</p>
<div class="my-3 flex flex-wrap gap-2"><select v-model="status" :disabled="busy" @change="load(1)" class="rounded border p-2"><option v-for="s in ['pending_review','approved','held','rejected','blocked']" :key="s">{{s}}</option></select><button :disabled="busy" @click="load(1)" class="rounded border p-2">Load / refresh</button></div>
<p v-if="error" role="alert" class="text-red-700">{{error}}</p>
<label class="block text-sm">Review reason<input v-model="reason" maxlength="500" class="block w-full rounded border p-2" /></label><label class="text-sm">Review again in days <input v-model.number="delay" type="number" min="1" max="90" class="w-20 rounded border p-1" /></label>
<details v-for="d in rows" :key="d.id" class="my-2 rounded border p-3"><summary class="cursor-pointer break-all">{{d.email}} · {{d.history_score??0}} · {{d.contact_status}}</summary><p class="font-medium">{{d.subject}}</p><p class="whitespace-pre-wrap text-sm">{{d.body}}</p><p v-if="d.review_due_at" class="text-sm">Review due: {{d.review_due_at}}</p><div v-if="['pending_review','held','approved'].includes(d.status)" class="mt-2 flex gap-2"><button v-for="a in ['approve','hold','reject']" :key="a" :disabled="busy||!reason.trim()" @click="decide(d.id,a)" class="rounded border px-3 py-1 disabled:opacity-50">{{a}}</button></div></details>
<div class="flex gap-3 text-sm"><button :disabled="busy||page<=1" @click="load(page-1)">Previous</button><span>{{page}} / {{last}}</span><button :disabled="busy||page>=last" @click="load(page+1)">Next</button></div>
</section>
</template>
