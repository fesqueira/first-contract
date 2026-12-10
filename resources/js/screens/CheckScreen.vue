<script setup>
import { SuperDocEditor } from '@superdoc/vue';
import '@superdoc/vue/style.css';
import { computed, onMounted, ref, shallowRef } from 'vue';
import { ApiError, post } from '@/api';
import ScreenHeading from '@/components/ScreenHeading.vue';
import { applyFill, highlight, placeAtClick } from '@/fill';
import { useWizard } from '@/stores/wizard';

const HIGHLIGHT = '#FDE68A';
const wizard = useWizard();
const url = `/templates/${wizard.template.id}/files/${wizard.template.base}`;

const plan = shallowRef(null);
const placed = shallowRef([]);
const removed = shallowRef([]);
const status = ref('Preparing your contract…');

// The fill plan first: if a value is missing, SuperDoc is not even opened.
onMounted(async () => {
    wizard.contractFile = null;
    wizard.fillProblems = [];
    try {
        plan.value = await post(`/templates/${wizard.template.id}/fill`, { values: wizard.jobInputs(), wording: wizard.wordingChoices });
        status.value = 'Opening your contract…';
    } catch (e) {
        wizard.fillProblems = e instanceof ApiError && e.body?.problems?.length ? e.body.problems : [e.message];
    }
});

async function onReady({ superdoc }) {
    if (import.meta.env.DEV) window.__superdoc = superdoc;
    const doc = superdoc.activeEditor.doc;
    status.value = 'Writing your values in every place…';
    const result = await applyFill(doc, plan.value.edits);
    if (result.problems.length) {
        wizard.fillProblems = result.problems;
        return;
    }
    // The file to send is exported before anything is highlighted: highlights are for reading here only.
    wizard.contractFile = await superdoc.export({ triggerDownload: false });
    await highlight(doc, result.placed, HIGHLIGHT);
    placed.value = result.placed;
    removed.value = result.removed;
    superdoc.setDocumentMode('viewing');
    status.value = null;
}

// Click-to-field: a click on a highlighted value takes Renee back to its field on screen 3.
function onDocumentClick(event) {
    const hit = placeAtClick(placed.value, event);
    if (hit?.field) wizard.editField(hit.field);
}

// A pointer over the values that can be clicked, and only those.
function onDocumentHover(event) {
    event.currentTarget.style.cursor = placeAtClick(placed.value, event)?.field ? 'pointer' : '';
}

function onFailure(event) {
    wizard.fillProblems = [`The contract could not be opened: ${event?.error?.message ?? event}`];
}

/** One line per value: the field and the text written for it (the first place). */
const values = computed(() => {
    const seen = new Map();
    for (const p of placed.value) {
        if (p.kind !== 'value' || seen.has(p.field)) continue;
        seen.set(p.field, { field: p.field, label: p.label, text: p.text, places: placed.value.filter((q) => q.field === p.field).length });
    }
    return [...seen.values()];
});
const filledPlaces = computed(() => placed.value.filter((p) => p.kind === 'value').length);
const reworded = computed(() => placed.value.filter((p) => p.kind === 'clause'));
const added = computed(() => placed.value.filter((p) => p.kind === 'clause_add'));
const clip = (text) => (text.length > 90 ? `${text.slice(0, 90)}…` : text);
</script>

<template>
    <section>
        <ScreenHeading
            title="Check the document"
            lead="This is your contract, with this job's values highlighted. Read it through. To change a value, click it in the document or use Change in the list."
        />

        <div v-if="wizard.fillProblems.length" class="mb-6 rounded-lg border border-red-200 bg-red-50 p-5 text-sm text-red-900" role="alert">
            <p class="font-medium">The contract could not be filled. Nothing was written.</p>
            <ul class="mt-2 list-disc pl-5">
                <li v-for="p in wizard.fillProblems" :key="p">{{ p }}</li>
            </ul>
            <button type="button" class="mt-3 rounded-md border border-red-700 px-3 py-1.5 font-medium hover:bg-red-100" @click="wizard.back()">Back to This job</button>
        </div>

        <div v-else class="grid gap-6 lg:grid-cols-[18rem_1fr]">
            <aside class="flex flex-col gap-3 lg:sticky lg:top-40 lg:max-h-[70vh] lg:self-start lg:overflow-y-auto">
                <p v-if="status" class="flex items-center gap-2 text-sm text-neutral-700" role="status">
                    <span class="size-4 animate-spin rounded-full border-2 border-teal-700 border-t-transparent" aria-hidden="true" />{{ status }}
                </p>
                <template v-else>
                    <p class="text-sm text-neutral-700" role="status">
                        <span class="font-semibold">{{ filledPlaces }} places</span> filled with {{ values.length }} values. Everything else is your contract, word for word.
                    </p>
                    <ul class="divide-y divide-neutral-200 rounded-lg border border-neutral-200 bg-white text-sm">
                        <li v-for="v in values" :key="v.field" class="flex items-start justify-between gap-3 px-3 py-2">
                            <span class="min-w-0">
                                <span class="block text-xs text-neutral-500">{{ v.label }}<template v-if="v.places > 1"> · {{ v.places }} places</template></span>
                                <span class="block truncate font-medium" :title="v.text">{{ v.text }}</span>
                            </span>
                            <button type="button" class="shrink-0 text-xs font-medium text-teal-800 hover:underline" @click="wizard.editField(v.field)">Change</button>
                        </li>
                    </ul>
                    <div v-if="reworded.length || added.length || removed.length" class="flex flex-col gap-2 text-sm text-neutral-700">
                        <p class="font-medium text-neutral-900">The wording you chose</p>
                        <p v-if="reworded.length">{{ reworded.length === 1 ? 'One clause is' : `${reworded.length} clauses are` }} reworded.</p>
                        <p v-for="c in added" :key="c.blockId"><span class="font-medium text-teal-800">Added:</span> {{ clip(c.text) }} <span class="text-neutral-500">(from {{ c.source }})</span></p>
                        <p v-for="c in removed" :key="c.blockId"><span class="font-medium text-red-800">Removed:</span> <span class="line-through">{{ clip(c.expected) }}</span></p>
                    </div>
                </template>
            </aside>

            <div class="check-document h-[75vh] overflow-auto rounded-lg border border-neutral-200 bg-neutral-100" @click="onDocumentClick" @mousemove="onDocumentHover">
                <SuperDocEditor v-if="plan" :document="url" document-mode="editing" @ready="onReady" @content-error="onFailure" @exception="onFailure">
                    <template #loading><p class="p-8 text-sm text-neutral-600">Opening your contract…</p></template>
                </SuperDocEditor>
            </div>
        </div>
    </section>
</template>

