<script setup>
import { STEPS, useWizard } from '@/stores/wizard';

const wizard = useWizard();

function state(i) {
    if (wizard.skipped[STEPS[i].id]) return 'skipped';
    if (i === wizard.index) return 'current';
    return i <= wizard.reached ? 'seen' : 'ahead';
}
</script>

<template>
    <nav aria-label="Progress">
        <ol class="flex items-center gap-2">
            <li v-for="(s, i) in STEPS" :key="s.id" class="flex flex-1 items-center gap-2 last:flex-none">
                <button
                    type="button"
                    class="flex items-center gap-2 rounded-md px-1 py-1 text-left text-sm disabled:cursor-default"
                    :disabled="state(i) === 'ahead' || state(i) === 'skipped' || state(i) === 'current' || wizard.addedToTemplate"
                    :aria-current="state(i) === 'current' ? 'step' : undefined"
                    @click="wizard.goTo(i)"
                >
                    <span
                        class="flex size-7 shrink-0 items-center justify-center rounded-full text-xs font-semibold"
                        :class="{
                            'bg-teal-700 text-white': state(i) === 'current',
                            'bg-teal-100 text-teal-800': state(i) === 'seen',
                            'border border-neutral-300 text-neutral-500': state(i) === 'ahead',
                            'border border-dashed border-neutral-300 text-neutral-400': state(i) === 'skipped',
                        }"
                    >
                        <span v-if="state(i) === 'seen' && i < wizard.index" aria-hidden="true">✓</span>
                        <span v-else>{{ i + 1 }}</span>
                    </span>
                    <span class="hidden flex-col leading-tight whitespace-nowrap md:flex">
                        <span
                            :class="{
                                'font-semibold text-neutral-900': state(i) === 'current',
                                'text-neutral-700': state(i) === 'seen',
                                'text-neutral-500': state(i) === 'ahead',
                                'text-neutral-400 line-through': state(i) === 'skipped',
                            }"
                        >{{ s.title }}</span>
                        <span v-if="state(i) === 'skipped'" class="text-xs text-neutral-400">Not needed</span>
                    </span>
                </button>
                <span v-if="i < STEPS.length - 1" class="h-px flex-1 bg-neutral-200" aria-hidden="true" />
            </li>
        </ol>
    </nav>
</template>
