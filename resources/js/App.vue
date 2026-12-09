<script setup>
import { onMounted, ref, shallowRef } from 'vue';
import { SuperDocEditor } from '@superdoc/vue';
import '@superdoc/vue/style.css';

const contracts = ref([]);
const selected = ref(null);
const status = ref('Loading contract list…');
const report = shallowRef(null);
const error = ref(null);

onMounted(async () => {
    contracts.value = await (await fetch('/contracts')).json();
    selected.value = contracts.value[0]?.url ?? null;
});

function select(url) {
    report.value = null;
    error.value = null;
    status.value = 'Opening document…';
    selected.value = url;
}

async function onReady({ superdoc }) {
    const started = performance.now();
    status.value = 'Reading document…';
    const doc = superdoc.activeEditor?.doc;
    const [info, extract] = await Promise.all([doc.info({}), doc.extract({})]);

    const blockTypes = {};
    for (const block of extract.blocks) blockTypes[block.type] = (blockTypes[block.type] ?? 0) + 1;

    report.value = { info, extract, blockTypes, readMs: Math.round(performance.now() - started) };
    status.value = 'Ready';
    // Exposed for debugging in the browser console.
    window.__superdoc = superdoc;
    window.__report = report.value;
}

function onFailure(event) {
    error.value = event?.error?.message ?? String(event?.error ?? event);
    status.value = 'Failed';
}
</script>

<template>
    <div class="flex h-screen bg-neutral-100 text-neutral-900">
        <aside class="flex w-96 shrink-0 flex-col gap-4 overflow-y-auto border-r border-neutral-200 bg-white p-4 text-sm">
            <h1 class="text-lg font-semibold">SuperDoc test</h1>

            <label class="flex flex-col gap-1">
                <span class="font-medium">Contract</span>
                <select
                    class="rounded border border-neutral-300 px-2 py-1"
                    :value="selected"
                    @change="select($event.target.value)"
                >
                    <option v-for="c in contracts" :key="c.url" :value="c.url">{{ c.name }}</option>
                </select>
            </label>

            <p>Status: <strong>{{ status }}</strong></p>
            <p v-if="error" class="rounded bg-red-50 p-2 text-red-700">{{ error }}</p>

            <template v-if="report">
                <section>
                    <h2 class="mb-1 font-semibold">Counts</h2>
                    <dl class="grid grid-cols-2 gap-x-4">
                        <template v-for="(value, key) in report.info.counts" :key="key">
                            <dt class="text-neutral-500">{{ key }}</dt>
                            <dd class="text-right tabular-nums">{{ value }}</dd>
                        </template>
                    </dl>
                </section>

                <section>
                    <h2 class="mb-1 font-semibold">Blocks by type ({{ report.extract.blocks.length }})</h2>
                    <p v-for="(n, type) in report.blockTypes" :key="type">{{ type }}: {{ n }}</p>
                </section>

                <section>
                    <h2 class="mb-1 font-semibold">Outline</h2>
                    <p v-if="!report.info.outline.length" class="text-neutral-500">No headings detected.</p>
                    <p
                        v-for="item in report.info.outline"
                        :key="item.nodeId"
                        :style="{ paddingLeft: `${(item.level - 1) * 12}px` }"
                    >
                        {{ item.text }}
                    </p>
                </section>

                <p class="text-neutral-500">Read in {{ report.readMs }} ms · revision {{ report.info.revision }}</p>
            </template>
        </aside>

        <main class="min-w-0 flex-1 overflow-auto">
            <SuperDocEditor
                v-if="selected"
                :key="selected"
                :document="selected"
                document-mode="viewing"
                @ready="onReady"
                @content-error="onFailure"
                @exception="onFailure"
            >
                <template #loading><p class="p-8">Opening document…</p></template>
                <template #error="{ error: e }"><p class="p-8 text-red-700">Could not open: {{ e }}</p></template>
            </SuperDocEditor>
        </main>
    </div>
</template>
