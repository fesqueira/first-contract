<script setup>
import { computed, onMounted, ref } from 'vue';
import ScreenHeading from '@/components/ScreenHeading.vue';
import ContractComparison from '@/screens/done/ContractComparison.vue';
import { clauseTitle, formatDate, plural } from '@/format';
import { useWizard } from '@/stores/wizard';

const wizard = useWizard();
const t = computed(() => wizard.template);
const r = computed(() => wizard.readiness);

const selected = ref([]);
const newEmail = ref('');
const emailProblem = ref(null);
const adding = ref(false);

// Arriving here means all seven checks passed. Renee compares and confirms; then the rest of the screen opens.
onMounted(async () => {
    await wizard.loadReviewers();
    // With a single registered email, it is the obvious choice.
    if (wizard.reviewers?.length === 1) selected.value = [...wizard.reviewers];
});

const flagged = computed(() => (t.value?.wording ?? []).filter((d) => wizard.counselFlags.includes(d.row)));
const decided = computed(() =>
    // From the comparison Renee confirmed: the template's own fields may change once this contract is added to it.
    (r.value?.comparison?.terms ?? []).filter((term) => new Set(term.previous.map((p) => p.value)).size > 1),
);
const reference = computed(() => t.value?.documents[t.value.base]);
const sentAt = computed(() => (wizard.sent ? new Date(wizard.sent.sent_at).toLocaleString('en-US', { dateStyle: 'medium', timeStyle: 'short' }) : null));

async function register() {
    adding.value = true;
    emailProblem.value = await wizard.addReviewer(newEmail.value.trim());
    adding.value = false;
    if (!emailProblem.value) {
        const added = wizard.reviewers.find((e) => e.toLowerCase() === newEmail.value.trim().toLowerCase());
        if (added && !selected.value.includes(added)) selected.value = [...selected.value, added];
        newEmail.value = '';
    }
}

async function remove(email) {
    await wizard.removeReviewer(email);
    selected.value = selected.value.filter((e) => e !== email);
}
</script>

