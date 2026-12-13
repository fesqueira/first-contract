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
    /** Rows of clauses flagged for revision by the legal team (saved in the template as counsel_flags). */
    const counselFlags = ref([]);
    /** Screen 5: the value Renee confirmed for each deviation (retainage), by field id. */
    const confirmations = ref({});
    /** Screen 1: Renee asked to change wording already saved, so screen 2 is shown again. */
    const wordingReopened = ref(false);
    /** Screen 5: the answer of the seven checks ({token, ready, checks}), or null while they run. */
    const readiness = ref(null);
    const readinessError = ref(null);
    /** Screen 6: the emails registered for revision (null until loaded), the saved standard, the last sending. */
    const reviewers = ref(null);
    const standardSaved = ref(false);
    const sent = ref(null);
    /** Screen 6: Renee confirmed the comparison with the earlier contracts; download and sending open. */
    const contractConfirmed = ref(false);
    /**
     * Screen 6: this contract is now one of the template's contracts. Until Renee undoes it or starts another
     * contract, this one is finished: its values cannot change behind the template's back.
     */
    const addedToTemplate = ref(false);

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

    /** Screen 3: the form for this template, Renee's notes, the values (text + where each came from) and how each reads. */
    const jobForm = ref(null);
    const notes = ref('');
    const notesRead = ref(false);
    const notesMessage = ref(null);
    const jobValues = ref({});
    const jobChecks = ref({});
    const touched = ref({});
    let checkTimer = null;

    /** Screen 4: the filled contract (a clean .docx, no highlights) and any reason it could not be filled. */
    const contractFile = ref(null);
    const fillProblems = ref([]);
    /** A field to put the cursor in when Renee comes back to screen 3 from the document. */
    const focusField = ref(null);

    const jobFields = computed(() => (jobForm.value?.groups ?? []).flatMap((g) => g.fields));

    const step = computed(() => STEPS[index.value]);

    /** Screens that are not needed for this template, and are passed over. */
    const skipped = computed(() => {
        const wording = template.value?.wording ?? [];
        const allChosen = wording.every((d) => template.value.wording_choices?.[d.row] !== undefined);

        return { wording: template.value !== null && (wording.length === 0 || (allChosen && !wordingReopened.value)) };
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
            case 'job': {
                if (!jobForm.value) return ['Loading the form…'];
                const open = jobFields.value.filter((f) => !jobChecks.value[f.id]?.ok).length;
                const unchecked = jobFields.value.filter((f) => ['suggested', 'next_number'].includes(jobValues.value[f.id]?.source)).length;
                if (open) return [`${open === 1 ? 'One value is' : `${open} values are`} still to fill${notesRead.value ? ': see the highlighted fields' : ''}.`];
                return unchecked ? [`Check ${unchecked === 1 ? 'the suggested value' : `${unchecked} suggested values`} in the form.`] : [];
            }
            case 'check':
                if (fillProblems.value.length) return ['The contract could not be filled: see the message above it.'];
                return contractFile.value ? [] : ['Filling your contract…'];
            case 'ready': {
                if (readinessError.value) return ['The checks could not run: see the message above them.'];
                if (!readiness.value) return ['Checking your contract…'];
                const failing = readiness.value.checks.filter((c) => !c.ok).length;
                return failing ? [`${failing === 1 ? 'One check does' : `${failing} checks do`} not pass yet: see the list.`] : [];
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
        if (!isFirst.value && !addedToTemplate.value) index.value = neighbour(-1);
    }

    /** Jump to a screen already seen. */
    function goTo(i) {
        if (!addedToTemplate.value && i <= reached.value && !skipped.value[STEPS[i].id]) index.value = i;
    }

    /** The same, by screen name. */
    function goToStep(id) {
        goTo(STEPS.findIndex((s) => s.id === id));
    }

    /** A new template starts the contract over: nothing chosen for another template is kept. */
    function useTemplate(saved, files = []) {
        template.value = saved;
        uploads.value = files;
        oddFilesKept.value = false;
        wordingChoices.value = { ...(saved?.wording_choices ?? {}) };
        counselFlags.value = [...(saved?.counsel_flags ?? [])];
        jobForm.value = null;
        notes.value = '';
        notesRead.value = false;
        notesMessage.value = null;
        jobValues.value = {};
        jobChecks.value = {};
        touched.value = {};
        contractFile.value = null;
        fillProblems.value = [];
        confirmations.value = {};
        wordingReopened.value = false;
        readiness.value = null;
        readinessError.value = null;
        standardSaved.value = false;
        sent.value = null;
        contractConfirmed.value = false;
        addedToTemplate.value = false;
        reached.value = index.value;
    }

    /** Something in the contract changed: the file, its checks and its confirmation are out of date, so the later screens are done again. */
    function contractChanged() {
        contractFile.value = null;
        readiness.value = null;
        contractConfirmed.value = false;
        standardSaved.value = false;
        sent.value = null;
        reached.value = Math.min(reached.value, index.value);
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

    /** Screen 2: one wording per clause that differs, and the clauses Renee wants the legal team to review. */
    function chooseWording(row, variant) {
        wordingChoices.value = { ...wordingChoices.value, [row]: variant };
        contractChanged();
    }

    function useSuggestions() {
        const chosen = { ...wordingChoices.value };
        for (const d of template.value?.wording ?? []) {
            if (d.suggested !== null && chosen[d.row] === undefined) chosen[d.row] = d.suggested;
        }
        wordingChoices.value = chosen;
        contractChanged();
    }

    function toggleCounsel(row) {
        counselFlags.value = counselFlags.value.includes(row) ? counselFlags.value.filter((r) => r !== row) : [...counselFlags.value, row];
    }

    async function loadJobForm() {
        if (jobForm.value || !template.value) return;
        const form = await run('Preparing the form…', () => getJson(`/templates/${template.value.id}/form`));
        if (!form) return;
        jobForm.value = form;
        jobValues.value = { ...form.initial, ...jobValues.value };
        await checkValues();
    }

    async function readNotes() {
        const answer = await run('Reading your notes…', () => post(`/templates/${template.value.id}/extract`, { notes: notes.value }));
        if (!answer) return;
        notesRead.value = true;
        notesMessage.value = answer.message ?? null;
        // Reading the notes again never replaces what Renee typed herself.
        const mine = Object.fromEntries(Object.entries(jobValues.value).filter(([, v]) => v.source === 'typed' && v.text.trim()));
        jobValues.value = { ...jobValues.value, ...answer.values, ...mine };
        contractChanged();
        await checkValues();
    }

    /** Renee types: the value is hers from now on, whatever filled it before. */
    function setValue(id, text) {
        jobValues.value = { ...jobValues.value, [id]: { text, source: 'typed' } };
        contractChanged();
        clearTimeout(checkTimer);
        checkTimer = setTimeout(checkValues, 300);
    }

    function confirmValue(id) {
        jobValues.value = { ...jobValues.value, [id]: { ...jobValues.value[id], source: 'typed' } };
    }

    function touch(id) {
        touched.value = { ...touched.value, [id]: true };
    }

    async function checkValues() {
        const values = Object.fromEntries(jobFields.value.map((f) => [f.id, jobValues.value[f.id]?.text ?? '']));
        try {
            jobChecks.value = (await post(`/templates/${template.value.id}/check`, { values })).fields;
            // Today is only a starting point for the effective date: when the work starts earlier, Renee gives the date herself.
            const late = jobFields.value.find((f) => jobValues.value[f.id]?.source === 'today' && jobChecks.value[f.id]?.ok === false);
            if (late) {
                jobValues.value = { ...jobValues.value, [late.id]: { text: '', source: 'typed' } };
                jobChecks.value = { ...jobChecks.value, [late.id]: { ok: false, problem: 'Missing.' } };
                touch(late.id);
            }
        } catch {
            // The next change checks again; Next stays blocked meanwhile.
        }
    }

    /** The inputs for the fill plan: what Renee typed for each field of the form. */
    function jobInputs() {
        return Object.fromEntries(jobFields.value.map((f) => [f.id, jobValues.value[f.id]?.text ?? '']));
    }

    /** Back to screen 3 with the cursor in a field ("Change" next to a value, or a click on it in the document). */
    function editField(id) {
        focusField.value = id;
        goToStep('job');
    }

    /** Runs the seven "ready to send" checks on the filled contract file (screen 5). */
    async function checkReadiness() {
        if (!contractFile.value) return;
        readiness.value = null;
        readinessError.value = null;
        contractConfirmed.value = false;
        standardSaved.value = false;
        sent.value = null;
        const form = new FormData();
        form.append('file', contractFile.value, 'contract.docx');
        form.append('job', JSON.stringify({
            values: jobInputs(),
            sources: Object.fromEntries(Object.entries(jobValues.value).map(([id, v]) => [id, v.source])),
            wording: wordingChoices.value,
            confirmations: confirmations.value,
        }));
        try {
            readiness.value = await post(`/templates/${template.value.id}/ready`, form);
        } catch (e) {
            readinessError.value = e.message;
        }
    }

    /** Renee confirms this contract's value for a deviation; a later change to the value needs a new confirmation. */
    function confirmDeviation(id) {
        confirmations.value = { ...confirmations.value, [id]: jobValues.value[id]?.text ?? '' };
        checkReadiness();
    }

    /** Screen 6: Renee confirms the contract as compared; only then are her choices kept as the standard. */
    async function confirmContract() {
        const answer = await run('Confirming…', () => post(`/ready/${readiness.value.token}/confirm`, {}));
        if (!answer) return;
        contractConfirmed.value = true;
        await saveStandard();
    }

    /** Screen 6: the template keeps the wording chosen, the flags and the decisions, for the next contract. */
    async function saveStandard() {
        const saved = await run('Saving your standard…', () =>
            post(`/templates/${template.value.id}/standard`, { wording: wordingChoices.value, flags: counselFlags.value, decisions: confirmations.value }),
        );
        if (saved) {
            template.value = saved;
            standardSaved.value = true;
        }
    }

    /** The template changed on the server: its rows may have moved, so the choices and flags are the saved ones. */
    function takeTemplate(saved) {
        template.value = saved;
        wordingChoices.value = { ...saved.wording_choices };
        counselFlags.value = [...saved.counsel_flags];
    }

    /** Screen 6: the confirmed contract joins the template's contracts; with the latest date, it becomes the reference. */
    async function addToTemplate() {
        const saved = await run('Adding to the template…', () => post(`/ready/${readiness.value.token}/add-to-template`, {}));
        if (!saved) return;
        takeTemplate(saved);
        addedToTemplate.value = true;
    }

    async function undoAddToTemplate() {
        const document = template.value.documents.findIndex((d) => d.token === readiness.value.token);
        const saved = await run('Removing from the template…', () => request('DELETE', `/templates/${template.value.id}/files/${document}`));
        if (!saved) return;
        takeTemplate(saved);
        addedToTemplate.value = false;
    }

    /** Screen 1: takes out a contract added earlier, for example when the deal fell through. */
    async function removeAddedContract(document) {
        const saved = await run('Removing the contract…', () => request('DELETE', `/templates/${template.value.id}/files/${document}`));
        if (saved) useTemplate(saved);
    }

    /** The flagged clauses have been reviewed: the template stops listing them. */
    async function markReviewed() {
        const saved = await run('Saving…', () => post(`/templates/${template.value.id}/standard`, { flags: [] }));
        if (saved) {
            template.value = saved;
            counselFlags.value = [];
        }
    }

    async function loadReviewers() {
        const answer = await run(null, () => getJson('/reviewers'));
        if (answer) reviewers.value = answer.emails;
    }

    /** Registers an email once; returns the problem in plain words, or null. */
    async function addReviewer(email) {
        try {
            reviewers.value = (await post('/reviewers', { email })).emails;
            return null;
        } catch (e) {
            return e instanceof ApiError ? (e.errors?.email?.[0] ?? e.message) : e.message;
        }
    }

    async function removeReviewer(email) {
        const answer = await run(null, () => request('DELETE', '/reviewers', { email }));
        if (answer) reviewers.value = answer.emails;
    }

    async function sendForRevision(emails) {
        const answer = await run('Sending…', () =>
            post(`/ready/${readiness.value.token}/send`, { emails, flags: counselFlags.value, wording: wordingChoices.value }),
        );
        if (answer) sent.value = answer;
    }

    /** Screen 1: back to the saved wording choices (to reword, add or remove a clause), on screen 2. */
    function changeWording() {
        wordingReopened.value = true;
        next();
    }

    /** Another contract from the same template: back to This job with an empty form. */
    function startAnother() {
        index.value = STEPS.findIndex((s) => s.id === 'job');
        useTemplate(template.value);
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
        jobForm, jobFields, notes, notesRead, notesMessage, jobValues, jobChecks, touched,
        contractFile, fillProblems, focusField, confirmations, readiness, readinessError, reviewers, standardSaved, sent, contractConfirmed, addedToTemplate,
        skipped, problems, isFirst, isLast, canGoNext,
        next, back, goTo, goToStep, useTemplate,
        loadTemplates, pickTemplate, createTemplate, removeFile, renameTemplate, chooseAnotherTemplate, showCreate,
        chooseWording, useSuggestions, toggleCounsel,
        loadJobForm, readNotes, setValue, confirmValue, touch, checkValues, jobInputs, editField,
        checkReadiness, confirmDeviation, confirmContract, changeWording, saveStandard, addToTemplate, undoAddToTemplate, removeAddedContract, markReviewed, loadReviewers, addReviewer, removeReviewer, sendForRevision, startAnother,
    };
});
