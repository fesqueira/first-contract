<script setup>
import { computed, onMounted, ref } from 'vue';
import ScreenHeading from '@/components/ScreenHeading.vue';
import { clauseTitle, formatDate } from '@/format';
import { useWizard } from '@/stores/wizard';

const wizard = useWizard();
const t = computed(() => wizard.template);
const SHOWN = 5;
const expanded = ref({});

// The checks run on the contract file each time Renee arrives here: a value may have changed since.
onMounted(() => wizard.checkReadiness());

/** What the earlier contracts disagree on, with the facts Renee needs to confirm this contract's value (D9). */
const deviations = computed(() =>
    (t.value?.deviations ?? []).map((d) => ({
        ...d,
        current: wizard.jobChecks[d.field]?.written?.[0] ?? wizard.jobValues[d.field]?.text ?? '',
        confirmed: wizard.confirmations[d.field] !== undefined && wizard.confirmations[d.field] === wizard.jobValues[d.field]?.text,
        facts: t.value.documents
            .map((doc, i) => ({ name: doc.name, date: doc.date, value: d.values[i], latest: i === d.suggested_from }))
            .sort((a, b) => (b.date ?? '').localeCompare(a.date ?? '')),
    })),
);

const flagged = computed(() => (t.value?.wording ?? []).filter((d) => wizard.counselFlags.includes(d.row)));
const passing = computed(() => wizard.readiness?.checks.filter((c) => c.ok).length ?? 0);

function problemsShown(check) {
    return expanded.value[check.id] ? check.problems : check.problems.slice(0, SHOWN);
}
</script>

