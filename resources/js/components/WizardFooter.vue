<script setup>
import { useWizard } from '@/stores/wizard';

const wizard = useWizard();
</script>

<template>
    <footer class="border-t border-neutral-200 bg-white">
        <div class="mx-auto flex max-w-5xl items-center gap-4 px-6 py-4">
            <button
                v-if="wizard.step.id === 'contracts' && wizard.template"
                type="button"
                class="rounded-md border border-neutral-300 px-4 py-2 text-sm font-medium text-neutral-700 hover:bg-neutral-50"
                @click="wizard.chooseAnotherTemplate()"
            >
                Choose another template
            </button>
            <button
                v-else-if="!wizard.isFirst && !wizard.addedToTemplate"
                type="button"
                class="rounded-md border border-neutral-300 px-4 py-2 text-sm font-medium text-neutral-700 hover:bg-neutral-50"
                @click="wizard.back()"
            >
                Back
            </button>
            <p v-if="wizard.problems.length" class="ml-auto text-right text-sm text-neutral-600" role="status">
                {{ wizard.problems[0] }}
            </p>
            <button
                v-if="!wizard.isLast"
                type="button"
                class="rounded-md bg-teal-700 px-5 py-2 text-sm font-semibold text-white hover:bg-teal-800 disabled:cursor-not-allowed disabled:bg-neutral-300"
                :class="{ 'ml-auto': !wizard.problems.length }"
                :disabled="!wizard.canGoNext"
                @click="wizard.next()"
            >
                Next
            </button>
        </div>
    </footer>
</template>
