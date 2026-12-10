<script setup>
import { defineAsyncComponent, watch } from 'vue';
import StepBar from '@/components/StepBar.vue';
import WizardFooter from '@/components/WizardFooter.vue';
import ContractsScreen from '@/screens/ContractsScreen.vue';
import DoneScreen from '@/screens/DoneScreen.vue';
import JobScreen from '@/screens/JobScreen.vue';
import ReadyScreen from '@/screens/ReadyScreen.vue';
import WordingScreen from '@/screens/WordingScreen.vue';
import { useWizard } from '@/stores/wizard';

// SuperDoc is large: it loads when Renee reaches the check screen, not with the first page.
const CheckScreen = defineAsyncComponent(() => import('@/screens/CheckScreen.vue'));

const wizard = useWizard();
const screens = { contracts: ContractsScreen, wording: WordingScreen, job: JobScreen, check: CheckScreen, ready: ReadyScreen, done: DoneScreen };

watch(() => wizard.index, () => window.scrollTo({ top: 0 }));

if (import.meta.env.DEV) window.__wizard = wizard;
</script>

<template>
    <div class="flex min-h-screen flex-col bg-neutral-50 text-neutral-900">
        <header class="sticky top-0 z-10 border-b border-neutral-200 bg-white">
            <div class="mx-auto flex max-w-5xl flex-col gap-3 px-6 py-4">
                <div class="flex items-baseline justify-between gap-4">
                    <p class="font-semibold">First Contract</p>
                    <p v-if="wizard.template" class="truncate text-sm text-neutral-600">
                        Template: <span class="font-medium text-neutral-900">{{ wizard.template.name }}</span>
                    </p>
                </div>
                <StepBar />
            </div>
        </header>

        <main class="mx-auto w-full max-w-5xl flex-1 px-6 py-10">
            <component :is="screens[wizard.step.id]" :key="wizard.step.id" />
        </main>

        <WizardFooter class="sticky bottom-0" />
    </div>
</template>
