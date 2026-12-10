<script setup>
import { formatDate, plural } from '@/format';
import { useWizard } from '@/stores/wizard';

defineEmits(['create']);
const wizard = useWizard();
</script>

<template>
    <div class="flex flex-col gap-6">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <h2 class="text-lg font-semibold">Your templates</h2>
            <button type="button" class="rounded-md bg-teal-700 px-4 py-2 text-sm font-semibold text-white hover:bg-teal-800" @click="$emit('create')">
                Create a template
            </button>
        </div>

        <ul class="grid gap-3 sm:grid-cols-2">
            <li v-for="t in wizard.savedTemplates" :key="t.id" class="flex flex-col gap-3 rounded-lg border border-neutral-200 bg-white p-5">
                <div>
                    <p class="font-semibold">{{ t.name }}</p>
                    <p class="text-sm text-neutral-600">Made from {{ plural(t.documents, 'contract') }} · {{ formatDate(t.created_at) }}</p>
                </div>
                <button
                    type="button"
                    class="self-start rounded-md border border-teal-700 px-3 py-1.5 text-sm font-medium text-teal-800 hover:bg-teal-50 disabled:opacity-50"
                    :disabled="!!wizard.busy"
                    @click="wizard.pickTemplate(t.id)"
                >
                    Use this template
                </button>
            </li>
        </ul>
    </div>
</template>
