<script setup>
import { computed, ref } from 'vue';
import { formatSize } from '@/format';
import { useWizard } from '@/stores/wizard';

defineProps({ canCancel: { type: Boolean, default: false } });
defineEmits(['cancel']);

const MAX_BYTES = 20 * 1024 * 1024;
const wizard = useWizard();
const dragging = ref(false);
const refused = ref([]);
const input = ref(null);

const files = computed(() => wizard.draft.files);
const enough = computed(() => files.value.length >= 2);

function add(list) {
    refused.value = [];
    wizard.error = null;
    for (const file of list) {
        if (!file.name.toLowerCase().endsWith('.docx')) {
            refused.value.push(`“${file.name}” is not a Word file (.docx).`);
        } else if (file.size > MAX_BYTES) {
            refused.value.push(`“${file.name}” is larger than 20 MB.`);
        } else if (!files.value.some((f) => f.name === file.name && f.size === file.size)) {
            wizard.draft.files.push(file);
        }
    }
}

function drop(event) {
    dragging.value = false;
    add(event.dataTransfer.files);
}

function picked(event) {
    add(event.target.files);
    event.target.value = '';
}

function remove(i) {
    wizard.error = null;
    wizard.draft.files.splice(i, 1);
}
</script>

<template>
    <div class="flex flex-col gap-6">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <h2 class="text-lg font-semibold">Create a template</h2>
            <button v-if="canCancel" type="button" class="text-sm font-medium text-teal-800 hover:underline" @click="$emit('cancel')">
                Back to your templates
            </button>
        </div>

        <ol class="grid gap-6 md:grid-cols-[1fr_16rem]">
            <li class="flex flex-col gap-3">
                <p class="font-medium">Add two or more signed contracts of the same kind</p>
                <label
                    class="flex cursor-pointer flex-col items-center gap-2 rounded-lg border-2 border-dashed px-6 py-10 text-center transition"
                    :class="dragging ? 'border-teal-600 bg-teal-50' : 'border-neutral-300 bg-white hover:border-neutral-400'"
                    @dragover.prevent="dragging = true"
                    @dragleave.prevent="dragging = false"
                    @drop.prevent="drop"
                >
                    <span class="font-medium text-neutral-800">Drop your Word files here</span>
                    <span class="text-sm text-neutral-500">or <span class="font-medium text-teal-800 underline">choose them on your computer</span> · .docx, up to 20 MB each</span>
                    <input ref="input" type="file" accept=".docx,application/vnd.openxmlformats-officedocument.wordprocessingml.document" multiple class="sr-only" @change="picked" />
                </label>

                <ul v-if="refused.length" class="text-sm text-red-700" role="alert">
                    <li v-for="message in refused" :key="message">{{ message }}</li>
                </ul>

                <ul v-if="files.length" class="divide-y divide-neutral-200 rounded-lg border border-neutral-200 bg-white">
                    <li v-for="(file, i) in files" :key="file.name + file.size" class="flex items-center justify-between gap-4 px-4 py-2 text-sm">
                        <span class="truncate">{{ file.name }}</span>
                        <span class="flex shrink-0 items-center gap-4">
                            <span class="text-neutral-500">{{ formatSize(file.size) }}</span>
                            <button type="button" class="font-medium text-neutral-600 hover:text-red-700" :aria-label="`Remove ${file.name}`" @click="remove(i)">Remove</button>
                        </span>
                    </li>
                </ul>
            </li>

            <li class="flex flex-col gap-3">
                <label for="template-name" class="font-medium">Name it</label>
                <input
                    id="template-name"
                    v-model="wizard.draft.name"
                    type="text"
                    maxlength="120"
                    placeholder="e.g. Subcontract agreement"
                    class="rounded-md border border-neutral-300 px-3 py-2"
                />
                <p class="text-sm text-neutral-500">Optional. Left empty, the contracts’ title is used. You can rename it later.</p>
            </li>
        </ol>

        <div class="flex flex-wrap items-center gap-4 border-t border-neutral-200 pt-6">
            <button
                type="button"
                class="rounded-md bg-teal-700 px-5 py-2 text-sm font-semibold text-white hover:bg-teal-800 disabled:cursor-not-allowed disabled:bg-neutral-300"
                :disabled="!enough"
                @click="wizard.createTemplate()"
            >
                Create the template
            </button>
            <p v-if="!enough" class="text-sm text-neutral-600">
                {{ files.length === 1 ? 'Add one more contract: the product learns from what changes between them.' : 'Add at least two contracts.' }}
            </p>
            <span class="ml-auto text-sm text-neutral-500">No files at hand?</span>
            <button type="button" class="rounded-md border border-neutral-300 bg-white px-4 py-2 text-sm font-medium text-neutral-700 hover:bg-neutral-50" @click="wizard.createTemplate({ samples: true })">
                Use Northgate’s sample files
            </button>
        </div>
    </div>
</template>
