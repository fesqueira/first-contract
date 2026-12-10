import { defineStore } from 'pinia';
import { computed, ref } from 'vue';
import { ApiError, getJson, post, request } from '@/api';

/**
 * The whole flow in one store: which screen is shown, and what Renee has chosen so far.
 * One screen at a time; Next is blocked while the current screen has problems, Back is always there.
 */
export const STEPS = [
    { id: 'contracts', title: 'Your contracts' },
    { id: 'wording', title: 'Standard wording' },
    { id: 'job', title: 'This job' },
    { id: 'check', title: 'Check the document' },
    { id: 'ready', title: 'Ready to send' },
    { id: 'done', title: 'Done' },
];

export const useWizard = defineStore('wizard', () => {
    const index = ref(0);
    /** The furthest screen reached, so the step bar can jump back to any screen already seen. */
    const reached = ref(0);

    /** The template this contract is made from, as GET /templates/{id} returns it. */
    const template = ref(null);
    /** Chosen wording per clause that differs: row => variant index. */
    const wordingChoices = ref({});
    /** Rows of clauses flagged for counsel. */
    const counselFlags = ref([]);

    /** Screen 1: the saved templates, the files and name of the template being created, and what is going on. */
    const savedTemplates = ref(null);
    const draft = ref({ files: [], name: '' });
    /** Renee is on the "Create a template" panel rather than the list of her templates. */
    const creating = ref(false);
    /** The files the current template was made from, in order, when they were uploaded in this visit. */
    const uploads = ref([]);
    /** Renee looked at the files that do not look like the others and kept them. */
    const oddFilesKept = ref(false);
    const busy = ref(null);
    const error = ref(null);

    const step = computed(() => STEPS[index.value]);

    /** Screens that are not needed for this template, and are passed over. */
    const skipped = computed(() => {
        const wording = template.value?.wording ?? [];
        const allChosen = wording.every((d) => template.value.wording_choices?.[d.row] !== undefined);

        return { wording: template.value !== null && (wording.length === 0 || allChosen) };
    });

    /** What stops Renee from going on, per screen, in plain words. */
    const problems = computed(() => {
        switch (step.value.id) {
            case 'contracts':
                if (!template.value) return ['Choose a template, or create one from your contracts.'];
                return template.value.odd_files.length && !oddFilesKept.value
                    ? ['Remove the file that does not look like the others, or keep it.']
                    : [];
            case 'wording': {
                const open = (template.value?.wording ?? []).filter((d) => wordingChoices.value[d.row] === undefined).length;
                return open ? [`Choose the wording for ${open === 1 ? 'one clause' : `${open} clauses`}.`] : [];
            }
            default:
                return [];
        }
    });

    const isFirst = computed(() => neighbour(-1) === null);
    const isLast = computed(() => neighbour(1) === null);
    const canGoNext = computed(() => !isLast.value && problems.value.length === 0);

    function neighbour(direction) {
        for (let i = index.value + direction; i >= 0 && i < STEPS.length; i += direction) {
            if (!skipped.value[STEPS[i].id]) return i;
        }
        return null;
    }

    function next() {
        if (!canGoNext.value) return;
        index.value = neighbour(1);
        reached.value = Math.max(reached.value, index.value);
    }

    function back() {
        if (!isFirst.value) index.value = neighbour(-1);
    }

    /** Jump to a screen already seen. */
    function goTo(i) {
        if (i <= reached.value && !skipped.value[STEPS[i].id]) index.value = i;
    }

    /** A new template starts the contract over: nothing chosen for another template is kept. */
    function useTemplate(saved, files = []) {
        template.value = saved;
        uploads.value = files;
        oddFilesKept.value = false;
        wordingChoices.value = { ...(saved?.wording_choices ?? {}) };
        counselFlags.value = [...(saved?.counsel_flags ?? [])];
        reached.value = index.value;
    }

    /** Runs an API call with a "what is going on" message, keeping the server's message on failure. */
    async function run(message, call) {
        busy.value = message;
        error.value = null;
        try {
            return await call();
        } catch (e) {
            error.value = e instanceof ApiError ? { message: e.message, details: Object.values(e.errors).flat() } : { message: 'Something went wrong. Please try again.', details: [] };
            return null;
        } finally {
            busy.value = null;
        }
    }

    async function loadTemplates() {
        const list = await run('Loading your templates…', () => getJson('/templates'));
        if (list) savedTemplates.value = list;
    }

    async function pickTemplate(id) {
        const saved = await run('Opening the template…', () => getJson(`/templates/${id}`));
        if (saved) useTemplate(saved);
    }

    /** Creates a template from the draft files, or from the sample contracts. */
    async function createTemplate({ samples = false } = {}) {
        const form = new FormData();
        if (draft.value.name.trim()) form.append('name', draft.value.name.trim());
        if (samples) form.append('samples', '1');
        else draft.value.files.forEach((file) => form.append('files[]', file));

        const count = samples ? 'the sample' : draft.value.files.length;
        const saved = await run(`Reading and comparing ${count} contracts…`, () => post('/templates', form));
        if (saved) {
            useTemplate(saved, samples ? [] : [...draft.value.files]);
            draft.value = { files: [], name: '' };
            creating.value = false;
            savedTemplates.value = null;
        }
    }

    /** Removes a file that does not belong and analyses the others again; with fewer than two left, back to the upload. */
    async function removeFile(document) {
        const remaining = uploads.value.filter((_, i) => i !== document);
        const name = template.value.name;
        const deleted = await run('Removing the file…', () => request('DELETE', `/templates/${template.value.id}`));
        if (deleted === null && error.value) return;

        draft.value = { files: remaining, name };
        creating.value = true;
        useTemplate(null);
        if (remaining.length >= 2) await createTemplate();
    }

    async function renameTemplate(name) {
        const saved = await run('Renaming…', () => request('PATCH', `/templates/${template.value.id}`, { name }));
        if (saved) template.value = { ...template.value, name: saved.name, updated_at: saved.updated_at };
        return saved !== null;
    }

    function chooseAnotherTemplate() {
        useTemplate(null);
        error.value = null;
    }

    function showCreate(show) {
        creating.value = show;
        error.value = null;
    }

    return {
        index, reached, step, template, wordingChoices, counselFlags,
        savedTemplates, draft, creating, uploads, oddFilesKept, busy, error,
        skipped, problems, isFirst, isLast, canGoNext,
        next, back, goTo, useTemplate,
        loadTemplates, pickTemplate, createTemplate, removeFile, renameTemplate, chooseAnotherTemplate, showCreate,
    };
});
