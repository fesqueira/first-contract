<script setup>
import { computed, nextTick, ref } from 'vue';
import { clauseTitle, formatDate, plural } from '@/format';
import { useWizard } from '@/stores/wizard';

const wizard = useWizard();
const t = computed(() => wizard.template);

const renaming = ref(false);
const newName = ref('');
const nameInput = ref(null);

async function startRename() {
    newName.value = t.value.name;
    renaming.value = true;
    await nextTick();
    nameInput.value?.select();
}

async function saveName() {
    if (newName.value.trim() && (await wizard.renameTemplate(newName.value.trim()))) renaming.value = false;
}

const canRemove = (document) => wizard.uploads.length === t.value.documents.length && wizard.uploads[document] !== undefined;
const deviationLabels = computed(() => t.value.deviations.map((d) => d.label ?? 'a value'));
const wordingSaved = computed(() => t.value.wording.length > 0 && t.value.wording.every((d) => t.value.wording_choices?.[d.row] !== undefined));
// Flags saved by an earlier contract, until the legal team has reviewed the clauses.
const waiting = computed(() => t.value.wording.filter((d) => (t.value.counsel_flags ?? []).includes(d.row)));
</script>

<template>
    <div class="flex flex-col gap-6">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div v-if="!renaming">
                <p class="text-sm text-neutral-500">Template</p>
                <p class="flex items-baseline gap-3">
                    <span class="text-xl font-semibold">{{ t.name }}</span>
                    <button type="button" class="text-sm font-medium text-teal-800 hover:underline" @click="startRename">Rename</button>
                </p>
            </div>
            <form v-else class="flex flex-wrap items-end gap-2" @submit.prevent="saveName">
                <label class="flex flex-col gap-1 text-sm">
                    <span class="text-neutral-500">Template name</span>
                    <input ref="nameInput" v-model="newName" type="text" maxlength="120" class="w-72 rounded-md border border-neutral-300 px-3 py-2 text-base" />
                </label>
                <button type="submit" class="rounded-md bg-teal-700 px-4 py-2 text-sm font-semibold text-white hover:bg-teal-800" :disabled="!newName.trim()">Save</button>
                <button type="button" class="px-2 py-2 text-sm text-neutral-600 hover:underline" @click="renaming = false">Cancel</button>
            </form>
        </div>

        <section v-for="odd in t.odd_files" :key="odd.document" class="rounded-lg border border-amber-300 bg-amber-50 p-5" role="alert">
            <p class="font-medium text-amber-950">“{{ odd.name }}” does not look like your other contracts.</p>
            <p class="mt-1 text-sm text-amber-900">If it is another kind of contract, remove it and create a separate template for it. Mixing kinds of contract would mix their wording and their values.</p>
            <div v-if="!wizard.oddFilesKept" class="mt-4 flex flex-wrap gap-3">
                <button v-if="canRemove(odd.document)" type="button" class="rounded-md bg-amber-800 px-4 py-2 text-sm font-semibold text-white hover:bg-amber-900" @click="wizard.removeFile(odd.document)">
                    Remove it and compare the others again
                </button>
                <button v-else type="button" class="rounded-md bg-amber-800 px-4 py-2 text-sm font-semibold text-white hover:bg-amber-900" @click="wizard.chooseAnotherTemplate()">
                    Start over without it
                </button>
                <button type="button" class="rounded-md border border-amber-800 px-4 py-2 text-sm font-medium text-amber-900 hover:bg-amber-100" @click="wizard.oddFilesKept = true">
                    Keep it: it is the same kind of contract
                </button>
            </div>
            <p v-else class="mt-3 text-sm font-medium text-amber-900">Kept.</p>
        </section>

        <section aria-labelledby="made-from" class="rounded-lg border border-neutral-200 bg-white">
            <h2 id="made-from" class="border-b border-neutral-200 px-5 py-3 font-medium">Made from {{ plural(t.documents.length, 'contract') }}</h2>
            <ul class="divide-y divide-neutral-200">
                <li v-for="(doc, i) in t.documents" :key="doc.file" class="flex flex-wrap items-center justify-between gap-x-4 gap-y-1 px-5 py-3 text-sm">
                    <span class="font-medium">{{ doc.name }}<span v-if="doc.added_at" class="ml-2 font-normal text-neutral-500">Made here and added {{ formatDate(doc.added_at) }}</span></span>
                    <span class="flex items-center gap-3 text-neutral-600">
                        <span v-if="doc.date">{{ formatDate(doc.date) }}</span>
                        <span v-if="i === t.base" class="rounded-full bg-teal-100 px-2 py-0.5 text-xs font-medium text-teal-900">Most recent · the reference</span>
                        <button v-if="doc.added_at" type="button" class="font-medium text-teal-800 hover:underline disabled:opacity-50" :disabled="!!wizard.busy" :aria-label="`Remove ${doc.name} from the template`" @click="wizard.removeAddedContract(i)">Remove</button>
                    </span>
                </li>
            </ul>
            <p class="border-t border-neutral-200 px-5 py-3 text-sm text-neutral-600">
                <template v-if="t.recency_source">The most recent contract gives the layout, the wording and the values to suggest.</template>
                <template v-else>The dates in these contracts do not say which one is the most recent: the first one is used as the reference.</template>
            </p>
        </section>


        <section aria-label="What was found" class="grid gap-3 md:grid-cols-2">
            <div class="rounded-lg border border-neutral-200 bg-white p-5">
                <p class="font-medium">Wording</p>
                <p v-if="!t.wording.length" class="mt-1 text-sm text-neutral-600">
                    <span class="text-teal-700" aria-hidden="true">✓</span> All {{ t.documents.length }} contracts use the same wording.
                </p>
                <p v-else-if="wordingSaved" class="mt-1 text-sm text-neutral-600">
                    <span class="text-teal-700" aria-hidden="true">✓</span> {{ plural(t.wording.length, 'clause is', 'clauses are') }} worded differently. Your choice is saved as the standard: new contracts use it.
                </p>
                <button v-if="wordingSaved" type="button" class="mt-2 text-sm font-medium text-teal-800 underline" @click="wizard.changeWording()">
                    Change the wording
                </button>
                <p v-else-if="t.wording.length" class="mt-1 text-sm text-neutral-600">
                    {{ plural(t.wording.length, 'clause is', 'clauses are') }} worded differently. You choose the wording on the next screen.
                </p>
                <div v-if="waiting.length" class="mt-3 rounded-md bg-amber-50 p-3 text-sm text-amber-950">
                    <p class="font-medium">Waiting for revision: {{ waiting.map(clauseTitle).join(', ') }}</p>
                    <button type="button" class="mt-1 font-medium text-teal-800 underline" @click="wizard.markReviewed()">Mark as reviewed</button>
                </div>
            </div>
            <div class="rounded-lg border border-neutral-200 bg-white p-5">
                <p class="font-medium">Values that differ</p>
                <p v-if="!t.deviations.length" class="mt-1 text-sm text-neutral-600">
                    <span class="text-teal-700" aria-hidden="true">✓</span> Nothing to decide beyond this job’s details.
                </p>
                <p v-else class="mt-1 text-sm text-neutral-600">
                    {{ deviationLabels.join(', ') }} {{ t.deviations.length === 1 ? 'is' : 'are' }} not the same in all your contracts. You confirm {{ t.deviations.length === 1 ? 'it' : 'them' }} before sending.
                </p>
            </div>
        </section>

        <section v-if="t.divergences.length" class="rounded-lg border border-neutral-200 bg-white p-5">
            <p class="font-medium">Worth a look in your files</p>
            <p class="mt-1 text-sm text-neutral-600">These were found in the contracts you uploaded. They do not carry over: every value of the new contract is written fresh.</p>
            <ul class="mt-3 flex flex-col gap-1 text-sm">
                <li v-for="(d, i) in t.divergences" :key="i">
                    <span class="font-medium">{{ t.documents[d.document].name }}:</span> {{ d.message }}
                </li>
            </ul>
        </section>
    </div>
</template>
