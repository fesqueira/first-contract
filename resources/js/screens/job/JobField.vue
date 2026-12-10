<script setup>
import { computed } from 'vue';
import { formatDate } from '@/format';
import { useWizard } from '@/stores/wizard';

const props = defineProps({ field: { type: Object, required: true } });
const wizard = useWizard();

const value = computed(() => wizard.jobValues[props.field.id]);
const check = computed(() => wizard.jobChecks[props.field.id]);
const text = computed(() => value.value?.text ?? '');
const missing = computed(() => !text.value.trim());
/** Missing values are highlighted once the notes were read or Renee left the field. */
const highlighted = computed(() => (missing.value && (wizard.notesRead || wizard.touched[props.field.id])) || (!missing.value && check.value && !check.value.ok));
const inputId = computed(() => `field-${props.field.id}`);

const badge = computed(() => {
    const v = value.value;
    if (!v || missing.value) return null;
    const doc = v.document !== undefined ? wizard.template.documents[v.document] : null;
    return {
        notes: { text: 'From your notes', tone: 'teal' },
        suggested: { text: 'Suggested from your notes: check it', tone: 'amber' },
        earlier_contract: { text: `Same project as ${doc?.name} · ${formatDate(doc?.date)}`, tone: 'sky' },
        next_number: { text: `Next in sequence after ${v.quote}: check it`, tone: 'amber' },
        today: { text: 'Today', tone: 'neutral' },
    }[v.source] ?? null;
});

const tones = {
    teal: 'bg-teal-50 text-teal-900 ring-teal-200',
    amber: 'bg-amber-50 text-amber-900 ring-amber-300',
    sky: 'bg-sky-50 text-sky-900 ring-sky-200',
    neutral: 'bg-neutral-100 text-neutral-700 ring-neutral-200',
};

const earlier = computed(() =>
    props.field.earlier.map((e) => ({ ...e, date: wizard.template.documents[e.document].date, latest: e.document === wizard.template.base })),
);
</script>

<template>
    <div class="flex flex-col gap-1.5" :class="field.long ? 'md:col-span-2' : ''">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <label :for="inputId" class="text-sm font-medium text-neutral-800">{{ field.label }}</label>
            <span v-if="badge" class="rounded-full px-2 py-0.5 text-xs font-medium ring-1" :class="tones[badge.tone]">{{ badge.text }}</span>
        </div>

        <component
            :is="field.long ? 'textarea' : 'input'"
            :id="inputId"
            :value="text"
            :rows="field.long ? 3 : undefined"
            :placeholder="field.example"
            :aria-invalid="highlighted"
            :aria-describedby="`${inputId}-help`"
            class="rounded-md border px-3 py-2"
            :class="highlighted ? 'border-amber-500 bg-amber-50/60 ring-1 ring-amber-500' : 'border-neutral-300 bg-white'"
            @input="wizard.setValue(field.id, $event.target.value)"
            @blur="wizard.touch(field.id)"
        />

        <div :id="`${inputId}-help`" class="flex flex-col gap-1 text-xs">
            <p v-if="value?.source === 'suggested' || value?.source === 'next_number'" class="flex flex-wrap items-center gap-2 text-amber-900">
                <template v-if="value.source === 'suggested'">Made from “{{ value.quote.replace(/[.;,]+$/, '') }}”.</template>
                <template v-else>The last subcontract for this project, {{ wizard.template.documents[value.document].name }}, is {{ value.quote }}. Numbers never repeat.</template>
                <button type="button" class="rounded border border-amber-700 px-2 py-0.5 font-medium hover:bg-amber-100" @click="wizard.confirmValue(field.id)">Looks right</button>
            </p>
            <p v-if="highlighted && missing" class="font-medium text-amber-800">Missing: {{ field.earlier.length ? 'decide it for this contract.' : 'type it here.' }}</p>
            <p v-else-if="check && !check.ok && !missing" class="font-medium text-red-700">{{ check.problem }}</p>
            <p v-else-if="check?.ok && (check.written.length > 1 || check.written[0] !== text.trim())" class="text-neutral-600">
                Written as: <span v-for="(w, i) in check.written" :key="w"><span v-if="i"> · </span><span class="font-medium text-neutral-800">{{ w }}</span></span>
            </p>
            <p v-if="earlier.length" class="text-neutral-500">
                Your contracts:
                <span v-for="(e, i) in earlier" :key="e.document"><span v-if="i"> · </span>{{ e.text }} ({{ formatDate(e.date) }}{{ e.latest ? ', most recent' : '' }})</span>.
                Not copied: you decide.
            </p>
        </div>
    </div>
</template>
