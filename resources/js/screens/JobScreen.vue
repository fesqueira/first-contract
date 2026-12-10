<script setup>
import { computed, nextTick, onMounted } from 'vue';
import ScreenHeading from '@/components/ScreenHeading.vue';
import JobField from '@/screens/job/JobField.vue';
import { plural } from '@/format';
import { useWizard } from '@/stores/wizard';

const wizard = useWizard();
onMounted(async () => {
    await wizard.loadJobForm();
    if (wizard.focusField) {
        await nextTick();
        const input = document.getElementById(`field-${wizard.focusField}`);
        input?.scrollIntoView({ block: 'center' });
        input?.focus();
        wizard.focusField = null;
    }
});

const filled = computed(() => wizard.jobFields.filter((f) => ['notes', 'suggested', 'earlier_contract', 'next_number'].includes(wizard.jobValues[f.id]?.source)).length);
const open = computed(() => wizard.jobFields.filter((f) => !wizard.jobChecks[f.id]?.ok).length);
</script>

<template>
    <section>
        <ScreenHeading
            title="This job"
            lead="Paste the details of this job as you have them: an email, your notes. The form fills itself from them; check every value, and change anything. Nothing is copied from an earlier subcontract without you seeing it."
        />

        <div class="mb-8 flex flex-col gap-3 rounded-lg border border-neutral-200 bg-white p-5">
            <label for="job-notes" class="font-medium">The job details</label>
            <textarea
                id="job-notes"
                v-model="wizard.notes"
                rows="4"
                placeholder="e.g. Bayside Concrete Co. for the Lakewood Elementary School Addition project. Contract sum: $638,000. Start: July 13, 2026…"
                class="rounded-md border border-neutral-300 px-3 py-2"
            />
            <div class="flex flex-wrap items-center gap-4">
                <button
                    v-if="wizard.jobForm?.can_read_notes !== false"
                    type="button"
                    class="rounded-md bg-teal-700 px-4 py-2 text-sm font-semibold text-white hover:bg-teal-800 disabled:cursor-not-allowed disabled:bg-neutral-300"
                    :disabled="!wizard.notes.trim() || !!wizard.busy"
                    @click="wizard.readNotes()"
                >
                    Fill the form from my notes
                </button>
                <p v-else class="text-sm text-neutral-600">Reading notes needs the AI, which is not set up: type the values in the form below.</p>
                <p v-if="wizard.busy" class="flex items-center gap-2 text-sm text-neutral-700" role="status">
                    <span class="size-4 animate-spin rounded-full border-2 border-teal-700 border-t-transparent" aria-hidden="true" />{{ wizard.busy }}
                </p>
                <p v-else-if="wizard.notesMessage" class="text-sm text-amber-800" role="status">{{ wizard.notesMessage }}</p>
                <p v-else-if="wizard.notesRead" class="text-sm text-neutral-700" role="status">
                    {{ plural(filled, 'value') }} filled from your notes and your contracts.
                    <template v-if="open"> {{ plural(open, 'value is', 'values are') }} highlighted below: fill {{ open === 1 ? 'it' : 'them' }}.</template>
                </p>
            </div>
            <p v-if="wizard.error" class="text-sm text-red-700" role="alert">{{ wizard.error.message }}</p>
        </div>

        <div v-if="wizard.jobForm" class="flex flex-col gap-6">
            <section v-for="group in wizard.jobForm.groups" :key="group.id" :aria-labelledby="`group-${group.id}`" class="rounded-lg border border-neutral-200 bg-white">
                <h2 :id="`group-${group.id}`" class="border-b border-neutral-200 px-5 py-3 font-semibold">{{ group.title }}</h2>
                <div class="grid gap-5 p-5 md:grid-cols-2">
                    <JobField v-for="field in group.fields" :key="field.id" :field="field" />
                </div>
            </section>

            <section v-if="wizard.jobForm.fixed.length" class="rounded-lg border border-neutral-200 bg-neutral-50 px-5 py-4 text-sm">
                <h2 class="font-semibold">The same in all your contracts</h2>
                <dl class="mt-2 grid gap-x-6 gap-y-1 text-neutral-700 md:grid-cols-2">
                    <div v-for="f in wizard.jobForm.fixed" :key="f.label" class="flex gap-2">
                        <dt class="text-neutral-500">{{ f.label }}:</dt>
                        <dd>{{ f.value }}</dd>
                    </div>
                </dl>
            </section>
        </div>
    </section>
</template>
