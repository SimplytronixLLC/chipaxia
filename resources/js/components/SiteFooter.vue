<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ShieldCheck } from '@lucide/vue';
</script>

<template>
    <footer class="mt-20 border-t border-slate-800 bg-ink text-slate-300">
        <div class="mx-auto max-w-7xl px-4 py-12 sm:px-6 lg:py-16">
            <div class="grid gap-10 md:grid-cols-2 lg:grid-cols-4">
                <div>
                    <img
                        src="/images/chipaxia-logo-dark-bg.png?v=241E173A74FD"
                        alt="Chipaxia"
                        class="h-10 w-auto object-contain"
                    />
                    <p
                        class="mt-4 max-w-sm text-sm leading-relaxed text-slate-400"
                    >
                        Network-based sourcing for EOL, obsolete, and
                        hard-to-find semiconductors. Verified drop-in
                        replacements and anonymous OEM excess â€” without the
                        noise of a commodity catalog feed.
                    </p>
                    <div
                        class="mt-5 inline-flex items-center gap-2 rounded border border-slate-700 bg-slate-800/50 px-3 py-1.5 text-xs text-slate-300"
                    >
                        <ShieldCheck class="size-4 text-brand" />
                        AS9120B-aligned quality workflow
                    </div>
                </div>

                <div>
                    <h3
                        class="text-xs font-semibold tracking-[0.16em] text-white uppercase"
                    >
                        Platform
                    </h3>
                    <ul class="mt-4 space-y-2.5 text-sm">
                        <li>
                            <Link href="/catalog" class="hover:text-brand"
                                >Sourcing Catalog</Link
                            >
                        </li>
                        <li>
                            <a
                                href="/directory/manufacturers"
                                class="hover:text-brand"
                                >Browse Manufacturers</a
                            >
                        </li>
                        <li>
                            <a
                                href="/directory/categories"
                                class="hover:text-brand"
                                >Browse Component Categories</a
                            >
                        </li>
                        <li>
                            <Link href="/replacements" class="hover:text-brand"
                                >Drop-In Replacements</Link
                            >
                        </li>
                        <li>
                            <Link href="/surplus" class="hover:text-brand"
                                >Anonymous OEM Surplus</Link
                            >
                        </li>
                        <li>
                            <Link href="/rfq" class="hover:text-brand"
                                >Submit a Sourcing Request</Link
                            >
                        </li>
                        <li>
                            <Link href="/contact" class="hover:text-brand"
                                >Contact Us</Link
                            >
                        </li>
                    </ul>
                </div>

                <div>
                    <h3
                        class="text-xs font-semibold tracking-[0.16em] text-white uppercase"
                    >
                        Capabilities
                    </h3>
                    <ul class="mt-4 space-y-2.5 text-sm">
                        <li>
                            <Link href="/model" class="hover:text-brand"
                                >Network Sourcing Model</Link
                            >
                        </li>
                        <li>
                            <Link
                                href="/model#verification"
                                class="hover:text-brand"
                                >Counterfeit Mitigation</Link
                            >
                        </li>
                        <li>
                            <Link href="/catalog" class="hover:text-brand"
                                >On-Demand Part Intelligence</Link
                            >
                        </li>
                        <li>
                            <Link href="/requests" class="hover:text-brand"
                                >RFQ Workspace</Link
                            >
                        </li>
                    </ul>
                </div>

                <div>
                    <h3
                        class="text-xs font-semibold tracking-[0.16em] text-white uppercase"
                    >
                        Buyer Assurance
                    </h3>
                    <ul class="mt-4 space-y-2.5 text-sm text-slate-400">
                        <li>Supplier identity withheld until NDA</li>
                        <li>Date-code &amp; COC traceability</li>
                        <li>X-Ray, decap &amp; lab screening</li>
                        <li>Network sourced · focused component sourcing</li>
                    </ul>
                </div>
            </div>

            <div
                class="mt-12 flex flex-col gap-3 border-t border-slate-800 pt-6 text-xs text-slate-500 sm:flex-row sm:items-center sm:justify-between"
            >
                <span
                    >Â© {{ new Date().getFullYear() }} Chipaxia. Engineering-led
                    component sourcing.</span
                >
                <span>ITAR / EAR aware · Confidential B2B sourcing only</span>
            </div>
        </div>
    </footer>
</template>