<template>
    <section>
        <ScreenHeading
            title="Your contract is ready"
            lead="It passed all seven checks. Compare it with your previous contracts and confirm it; then download it, and send it for revision before it is signed."
        />

        <div v-if="wizard.error" class="mb-6 rounded-lg border border-red-200 bg-red-50 p-4 text-sm text-red-900" role="alert">
            <p class="font-medium">{{ wizard.error.message }}</p>
            <ul v-if="wizard.error.details.length" class="mt-1 list-disc pl-5">
                <li v-for="d in wizard.error.details" :key="d">{{ d }}</li>
            </ul>
        </div>

        <ContractComparison />

        <div v-if="wizard.contractConfirmed" class="mt-6 grid gap-6 lg:grid-cols-2">
            <section aria-labelledby="download-heading" class="rounded-lg border border-neutral-200 bg-white p-5">
                <h2 id="download-heading" class="font-semibold text-neutral-900">The contract</h2>
                <p class="mt-1 text-sm text-neutral-700">{{ r?.title }}</p>
                <a
                    :href="`/ready/${r?.token}/download`"
                    :download="r?.name"
                    class="mt-4 inline-flex items-center gap-2 rounded-md bg-teal-700 px-4 py-2 text-sm font-semibold text-white hover:bg-teal-800"
                >
                    <span aria-hidden="true">↓</span> Download the contract
                </a>
                <p class="mt-2 text-xs text-neutral-500">{{ r?.name }} · Word document</p>
            </section>

            <section aria-labelledby="standard-heading" class="rounded-lg border border-neutral-200 bg-white p-5" aria-live="polite">
                <h2 id="standard-heading" class="font-semibold text-neutral-900">
                    <template v-if="wizard.standardSaved"><span class="text-teal-700" aria-hidden="true">✓</span> Saved as your standard</template>
                    <template v-else>Saving as your standard…</template>
                </h2>
                <p class="mt-1 text-sm text-neutral-700">The template “{{ t?.name }}” keeps what you decided for the next contract.</p>
                <ul class="mt-3 flex flex-col gap-1 text-sm text-neutral-700">
                    <li v-if="t?.wording.length">The wording you chose for {{ plural(t.wording.length, 'clause') }}: the next contract starts from it.</li>
                    <li v-else>All your contracts use the same wording: the next contract uses it too.</li>
                    <li v-if="flagged.length">{{ plural(flagged.length, 'clause') }} waiting for revision, until marked as reviewed.</li>
                    <li v-for="d in decided" :key="d.label">{{ d.label }}: {{ d.value }} this time. The next contract asks again, because your contracts disagree.</li>
                </ul>
            </section>
        </div>

        <section v-if="wizard.contractConfirmed" aria-labelledby="template-heading" class="mt-6 rounded-lg border border-neutral-200 bg-white p-5" aria-live="polite">
            <template v-if="!wizard.addedToTemplate">
                <h2 id="template-heading" class="font-semibold text-neutral-900">Keep your template up to date</h2>
                <p class="mt-1 max-w-3xl text-sm text-neutral-700">
                    Add this contract to the {{ plural(t?.documents.length ?? 0, 'contract') }} of “{{ t?.name }}”. The next contract is then compared with it too, and its subcontract number counts as used. The contract with the latest effective date is always your most recent one.
                </p>
                <button type="button" class="mt-4 rounded-md border border-teal-700 px-4 py-2 text-sm font-semibold text-teal-800 hover:bg-teal-50 disabled:opacity-50" :disabled="!!wizard.busy || !wizard.standardSaved" @click="wizard.addToTemplate()">
                    {{ wizard.busy === 'Adding to the template…' ? 'Adding…' : 'Add this contract to the template' }}
                </button>
            </template>
            <template v-else>
                <h2 id="template-heading" class="font-semibold text-neutral-900"><span class="text-teal-700" aria-hidden="true">✓</span> Added to your template</h2>
                <p class="mt-1 text-sm text-neutral-700">
                    “{{ t?.name }}” is now made from {{ plural(t?.documents.length ?? 0, 'contract') }}. Your most recent contract is {{ reference?.name }}<template v-if="reference?.date">, {{ formatDate(reference.date) }}</template>.
                </p>
                <p class="mt-2 text-sm text-neutral-600">
                    Need to change this contract, or the deal fell through?
                    <button type="button" class="font-medium text-teal-800 underline disabled:opacity-50" :disabled="!!wizard.busy" @click="wizard.undoAddToTemplate()">Take it out of the template</button>.
                </p>
            </template>
        </section>

        <section v-if="wizard.contractConfirmed" aria-labelledby="revision-heading" class="mt-6 rounded-lg border border-neutral-200 bg-white p-5">
            <h2 id="revision-heading" class="font-semibold text-neutral-900">Send for revision</h2>

            <p v-if="flagged.length" class="mt-1 text-sm text-neutral-700">
                The email attaches the contract and names {{ flagged.length === 1 ? 'the clause' : `the ${flagged.length} clauses` }} you flagged, with the wording used and the other versions:
                {{ flagged.map(clauseTitle).join(', ') }}.
            </p>
            <p v-else class="mt-1 text-sm text-neutral-700">The email attaches the contract. No clause is flagged, so it asks for a review of the whole contract.</p>

            <p v-if="wizard.reviewers === null" class="mt-4 text-sm text-neutral-600" role="status">Loading the registered emails…</p>

            <form v-else-if="!wizard.reviewers.length" class="mt-4 max-w-md" @submit.prevent="register">
                <label for="reviewer-email" class="block text-sm font-medium text-neutral-900">Register the email of who reviews your contracts</label>
                <p class="text-sm text-neutral-600">You do this once: the email is kept for your next contracts.</p>
                <div class="mt-2 flex gap-2">
                    <input
                        id="reviewer-email"
                        v-model="newEmail"
                        type="email"
                        autocomplete="email"
                        placeholder="legal@northgate.com"
                        class="min-w-0 flex-1 rounded-md border border-neutral-300 px-3 py-2 text-sm"
                        :aria-invalid="!!emailProblem"
                        aria-describedby="reviewer-email-problem"
                    />
                    <button type="submit" class="rounded-md bg-teal-700 px-4 py-2 text-sm font-medium text-white hover:bg-teal-800 disabled:opacity-50" :disabled="adding || !newEmail.trim()">Register</button>
                </div>
                <p v-if="emailProblem" id="reviewer-email-problem" class="mt-1 text-sm text-red-800">{{ emailProblem }}</p>
            </form>

            <template v-else>
                <fieldset class="mt-4">
                    <legend class="text-sm font-medium text-neutral-900">Send to <span class="font-normal text-neutral-600">(choose one or more)</span></legend>
                    <ul class="mt-2 flex flex-col gap-1">
                        <li v-for="email in wizard.reviewers" :key="email" class="flex items-center justify-between gap-3 rounded-md px-2 py-1 hover:bg-neutral-50">
                            <label class="flex min-w-0 items-center gap-2 text-sm">
                                <input v-model="selected" type="checkbox" :value="email" class="size-4 accent-teal-700" />
                                <span class="truncate">{{ email }}</span>
                            </label>
                            <button type="button" class="shrink-0 text-xs text-neutral-500 hover:text-red-800 hover:underline" :aria-label="`Remove ${email}`" @click="remove(email)">Remove</button>
                        </li>
                    </ul>
                </fieldset>

                <form class="mt-3 flex max-w-md flex-col gap-1" @submit.prevent="register">
                    <label for="another-email" class="text-sm text-neutral-700">Add another email</label>
                    <div class="flex gap-2">
                        <input
                            id="another-email"
                            v-model="newEmail"
                            type="email"
                            autocomplete="email"
                            class="min-w-0 flex-1 rounded-md border border-neutral-300 px-3 py-1.5 text-sm"
                            :aria-invalid="!!emailProblem"
                            aria-describedby="another-email-problem"
                        />
                        <button type="submit" class="rounded-md border border-neutral-300 px-3 py-1.5 text-sm font-medium hover:bg-neutral-50 disabled:opacity-50" :disabled="adding || !newEmail.trim()">Add</button>
                    </div>
                    <p v-if="emailProblem" id="another-email-problem" class="text-sm text-red-800">{{ emailProblem }}</p>
                </form>

                <div class="mt-5 flex flex-wrap items-center gap-3">
                    <button
                        type="button"
                        class="rounded-md bg-teal-700 px-5 py-2 text-sm font-semibold text-white hover:bg-teal-800 disabled:cursor-not-allowed disabled:bg-neutral-300"
                        :disabled="!selected.length || !!wizard.busy"
                        @click="wizard.sendForRevision(selected)"
                    >
                        {{ wizard.sent ? 'Send again' : 'Send for revision' }}
                    </button>
                    <span class="text-sm text-neutral-600">
                        <template v-if="wizard.busy === 'Sending…'">Sending…</template>
                        <template v-else-if="!selected.length">Choose at least one email.</template>
                        <template v-else>To {{ plural(selected.length, 'person', 'people') }}.</template>
                    </span>
                </div>
            </template>

            <div v-if="wizard.sent" class="mt-4 rounded-md border border-teal-200 bg-teal-50 p-4 text-sm text-teal-950" role="status">
                <p class="font-medium">Sent for revision on {{ sentAt }}.</p>
                <p class="mt-1">To {{ wizard.sent.sent_to.join(', ') }}<template v-if="wizard.sent.clauses.length">, naming {{ wizard.sent.clauses.join(', ') }}</template>.</p>
                <p v-if="flagged.length" class="mt-2">
                    When the review is done:
                    <button type="button" class="font-medium text-teal-800 underline" @click="wizard.markReviewed()">mark the flagged clauses as reviewed</button>.
                </p>
            </div>
        </section>

        <div class="mt-8 flex flex-wrap items-center gap-4">
            <button type="button" class="rounded-md border border-neutral-300 bg-white px-4 py-2 text-sm font-medium hover:bg-neutral-50" @click="wizard.startAnother()">
                Make another contract from this template
            </button>
        </div>
    </section>
</template>
