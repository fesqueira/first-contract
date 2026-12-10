<script setup>
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import ScreenHeading from '@/components/ScreenHeading.vue';
import CreateTemplate from '@/screens/contracts/CreateTemplate.vue';
import TemplateList from '@/screens/contracts/TemplateList.vue';
import TemplateSummary from '@/screens/contracts/TemplateSummary.vue';
import { useWizard } from '@/stores/wizard';

const wizard = useWizard();

const view = computed(() => {
    if (wizard.template) return 'summary';
    if (wizard.creating || wizard.savedTemplates?.length === 0) return 'create';
    return wizard.savedTemplates ? 'list' : 'loading';
});

// The saved templates are (re)loaded whenever the list is needed and not known.
watch(
    () => !wizard.template && wizard.savedTemplates === null && !wizard.busy && !wizard.error,
    (needed) => needed && wizard.loadTemplates(),
    { immediate: true },
);

// Seconds since the analysis started: an honest sign that something is happening.
const seconds = ref(0);
let timer = null;
watch(
    () => wizard.busy,
    (busy) => {
        clearInterval(timer);
        seconds.value = 0;
        if (busy) timer = setInterval(() => seconds.value++, 1000);
    },
);
onBeforeUnmount(() => clearInterval(timer));
</script>

<template>
    <section>
        <ScreenHeading
            title="Your contracts"
            lead="Pick one of your templates, or create one from two or more of your signed contracts of the same kind. The product learns from what changes between them."
        />

        <div v-if="wizard.busy" class="flex items-center gap-4 rounded-lg border border-neutral-200 bg-white p-6" role="status" aria-live="polite">
            <span class="size-5 shrink-0 animate-spin rounded-full border-2 border-teal-700 border-t-transparent" aria-hidden="true" />
            <div>
                <p class="font-medium">{{ wizard.busy }}</p>
                <p v-if="wizard.busy.startsWith('Reading')" class="text-sm text-neutral-600">
                    Aligning the paragraphs, finding what changes and checking every value. This can take up to a minute. {{ seconds }} s
                </p>
            </div>
        </div>

        <div v-else class="flex flex-col gap-6">
            <div v-if="wizard.error" class="rounded-lg border border-red-200 bg-red-50 p-4 text-sm text-red-800" role="alert">
                <p class="font-medium">{{ wizard.error.message }}</p>
                <ul v-if="wizard.error.details.length > 1" class="mt-1 list-disc pl-5">
                    <li v-for="detail in wizard.error.details" :key="detail">{{ detail }}</li>
                </ul>
            </div>

            <TemplateSummary v-if="view === 'summary'" />
            <CreateTemplate v-else-if="view === 'create'" :can-cancel="!!wizard.savedTemplates?.length" @cancel="wizard.showCreate(false)" />
            <TemplateList v-else-if="view === 'list'" @create="wizard.showCreate(true)" />
        </div>
    </section>
</template>
