<script setup lang="ts">
import { computed, ref } from 'vue';
import { router } from '@inertiajs/vue3';
interface Decision { contact_id: number; commercial_score: number; actionable_score: number; action: string }
interface Recovery { contact_id: number; action: string; candidates: {contact_id:number}[]; discovery_required:boolean }
interface Learning { authorized:boolean; reviewed_examples:Record<string,number>; minimum_per_label:number; ready_for_evaluation:boolean; promotion_allowed:boolean }
const props = defineProps<{ data: Record<string, unknown> }>();
const tab = ref('Priority');
const busy = ref(false);
const metrics = computed(() => props.data.metrics as Record<string,number|null>);
const learning = computed(() => props.data.learning as Learning);
const decisions = computed(() => [...(props.data.adaptive as Decision[])].sort((a,b)=>b.actionable_score-a.actionable_score));
const recovery = computed(() => props.data.recovery as Recovery[]);
const attention = computed(() => recovery.value.filter(r=>r.action==='replacement_review'||r.discovery_required));
const labels: Record<string,string> = {requirements:'Historical requirements',drafts:'Outreach drafts',rfq_candidates:'RFQ candidates',reply_reviews:'Reply reviews'};
const pretty = (s:string) => s.replaceAll('_',' ');
function refresh(){ if(busy.value)return; busy.value=true; router.reload({only:['operations','stats','imports'],onFinish:()=>{busy.value=false;}}); }
</script>
<template>
<section class="mt-4 rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
  <div class="flex flex-wrap items-center justify-between gap-2">
    <div><h2 class="text-base font-semibold">Intelligence workspace</h2><p class="text-xs text-slate-500">{{ data.enabled ? 'Engine enabled' : 'Engine disabled' }} · {{ data.outreach ? 'Outreach enabled' : 'Outreach disabled' }}</p></div>
    <button type="button" class="rounded-md border px-3 py-1.5 text-xs font-medium disabled:opacity-50" :disabled="busy" @click="refresh">{{ busy ? 'Refreshing…' : 'Refresh' }}</button>
  </div>
  <div class="mt-3 grid grid-cols-2 gap-2 lg:grid-cols-4">
    <div v-for="(value,key) in metrics" :key="key" class="rounded-lg bg-slate-50 p-3"><p class="text-xs text-slate-600">{{ labels[key] ?? pretty(key) }}</p><p class="text-xl font-semibold tabular-nums">{{ value == null ? '—' : value.toLocaleString() }}</p></div>
  </div>
  <p class="mt-2 text-xs text-slate-500">Database totals, not pending-only counts. {{ attention.length }} recovery cases in the current sample.</p>
  <div class="mt-4 flex flex-wrap gap-1 border-b border-slate-200" aria-label="Intelligence views">
    <button v-for="name in ['Priority','Recovery','Learning']" :key="name" type="button" :aria-pressed="tab===name" :class="tab===name?'border-amber-500 text-slate-900':'border-transparent text-slate-500'" class="border-b-2 px-3 py-2 text-sm font-medium" @click="tab=name">{{ name }}</button>
  </div>
  <div v-if="tab==='Priority'" class="mt-3">
    <p class="mb-2 text-xs text-slate-500">Highest actionable scores within the first {{ data.sample_limit }} contacts; not a full database ranking.</p>
    <div class="max-h-72 overflow-auto"><table class="w-full text-left text-xs"><thead class="sticky top-0 bg-slate-50"><tr><th class="p-2">Contact</th><th class="p-2">Commercial</th><th class="p-2">Actionable</th><th class="p-2">Next action</th></tr></thead><tbody><tr v-for="item in decisions" :key="item.contact_id" class="border-b border-slate-100"><td class="p-2">#{{ item.contact_id }}</td><td class="p-2">{{ item.commercial_score }}</td><td class="p-2"><div class="flex items-center gap-2"><span>{{ item.actionable_score }}</span><div class="h-1.5 w-12 rounded bg-slate-200"><div class="h-full rounded bg-amber-500" :style="{width: `${item.actionable_score}%`}" /></div></div></td><td class="p-2 capitalize">{{ pretty(item.action) }}</td></tr></tbody></table><p v-if="!decisions.length" class="p-3 text-sm text-slate-500">No decisions available.</p></div>
  </div>
  <div v-else-if="tab==='Recovery'" class="mt-3 max-h-72 overflow-auto">
    <table class="w-full text-left text-xs"><thead class="sticky top-0 bg-slate-50"><tr><th class="p-2">Contact</th><th class="p-2">Action</th><th class="p-2">Candidates</th><th class="p-2">Discovery</th></tr></thead><tbody><tr v-for="item in recovery" :key="item.contact_id" class="border-b border-slate-100"><td class="p-2">#{{ item.contact_id }}</td><td class="p-2 capitalize">{{ pretty(item.action) }}</td><td class="p-2">{{ item.candidates.map(c=>`#${c.contact_id}`).join(', ') || 'None' }}</td><td class="p-2">{{ item.discovery_required?'Required':'Not required' }}</td></tr></tbody></table><p v-if="!recovery.length" class="p-3 text-sm text-slate-500">No recovery data available.</p>
  </div>
  <div v-else class="mt-3 space-y-2">
    <p class="text-xs text-slate-600">Training {{ learning.authorized?'authorized':'not authorized' }} · Evaluation {{ learning.ready_for_evaluation?'ready':'not ready' }} · Promotion {{ learning.promotion_allowed?'allowed':'blocked' }}</p>
    <div v-for="(count,label) in learning.reviewed_examples" :key="label"><div class="flex justify-between text-xs"><span class="capitalize">{{ pretty(label) }}</span><span>{{ count }}/{{ learning.minimum_per_label }}</span></div><div class="mt-1 h-1.5 rounded bg-slate-100"><div class="h-full rounded bg-amber-500" :style="{width:`${Math.min(100,100*count/Math.max(1,learning.minimum_per_label))}%`}" /></div></div>
  </div>
  <p class="mt-3 text-xs text-slate-500">Read-only snapshot · {{ data.generated_at }}</p>
</section>
</template>