<template>
    <section>
        <ScreenHeading
            title="Ready to send"
            lead="Seven checks run on the contract file itself, the file you will download. Next stays blocked until all of them pass."
        />

        <div class="grid gap-8 lg:grid-cols-[1fr_20rem]">
            <div class="flex flex-col gap-6">
                <section v-if="deviations.length" aria-labelledby="confirm-heading" class="rounded-lg border border-amber-300 bg-amber-50 p-5">
                    <h2 id="confirm-heading" class="font-semibold text-neutral-900">Confirm for this contract</h2>
                    <p class="mt-1 text-sm text-neutral-700">Your earlier contracts do not agree on these values, so none is copied without you. Check the value this contract uses.</p>

                    <div v-for="d in deviations" :key="d.field" class="mt-4 rounded-md border border-amber-200 bg-white p-4">
                        <p class="text-sm text-neutral-600">{{ d.label }}</p>
                        <p class="text-lg font-semibold text-neutral-900">{{ d.current }}</p>
                        <p class="mt-2 text-sm text-neutral-700">In your contracts:</p>
                        <ul class="mt-1 text-sm text-neutral-700">
                            <li v-for="f in d.facts" :key="f.name" class="flex flex-wrap gap-x-2">
                                <span class="font-medium">{{ f.value }}</span>
                                <span class="text-neutral-500">{{ f.name }}<template v-if="f.date"> · {{ formatDate(f.date) }}</template><template v-if="f.latest"> · most recent</template></span>
                            </li>
                        </ul>
                        <div class="mt-3 flex flex-wrap items-center gap-3">
                            <p v-if="d.confirmed" class="flex items-center gap-2 text-sm font-medium text-teal-800">
                                <span aria-hidden="true">✓</span> Confirmed for this contract
                            </p>
                            <button
                                v-else
                                type="button"
                                class="rounded-md bg-teal-700 px-3 py-1.5 text-sm font-medium text-white hover:bg-teal-800 disabled:opacity-50"
                                :disabled="!wizard.readiness && !wizard.readinessError"
                                @click="wizard.confirmDeviation(d.field)"
                            >
                                Confirm {{ d.current }} for this contract
                            </button>
                            <button type="button" class="text-sm font-medium text-teal-800 hover:underline" @click="wizard.editField(d.field)">Change the value</button>
                        </div>
                    </div>
                </section>

                <div v-if="wizard.readinessError" class="rounded-lg border border-red-200 bg-red-50 p-5 text-sm text-red-900" role="alert">
                    <p class="font-medium">The checks could not run: {{ wizard.readinessError }}</p>
                    <button type="button" class="mt-3 rounded-md border border-red-700 px-3 py-1.5 font-medium hover:bg-red-100" @click="wizard.checkReadiness()">Try again</button>
                </div>

                <section aria-labelledby="checks-heading">
                    <div class="flex items-baseline justify-between gap-4">
                        <h2 id="checks-heading" class="font-semibold text-neutral-900">The seven checks</h2>
                        <p class="text-sm text-neutral-600" role="status">
                            <template v-if="wizard.readiness">{{ passing }} of {{ wizard.readiness.checks.length }} pass</template>
                            <template v-else-if="!wizard.readinessError">Checking your contract…</template>
                        </p>
                    </div>

                    <ol v-if="wizard.readiness" class="mt-3 divide-y divide-neutral-200 rounded-lg border border-neutral-200 bg-white">
                        <li v-for="(c, i) in wizard.readiness.checks" :key="c.id" class="flex gap-3 px-4 py-3">
                            <span
                                class="mt-0.5 flex size-6 shrink-0 items-center justify-center rounded-full text-sm font-bold"
                                :class="c.ok ? 'bg-teal-100 text-teal-800' : 'bg-red-100 text-red-800'"
                                aria-hidden="true"
                            >{{ c.ok ? '✓' : '!' }}</span>
                            <div class="min-w-0">
                                <p class="font-medium text-neutral-900">
                                    <span class="sr-only">{{ c.ok ? 'Passes:' : 'Does not pass:' }}</span>{{ i + 1 }}. {{ c.title }}
                                </p>
                                <ul v-if="c.ok" class="mt-1 text-sm text-neutral-600">
                                    <li v-for="line in c.passed" :key="line">{{ line }}</li>
                                </ul>
                                <template v-else>
                                    <ul class="mt-1 list-disc pl-5 text-sm text-red-800">
                                        <li v-for="p in problemsShown(c)" :key="p" class="break-words">{{ p }}</li>
                                    </ul>
                                    <button
                                        v-if="c.problems.length > SHOWN"
                                        type="button"
                                        class="mt-1 text-sm font-medium text-teal-800 hover:underline"
                                        @click="expanded = { ...expanded, [c.id]: !expanded[c.id] }"
                                    >
                                        {{ expanded[c.id] ? 'Show fewer' : `Show all ${c.problems.length}` }}
                                    </button>
                                </template>
                            </div>
                        </li>
                    </ol>
                    <div v-else-if="!wizard.readinessError" class="mt-3 flex items-center gap-2 text-sm text-neutral-700">
                        <span class="size-4 animate-spin rounded-full border-2 border-teal-700 border-t-transparent" aria-hidden="true" />Reading the contract file and running the checks…
                    </div>
                </section>
            </div>

            <aside class="flex flex-col gap-4 lg:self-start">
                <section aria-labelledby="revision-heading" class="rounded-lg border border-neutral-200 bg-white p-4 text-sm">
                    <h2 id="revision-heading" class="font-semibold text-neutral-900">For revision</h2>
                    <template v-if="flagged.length">
                        <p class="mt-1 text-neutral-700">You flagged {{ flagged.length === 1 ? 'this clause' : `these ${flagged.length} clauses` }} for revision. They are named in the email when you send the contract for revision on the next screen.</p>
                        <ul class="mt-2 list-disc pl-5 text-neutral-800">
                            <li v-for="d in flagged" :key="d.row">{{ clauseTitle(d) }}</li>
                        </ul>
                    </template>
                    <p v-else class="mt-1 text-neutral-700">No clause is flagged. You still send the whole contract for revision on the next screen.</p>
                    <p class="mt-2 text-neutral-500">A flag never holds the contract back.</p>
                </section>
                <button
                    v-if="wizard.readiness"
                    type="button"
                    class="self-start text-sm font-medium text-teal-800 hover:underline"
                    @click="wizard.checkReadiness()"
                >
                    Run the checks again
                </button>
            </aside>
        </div>
    </section>
</template>
