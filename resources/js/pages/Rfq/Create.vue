<script setup lang="ts">
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import {
    ArrowRight,
    BadgeCheck,
    CheckCircle2,
    Clock3,
    GitCompareArrows,
    LockKeyhole,
    ShieldCheck,
} from '@lucide/vue';
import { computed, watch } from 'vue';
import StatusPill from '@/components/StatusPill.vue';
import { lifecycleNeedLabels, urgencyLabels } from '@/lib/labels';

type PartItem = {
    id: number;
    part_number: string;
    manufacturer: string;
    description: string;
    lifecycle_status: string;
    total_stock: number;
    best_price: string | null;
};

const props = defineProps<{
    prefill: {
        part_number: string;
        manufacturer: string;
        quantity: string | number | null;
        notes: string;
    };
    matched_part: PartItem | null;
    lifecycle_needs: string[];
    urgencies: string[];
    countries: Record<string, string>;
}>();

const user = computed(() => usePage().props.auth.user);

const form = useForm({
    contact_name: user.value?.name ?? '',
    contact_email: user.value?.email ?? '',
    company: user.value?.company ?? '',
    country_code: '',
    contact_phone: '',
    part_number: props.prefill.part_number ?? '',
    manufacturer: props.prefill.manufacturer ?? '',
    quantity: props.prefill.quantity ? String(props.prefill.quantity) : '',
    target_price: '',
    needed_by: '',
    urgency: 'standard',
    lifecycle_need: 'eol',
    notes: props.prefill.notes,
});

const dialingCodes: Record<string, string> = {
    US: '+1',
    CA: '+1',
    AG: '+1',
    AI: '+1',
    AS: '+1',
    BB: '+1',
    BM: '+1',
    BS: '+1',
    DM: '+1',
    DO: '+1',
    GD: '+1',
    GU: '+1',
    JM: '+1',
    KN: '+1',
    KY: '+1',
    LC: '+1',
    MP: '+1',
    MS: '+1',
    PR: '+1',
    SX: '+1',
    TC: '+1',
    TT: '+1',
    VC: '+1',
    VG: '+1',
    VI: '+1',
    RU: '+7',
    KZ: '+7',
    EG: '+20',
    ZA: '+27',
    GR: '+30',
    NL: '+31',
    BE: '+32',
    FR: '+33',
    ES: '+34',
    HU: '+36',
    IT: '+39',
    VA: '+39',
    RO: '+40',
    CH: '+41',
    AT: '+43',
    GB: '+44',
    GG: '+44',
    IM: '+44',
    JE: '+44',
    DK: '+45',
    SE: '+46',
    NO: '+47',
    SJ: '+47',
    PL: '+48',
    DE: '+49',
    PE: '+51',
    MX: '+52',
    CU: '+53',
    AR: '+54',
    BR: '+55',
    CL: '+56',
    CO: '+57',
    VE: '+58',
    MY: '+60',
    AU: '+61',
    CC: '+61',
    CX: '+61',
    ID: '+62',
    PH: '+63',
    NZ: '+64',
    SG: '+65',
    TH: '+66',
    JP: '+81',
    KR: '+82',
    VN: '+84',
    CN: '+86',
    TR: '+90',
    IN: '+91',
    PK: '+92',
    AF: '+93',
    LK: '+94',
    MM: '+95',
    IR: '+98',
    SS: '+211',
    MA: '+212',
    EH: '+212',
    DZ: '+213',
    TN: '+216',
    LY: '+218',
    GM: '+220',
    SN: '+221',
    MR: '+222',
    ML: '+223',
    GN: '+224',
    CI: '+225',
    BF: '+226',
    NE: '+227',
    TG: '+228',
    BJ: '+229',
    MU: '+230',
    LR: '+231',
    SL: '+232',
    GH: '+233',
    NG: '+234',
    TD: '+235',
    CF: '+236',
    CM: '+237',
    CV: '+238',
    ST: '+239',
    GQ: '+240',
    GA: '+241',
    CG: '+242',
    CD: '+243',
    AO: '+244',
    GW: '+245',
    IO: '+246',
    AC: '+247',
    SC: '+248',
    SD: '+249',
    RW: '+250',
    ET: '+251',
    SO: '+252',
    DJ: '+253',
    KE: '+254',
    TZ: '+255',
    UG: '+256',
    BI: '+257',
    MZ: '+258',
    ZM: '+260',
    MG: '+261',
    RE: '+262',
    YT: '+262',
    ZW: '+263',
    NA: '+264',
    MW: '+265',
    LS: '+266',
    BW: '+267',
    SZ: '+268',
    KM: '+269',
    SH: '+290',
    TA: '+290',
    ER: '+291',
    AW: '+297',
    FO: '+298',
    GL: '+299',
    GI: '+350',
    PT: '+351',
    LU: '+352',
    IE: '+353',
    IS: '+354',
    AL: '+355',
    MT: '+356',
    CY: '+357',
    FI: '+358',
    AX: '+358',
    BG: '+359',
    LT: '+370',
    LV: '+371',
    EE: '+372',
    MD: '+373',
    AM: '+374',
    BY: '+375',
    AD: '+376',
    MC: '+377',
    SM: '+378',
    UA: '+380',
    RS: '+381',
    ME: '+382',
    XK: '+383',
    HR: '+385',
    SI: '+386',
    BA: '+387',
    MK: '+389',
    CZ: '+420',
    SK: '+421',
    LI: '+423',
    FK: '+500',
    BZ: '+501',
    GT: '+502',
    SV: '+503',
    HN: '+504',
    NI: '+505',
    CR: '+506',
    PA: '+507',
    PM: '+508',
    HT: '+509',
    GP: '+590',
    BL: '+590',
    MF: '+590',
    BO: '+591',
    GY: '+592',
    EC: '+593',
    GF: '+594',
    PY: '+595',
    MQ: '+596',
    SR: '+597',
    UY: '+598',
    CW: '+599',
    BQ: '+599',
    TL: '+670',
    NF: '+672',
    BN: '+673',
    NR: '+674',
    PG: '+675',
    TO: '+676',
    SB: '+677',
    VU: '+678',
    FJ: '+679',
    PW: '+680',
    WF: '+681',
    CK: '+682',
    NU: '+683',
    WS: '+685',
    KI: '+686',
    NC: '+687',
    TV: '+688',
    PF: '+689',
    TK: '+690',
    FM: '+691',
    MH: '+692',
    KP: '+850',
    HK: '+852',
    MO: '+853',
    KH: '+855',
    LA: '+856',
    BD: '+880',
    TW: '+886',
    MV: '+960',
    LB: '+961',
    JO: '+962',
    SY: '+963',
    IQ: '+964',
    KW: '+965',
    SA: '+966',
    YE: '+967',
    OM: '+968',
    PS: '+970',
    AE: '+971',
    IL: '+972',
    BH: '+973',
    QA: '+974',
    BT: '+975',
    MN: '+976',
    NP: '+977',
    TJ: '+992',
    TM: '+993',
    AZ: '+994',
    GE: '+995',
    KG: '+996',
    UZ: '+998',
};

