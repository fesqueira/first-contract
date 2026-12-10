<script setup>
import { computed } from 'vue';
import ScreenHeading from '@/components/ScreenHeading.vue';
import { wordDiff } from '@/diff';
import { formatDate, plural } from '@/format';
import { useWizard } from '@/stores/wizard';

const wizard = useWizard();
const t = computed(() => wizard.template);
const differences = computed(() => t.value?.wording ?? []);

const chosenCount = computed(() => differences.value.filter((d) => wizard.wordingChoices[d.row] !== undefined).length);
const openSuggestions = computed(() => differences.value.filter((d) => d.suggested !== null && wizard.wordingChoices[d.row] === undefined).length);

/** "GOVERNING LAW" + "8.1 This…" → "Governing law · 8.1"; header and footer clauses are named by where they are. */
function title(d) {
    let name = { header: 'Page header', footer: 'Page footer' }[d.story] ?? 'Opening of the contract';
    if (d.heading) {
        const text = d.heading.replace(/^ARTICLE\s+\d+\.?\s*/i, '');
        name = text.charAt(0) + text.slice(1).toLowerCase();
    }
    const number = d.variants.map((v) => v.text?.match(/^(\d+(?:\.\d+)+)\s/)?.[1]).find(Boolean);
    return number ? `${name} · ${number}` : name;
}

/** The version each one is compared with: the suggestion, or the first version when there is none. */
function reference(d, i) {
    const base = d.suggested ?? 0;
    return d.variants[i === base ? (base === 0 ? 1 : 0) : base]?.text;
}

function sources(variant) {
    return variant.documents.map((doc) => ({ name: t.value.documents[doc].name, date: t.value.documents[doc].date }));
}

function reasonForNoSuggestion(d) {
    const dates = new Set(d.dates.filter(Boolean));
    return dates.size < d.dates.length ? 'The dates in these contracts do not say which one is the most recent.' : 'The most recent contracts share the same date and word this clause differently.';
}
</script>

<template>
    <section>
        <ScreenHeading
            title="Standard wording"
            :lead="`${plural(differences.length, 'clause is', 'clauses are')} worded differently in your contracts. Choose the wording this template will use from now on. The most recent contract's wording is suggested.`"
        />

        <div class="mb-6 flex flex-wrap items-center gap-4 rounded-lg border border-neutral-200 bg-white px-5 py-4">
            <p class="text-sm text-neutral-700" aria-live="polite">
                <span class="font-semibold">{{ chosenCount }} of {{ differences.length }}</span> chosen
                <template v-if="wizard.counselFlags.length"> · {{ plural(wizard.counselFlags.length, 'clause') }} flagged for counsel</template>
            </p>
            <button
                type="button"
                class="ml-auto rounded-md border border-teal-700 px-4 py-2 text-sm font-medium text-teal-800 hover:bg-teal-50 disabled:cursor-not-allowed disabled:border-neutral-300 disabled:text-neutral-400 disabled:hover:bg-transparent"
                :disabled="!openSuggestions"
                @click="wizard.useSuggestions()"
            >
                Use suggestions
            </button>
        </div>

        <ol class="flex flex-col gap-6">
            <li v-for="(d, n) in differences" :key="d.row">
                <fieldset class="rounded-lg border border-neutral-200 bg-white" :class="{ 'border-teal-600': wizard.wordingChoices[d.row] !== undefined }">
                    <legend class="sr-only">{{ title(d) }}: choose the wording</legend>
                    <div class="flex flex-wrap items-baseline justify-between gap-2 border-b border-neutral-200 px-5 py-3">
                        <p>
                            <span class="text-sm text-neutral-500">Clause {{ n + 1 }} of {{ differences.length }} · </span>
                            <span class="font-semibold">{{ title(d) }}</span>
                        </p>
                        <span class="text-sm text-neutral-600">{{ d.kind === 'reworded' ? 'Worded differently' : 'Only in some of your contracts' }}</span>
                    </div>

                    <div class="grid gap-4 p-5" :class="d.variants.length === 2 ? 'md:grid-cols-2' : 'md:grid-cols-3'">
                        <label
                            v-for="(v, i) in d.variants"
                            :key="i"
                            class="flex cursor-pointer flex-col gap-3 rounded-md border p-4 transition"
                            :class="wizard.wordingChoices[d.row] === i ? 'border-teal-700 bg-teal-50 ring-1 ring-teal-700' : 'border-neutral-200 hover:border-neutral-400'"
                        >
                            <span class="flex items-start justify-between gap-3">
                                <span class="flex items-center gap-2">
                                    <input
                                        type="radio"
                                        class="size-4 accent-teal-700"
                                        :name="`clause-${d.row}`"
                                        :checked="wizard.wordingChoices[d.row] === i"
                                        @change="wizard.chooseWording(d.row, i)"
                                    />
                                    <span class="text-sm font-medium">{{ v.text === null ? 'Leave this clause out' : 'Use this wording' }}</span>
                                </span>
                                <span v-if="i === d.suggested" class="shrink-0 rounded-full bg-teal-100 px-2 py-0.5 text-xs font-medium text-teal-900">Suggested · most recent</span>
                            </span>

                            <p v-if="v.text === null" class="text-sm text-neutral-600 italic">This clause is not in these contracts.</p>
                            <p v-else class="text-sm leading-relaxed text-neutral-800">
                                <template v-for="(part, k) in wordDiff(v.text, reference(d, i))" :key="k">
                                    <mark v-if="part.changed" class="rounded-sm bg-amber-100 px-0.5 text-neutral-900">{{ part.text }}</mark>
                                    <template v-else>{{ part.text }}</template>
                                </template>
                            </p>

                            <ul class="mt-auto border-t border-neutral-200 pt-3 text-xs text-neutral-600">
                                <li v-for="s in sources(v)" :key="s.name" class="flex justify-between gap-2">
                                    <span class="truncate">{{ s.name }}</span>
                                    <span class="shrink-0">{{ formatDate(s.date) }}</span>
                                </li>
                            </ul>
                        </label>
                    </div>

                    <div class="flex flex-wrap items-center justify-between gap-3 border-t border-neutral-200 px-5 py-3">
                        <p v-if="d.suggested === null" class="text-sm text-amber-800">No suggestion: {{ reasonForNoSuggestion(d) }} Choose one.</p>
                        <label class="ml-auto flex cursor-pointer items-center gap-2 text-sm text-neutral-700">
                            <input type="checkbox" class="size-4 accent-teal-700" :checked="wizard.counselFlags.includes(d.row)" @change="wizard.toggleCounsel(d.row)" />
                            Flag for counsel: ask your lawyer to review this clause
                        </label>
                    </div>
                </fieldset>
            </li>
        </ol>

        <div class="mt-6 flex flex-col gap-1 text-sm text-neutral-500">
            <p>Highlighted words are the ones that differ from the other version. Every other clause is the same in all your contracts.</p>
            <p>Flagging a clause does not hold this contract back. The clause is listed for your lawyer when the contract goes to counsel, and the template keeps the flag until counsel has reviewed it.</p>
        </div>
    </section>
</template>
