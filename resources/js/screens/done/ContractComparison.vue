<script setup>
import { computed } from 'vue';
import { clauseTitle, formatDate, plural } from '@/format';
import { useWizard } from '@/stores/wizard';

/** This contract next to the previous ones: the legal text, the business terms (retainage) first, then this job's values. */
const wizard = useWizard();
const comparison = computed(() => wizard.readiness?.comparison ?? { terms: [], values: [] });
const legal = computed(() => wizard.readiness?.checks.find((c) => c.id === 'integrity'));
const latest = computed(() => [...comparison.value.terms, ...comparison.value.values][0]?.previous.find((p) => p.latest) ?? null);
const different = computed(() => comparison.value.values.filter((v) => v.status !== 'same').length);

/** The clauses that came worded differently in the previous contracts, with the wording Renee chose. */
const clauses = computed(() =>
    (wizard.template?.wording ?? []).map((d) => {
        const chosen = wizard.wordingChoices[d.row];
        return { row: d.row, title: clauseTitle(d), latest: chosen === d.suggested, removed: d.variants[chosen]?.text === null };
    }),
);

const tags = {
    same: { text: 'Same', tone: 'bg-teal-50 text-teal-900 ring-teal-200' },
    different: { text: 'Different', tone: 'bg-amber-50 text-amber-900 ring-amber-300' },
    unknown: { text: 'Your contracts disagree', tone: 'bg-neutral-100 text-neutral-700 ring-neutral-300' },
};

function changeWording() {
    wizard.wordingReopened = true;
    wizard.goToStep('wording');
}
</script>

<template>
    <section aria-labelledby="comparison-heading" class="rounded-lg border bg-white" :class="wizard.contractConfirmed ? 'border-neutral-200' : 'border-teal-700'">
        <header class="border-b border-neutral-200 px-5 py-4">
            <h2 id="comparison-heading" class="font-semibold text-neutral-900">Compared with your previous contracts</h2>
            <p v-if="latest" class="mt-1 text-sm text-neutral-600">
                “Same” and “Different” are against your most recent contract: {{ latest.name }}<template v-if="latest.date">, {{ formatDate(latest.date) }}</template>.
            </p>
        </header>

        <div class="flex gap-3 border-b border-neutral-200 px-5 py-4">
            <span class="flex size-6 shrink-0 items-center justify-center rounded-full text-sm font-bold" :class="legal?.ok ? 'bg-teal-100 text-teal-800' : 'bg-red-100 text-red-800'" aria-hidden="true">{{ legal?.ok ? '✓' : '!' }}</span>
            <div class="text-sm">
                <p class="font-medium text-neutral-900">{{ legal?.ok ? 'Legal text unchanged' : 'The legal text is not the approved text' }}</p>
                <p v-for="line in legal?.ok ? legal.passed : legal?.problems" :key="line" class="text-neutral-600">{{ line }}</p>
                <template v-if="clauses.length">
                    <p class="mt-2 text-neutral-700">Your contracts word {{ plural(clauses.length, 'clause') }} differently. You chose:</p>
                    <ul class="list-disc pl-5 text-neutral-700">
                        <li v-for="c in clauses" :key="c.row">
                            {{ c.title }}: {{ c.removed ? 'left out' : c.latest ? 'the most recent wording' : 'an earlier wording' }}
                        </li>
                    </ul>
                    <button v-if="!wizard.addedToTemplate" type="button" class="mt-1 font-medium text-teal-800 hover:underline" @click="changeWording()">Change the wording</button>
                </template>
            </div>
        </div>

        <div v-for="t in comparison.terms" :key="t.field" class="border-b border-neutral-200 px-5 py-4">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <p class="text-sm text-neutral-600">{{ t.label }}</p>
                    <p class="flex flex-wrap items-center gap-3 text-lg font-semibold text-neutral-900">
                        {{ t.value }}
                        <span class="rounded-full px-2 py-0.5 text-xs font-medium ring-1" :class="tags[t.status].tone">{{ tags[t.status].text }}</span>
                    </p>
                </div>
                <button v-if="!wizard.addedToTemplate" type="button" class="text-sm font-medium text-teal-800 hover:underline" :aria-label="`Change ${t.label}`" @click="wizard.editField(t.field)">Change</button>
            </div>
            <ul class="mt-2 text-sm text-neutral-700">
                <li v-for="p in t.previous" :key="p.name" class="flex flex-wrap gap-x-2">
                    <span class="font-medium">{{ p.value }}</span>
                    <span class="text-neutral-500">{{ p.name }}<template v-if="p.date"> · {{ formatDate(p.date) }}</template><template v-if="p.latest"> · most recent</template></span>
                </li>
            </ul>
        </div>

        <div class="overflow-x-auto px-5 py-4">
            <h3 class="text-sm font-semibold text-neutral-900">This job's values</h3>
            <p class="text-sm text-neutral-600">{{ different }} of {{ comparison.values.length }} differ from your most recent contract. A new job normally has its own name, amount and dates.</p>
            <table class="mt-3 w-full text-left text-sm">
                <thead class="text-xs text-neutral-500">
                    <tr>
                        <th scope="col" class="w-1/5 py-1 pr-4 font-medium">Value</th>
                        <th scope="col" class="w-1/3 py-1 pr-4 font-medium">This contract</th>
                        <th scope="col" class="py-1 pr-4 font-medium">Most recent contract</th>
                        <th scope="col" class="py-1 pr-4 font-medium">Compared</th>
                        <th scope="col" class="py-1"><span class="sr-only">Change</span></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-neutral-200">
                    <tr v-for="v in comparison.values" :key="v.field" class="align-top">
                        <th scope="row" class="py-2 pr-4 font-normal text-neutral-600">{{ v.label }}</th>
                        <td class="py-2 pr-4 font-medium text-neutral-900">{{ v.value }}</td>
                        <td class="py-2 pr-4 text-neutral-600">{{ v.previous.find((p) => p.latest)?.value ?? '—' }}</td>
                        <td class="py-2 pr-4"><span class="rounded-full px-2 py-0.5 text-xs font-medium whitespace-nowrap ring-1" :class="tags[v.status].tone">{{ tags[v.status].text }}</span></td>
                        <td class="py-2 text-right"><button v-if="!wizard.addedToTemplate" type="button" class="font-medium text-teal-800 hover:underline" :aria-label="`Change ${v.label}`" @click="wizard.editField(v.field)">Change</button></td>
                    </tr>
                </tbody>
            </table>
        </div>

        <footer class="border-t border-neutral-200 px-5 py-4" aria-live="polite">
            <p v-if="wizard.contractConfirmed" class="flex items-center gap-2 text-sm font-medium text-teal-800"><span aria-hidden="true">✓</span> You confirmed this contract.<template v-if="!wizard.addedToTemplate"> Changing a value asks you to confirm it again.</template></p>
            <div v-else class="flex flex-wrap items-center gap-4">
                <button
                    type="button"
                    class="rounded-md bg-teal-700 px-5 py-2 text-sm font-semibold text-white hover:bg-teal-800 disabled:cursor-not-allowed disabled:bg-neutral-300"
                    :disabled="!wizard.readiness?.ready || !!wizard.busy"
                    @click="wizard.confirmContract()"
                >
                    Confirm this contract
                </button>
                <p class="text-sm text-neutral-600">Something wrong? Use Change next to it. The download opens once you confirm.</p>
            </div>
        </footer>
    </section>
</template>