watch(
    () => form.country_code,
    (country, previous) => {
        const phone = form.contact_phone.trim();
        if (!phone || phone === dialingCodes[previous]) {
            form.contact_phone = dialingCodes[country] ?? '';
        }
    },
);

const submit = () => {
    form.transform((data) => ({
        ...data,
        contact_phone:
            data.contact_phone.trim() === dialingCodes[data.country_code] ||
            Object.values(dialingCodes).includes(data.contact_phone.trim())
                ? ''
                : data.contact_phone.trim(),
    })).post('/rfq');
};
</script>

<template>
    <Head title="Submit a Sourcing Request — Chipaxia" />

    <div class="border-b border-border bg-panel/60">
        <div class="mx-auto max-w-7xl px-4 py-10 sm:px-6">
            <p
                class="text-xs font-semibold tracking-[0.18em] text-brand uppercase"
            >
                Confidential RFQ Intake
            </p>
            <h1
                class="mt-2 text-3xl font-semibold tracking-tight text-foreground sm:text-4xl"
            >
                Submit a sourcing request
            </h1>
            <p
                class="mt-3 max-w-3xl text-sm leading-relaxed text-muted-foreground sm:text-base"
            >
                Tell us what you need. We match your requirement against
                screened OEM excess, factory surplus, authorized channels, and
                verified drop-in replacements — with supplier identities
                withheld until you are ready.
            </p>
        </div>
    </div>

    <div
        class="mx-auto grid max-w-7xl gap-8 px-4 py-10 sm:px-6 lg:grid-cols-12"
    >
        <form
            class="rounded-xl border border-border bg-card p-6 shadow-sm sm:p-8 lg:col-span-8"
            @submit.prevent="submit"
        >
            <div class="flex items-center gap-2 border-b border-border pb-4">
                <span
                    class="flex size-7 items-center justify-center rounded bg-ink text-xs font-bold text-brand"
                    >1</span
                >
                <h2 class="text-base font-semibold">Your organization</h2>
            </div>

            <div class="mt-5 grid gap-4 sm:grid-cols-2">
                <div>
                    <label
                        for="contact_name"
                        class="block text-xs font-semibold text-foreground"
                        >Contact name
                        <span class="text-rose-500">*</span></label
                    >
                    <input
                        id="contact_name"
                        v-model="form.contact_name"
                        type="text"
                        required
                        autocomplete="name"
                        class="mt-1.5 w-full rounded-md border border-input bg-background px-3 py-2.5 text-sm focus:ring-2 focus:ring-brand focus:outline-none"
                        placeholder="Elena Vasquez"
                    />
                    <p
                        v-if="form.errors.contact_name"
                        class="mt-1 text-xs text-destructive"
                    >
                        {{ form.errors.contact_name }}
                    </p>
                </div>
                <div>
                    <label
                        for="contact_email"
                        class="block text-xs font-semibold text-foreground"
                        >Work email <span class="text-rose-500">*</span></label
                    >
                    <input
                        id="contact_email"
                        v-model="form.contact_email"
                        type="email"
                        required
                        autocomplete="email"
                        class="mt-1.5 w-full rounded-md border border-input bg-background px-3 py-2.5 text-sm focus:ring-2 focus:ring-brand focus:outline-none"
                        placeholder="name@company.com"
                    />
                    <p
                        v-if="form.errors.contact_email"
                        class="mt-1 text-xs text-destructive"
                    >
                        {{ form.errors.contact_email }}
                    </p>
                </div>
                <div class="sm:col-span-2">
                    <label
                        for="company"
                        class="block text-xs font-semibold text-foreground"
                        >Company <span class="text-rose-500">*</span></label
                    >
                    <input
                        id="company"
                        v-model="form.company"
                        type="text"
                        required
                        autocomplete="organization"
                        class="mt-1.5 w-full rounded-md border border-input bg-background px-3 py-2.5 text-sm focus:ring-2 focus:ring-brand focus:outline-none"
                        placeholder="Apex Industrial Automation"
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
                        for="country_code"
                        class="block text-xs font-semibold text-foreground"
                        >Country <span class="text-rose-500">*</span></label
                    >
                    <select
                        id="country_code"
                        v-model="form.country_code"
                        required
                        autocomplete="country"
                        class="mt-1.5 w-full rounded-md border border-input bg-background px-3 py-2.5 text-sm"
                    >
                        <option value="" disabled>Select country</option>
                        <option
                            v-for="(name, code) in props.countries"
                            :key="code"
                            :value="code"
                        >
                            {{ name }}
                        </option>
                    </select>
                    <p
                        v-if="form.errors.country_code"
                        class="mt-1 text-xs text-destructive"
                    >
                        {{ form.errors.country_code }}
                    </p>
                </div>
                <div>
                    <label
                        for="contact_phone"
                        class="block text-xs font-semibold text-foreground"
                        >Contact phone (optional)</label
                    >
                    <input
                        id="contact_phone"
                        v-model="form.contact_phone"
                        type="tel"
                        autocomplete="tel"
                        maxlength="40"
                        placeholder="+91 ..."
                        class="mt-1.5 w-full rounded-md border border-input bg-background px-3 py-2.5 text-sm"
                    />
                    <p class="mt-1 text-xs text-muted-foreground">
                        Dialing code is suggested from country; edit it if
                        needed.
                    </p>
                    <p
                        v-if="form.errors.contact_phone"
                        class="mt-1 text-xs text-destructive"
                    >
                        {{ form.errors.contact_phone }}
                    </p>
                </div>
            </div>

            <div
                class="mt-8 flex items-center gap-2 border-b border-border pb-4"
            >
                <span
                    class="flex size-7 items-center justify-center rounded bg-ink text-xs font-bold text-brand"
                    >2</span
                >
                <h2 class="text-base font-semibold">Component requirement</h2>
            </div>

            <div class="mt-5 grid gap-4 sm:grid-cols-2">
                <div>
                    <label
                        for="part_number"
                        class="block text-xs font-semibold text-foreground"
                        >Manufacturer part number
                        <span class="text-rose-500">*</span></label
                    >
                    <input
                        id="part_number"
                        v-model="form.part_number"
                        type="text"
                        required
                        class="mt-1.5 w-full rounded-md border border-input bg-background px-3 py-2.5 font-mono text-sm uppercase focus:ring-2 focus:ring-brand focus:outline-none"
                        placeholder="LM2576T-5.0"
                    />
                    <p
                        v-if="form.errors.part_number"
                        class="mt-1 text-xs text-destructive"
                    >
                        {{ form.errors.part_number }}
                    </p>
                </div>
                <div>
                    <label
                        for="manufacturer"
                        class="block text-xs font-semibold text-foreground"
                        >Manufacturer</label
                    >
                    <input
                        id="manufacturer"
                        v-model="form.manufacturer"
                        type="text"
                        class="mt-1.5 w-full rounded-md border border-input bg-background px-3 py-2.5 text-sm focus:ring-2 focus:ring-brand focus:outline-none"
                        placeholder="Texas Instruments"
                    />
                    <p
                        v-if="form.errors.manufacturer"
                        class="mt-1 text-xs text-destructive"
                    >
                        {{ form.errors.manufacturer }}
                    </p>
                </div>
                <div>
                    <label
                        for="quantity"
                        class="block text-xs font-semibold text-foreground"
                        >Required quantity
                        <span class="text-rose-500">*</span></label
                    >
                    <input
                        id="quantity"
                        v-model="form.quantity"
                        type="number"
                        min="1"
                        required
                        class="mt-1.5 w-full rounded-md border border-input bg-background px-3 py-2.5 text-sm tabular-nums focus:ring-2 focus:ring-brand focus:outline-none"
                        placeholder="1000"
                    />
                    <p
                        v-if="form.errors.quantity"
                        class="mt-1 text-xs text-destructive"
                    >
                        {{ form.errors.quantity }}
                    </p>
                </div>
                <div>
                    <label
                        for="target_price"
                        class="block text-xs font-semibold text-foreground"
                        >Target unit price (USD)</label
                    >
                    <input
                        id="target_price"
                        v-model="form.target_price"
                        type="number"
                        min="0"
                        step="0.01"
                        class="mt-1.5 w-full rounded-md border border-input bg-background px-3 py-2.5 text-sm tabular-nums focus:ring-2 focus:ring-brand focus:outline-none"
                        placeholder="2.40"
                    />
                    <p
                        v-if="form.errors.target_price"
                        class="mt-1 text-xs text-destructive"
                    >
                        {{ form.errors.target_price }}
                    </p>
                </div>
                <div>
                    <label
                        for="needed_by"
                        class="block text-xs font-semibold text-foreground"
                        >Needed by</label
                    >
                    <input
                        id="needed_by"
                        v-model="form.needed_by"
                        type="date"
                        class="mt-1.5 w-full rounded-md border border-input bg-background px-3 py-2.5 text-sm focus:ring-2 focus:ring-brand focus:outline-none"
                    />
                    <p
                        v-if="form.errors.needed_by"
                        class="mt-1 text-xs text-destructive"
                    >
                        {{ form.errors.needed_by }}
                    </p>
                </div>
                <div>
                    <label
                        for="urgency"
                        class="block text-xs font-semibold text-foreground"
                        >Urgency <span class="text-rose-500">*</span></label
                    >
                    <select
                        id="urgency"
                        v-model="form.urgency"
                        class="mt-1.5 w-full rounded-md border border-input bg-background px-3 py-2.5 text-sm focus:ring-2 focus:ring-brand focus:outline-none"
                    >
                        <option
                            v-for="urgency in props.urgencies"
                            :key="urgency"
                            :value="urgency"
                        >
                            {{ urgencyLabels[urgency] }}
                        </option>
                    </select>
                </div>
                <div class="sm:col-span-2">
                    <label
                        for="lifecycle_need"
                        class="block text-xs font-semibold text-foreground"
                        >Sourcing scenario
                        <span class="text-rose-500">*</span></label
                    >
                    <select
                        id="lifecycle_need"
                        v-model="form.lifecycle_need"
                        class="mt-1.5 w-full rounded-md border border-input bg-background px-3 py-2.5 text-sm focus:ring-2 focus:ring-brand focus:outline-none"
                    >
                        <option
                            v-for="need in props.lifecycle_needs"
                            :key="need"
                            :value="need"
                        >
                            {{ lifecycleNeedLabels[need] }}
                        </option>
                    </select>
                </div>
                <div class="sm:col-span-2">
                    <label
                        for="notes"
                        class="block text-xs font-semibold text-foreground"
                        >Technical notes &amp; documentation requirements</label
                    >
                    <textarea
                        id="notes"
                        v-model="form.notes"
                        rows="4"
                        class="mt-1.5 w-full rounded-md border border-input bg-background px-3 py-2.5 text-sm focus:ring-2 focus:ring-brand focus:outline-none"
                        placeholder="Date-code restrictions, COC / X-Ray / decap requirements, acceptable drop-in alternates, target package…"
                    />
                    <p
                        v-if="form.errors.notes"
                        class="mt-1 text-xs text-destructive"
                    >
                        {{ form.errors.notes }}
                    </p>
                </div>
            </div>

            <div
                class="mt-8 flex flex-wrap items-center justify-between gap-4 border-t border-border pt-6"
            >
                <p
                    class="flex items-center gap-1.5 text-xs text-muted-foreground"
                >
                    <LockKeyhole class="size-4 text-brand" />
                    Confidential · Supplier identities released only under NDA
                </p>
                <button
                    type="submit"
                    :disabled="form.processing"
                    class="inline-flex items-center gap-2 rounded-md bg-brand px-6 py-3 text-sm font-semibold text-brand-foreground shadow-sm transition hover:brightness-95 disabled:opacity-60"
                >
                    {{
                        form.processing
                            ? 'Submitting…'
                            : 'Submit sourcing request'
                    }}
                    <ArrowRight class="size-4" />
                </button>
            </div>
        </form>

        <aside class="space-y-5 lg:col-span-4">
            <div
                v-if="props.matched_part"
                class="rounded-xl border border-brand/40 bg-brand/8 p-6"
            >
                <p
                    class="flex items-center gap-1.5 text-[11px] font-semibold tracking-[0.16em] text-foreground uppercase"
                >
                    <CheckCircle2 class="size-4 text-brand" />
                    Matched in catalog
                </p>
                <h3
                    class="mt-3 font-mono text-lg font-semibold text-foreground"
                >
                    {{ props.matched_part.part_number }}
                </h3>
                <p class="mt-1 text-xs text-muted-foreground">
                    {{ props.matched_part.manufacturer }}
                </p>
                <div class="mt-4 flex items-center gap-2">
                    <StatusPill
                        kind="lifecycle"
                        :value="props.matched_part.lifecycle_status"
                    />
                </div>
                <p class="mt-4 text-sm text-muted-foreground">
                    {{ props.matched_part.description }}
                </p>
                <div
                    class="mt-4 flex justify-between border-t border-brand/25 pt-4 text-xs"
                >
                    <span class="text-muted-foreground"
                        >Standing listed stock</span
                    >
                    <span class="font-semibold text-foreground tabular-nums"
                        >{{ props.matched_part.total_stock }} pcs</span
                    >
                </div>
                <Link
                    :href="`/catalog/${props.matched_part.id}`"
                    class="mt-4 inline-flex items-center gap-1 text-xs font-semibold text-foreground hover:text-brand"
                >
                    <GitCompareArrows class="size-3.5" />
                    Inspect lots &amp; drop-ins
                </Link>
            </div>

            <div class="rounded-xl border border-border bg-ink p-6 text-white">
                <p
                    class="text-[11px] font-semibold tracking-[0.18em] text-brand uppercase"
                >
                    What happens next
                </p>
                <ul class="mt-4 space-y-4 text-sm text-slate-300">
                    <li class="flex gap-3">
                        <BadgeCheck class="mt-0.5 size-4 shrink-0 text-brand" />
                        <span
                            >Your requirement receives a unique reference and is
                            routed to our engineering desk.</span
                        >
                    </li>
                    <li class="flex gap-3">
                        <CheckCircle2
                            class="mt-0.5 size-4 shrink-0 text-brand"
                        />
                        <span
                            >We check EOL / PCN history and verified drop-in
                            alternatives.</span
                        >
                    </li>
                    <li class="flex gap-3">
                        <Clock3 class="mt-0.5 size-4 shrink-0 text-brand" />
                        <span
                            >Anonymous supply responses typically arrive within
                            one business day.</span
                        >
                    </li>
                    <li class="flex gap-3">
                        <ShieldCheck
                            class="mt-0.5 size-4 shrink-0 text-brand"
                        />
                        <span
                            >All offers include date code, certifications, and
                            screening status.</span
                        >
                    </li>
                </ul>
            </div>
        </aside>
    </div>
</template>
