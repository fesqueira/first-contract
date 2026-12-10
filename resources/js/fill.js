// Applies the fill plan from Laravel (POST /templates/{id}/fill) to the reference contract open in SuperDoc.
// Every target is resolved on the untouched document first; then each paragraph is edited from its end
// backwards, so the offsets of the edits before stay valid. Each replacement names the text that must be
// there (expectedText): SuperDoc refuses it otherwise, and nothing is guessed. Whole clauses are added
// (copied as Word XML from the contract that has them, formatting included) or removed last: block ids
// do not change when paragraphs are added or removed, so the other targets stay valid.

const STRUCTURAL = ['clause_add', 'clause_remove'];

const storyOf = (edit) => (edit.part === 'word/document.xml' ? null : { kind: 'story', storyType: 'headerFooterPart', refId: edit.ref });

const selection = (blockId, start, end, story) => {
    const point = (offset) => ({ kind: 'text', blockId, offset, ...(story ? { story } : {}) });
    return { kind: 'selection', start: point(start), end: point(end), ...(story ? { story } : {}) };
};

/**
 * Where SuperDoc numbers a story's paragraphs from: its blocks carry hexadecimal ids in document order
 * (table cells included), so paragraph p of the story is block (first + p) when the story starts with a
 * paragraph. Null when the ids are not numbered that way: then only an unambiguous match is used.
 */
async function numbering(doc, story) {
    const list = await doc.blocks.list({ limit: 1, ...(story ? { in: story } : {}) });
    const first = list.blocks[0];
    return first && first.nodeType === 'paragraph' && /^[0-9a-f]{8}$/i.test(first.nodeId) ? parseInt(first.nodeId, 16) : null;
}

const blockOf = (first, paragraph) => (first + paragraph).toString(16).toUpperCase().padStart(8, '0');

/**
 * Finds the block of every edit: the matches of its expected text at its exact offsets. When there are
 * more matches than places (a project number at the start of a subcontract number), the paragraph's
 * position in the story decides.
 */
async function resolve(doc, edits) {
    const groups = new Map();
    for (const edit of edits) {
        const key = JSON.stringify([edit.part, edit.ref, edit.expected, edit.start, edit.end]);
        if (!groups.has(key)) groups.set(key, []);
        groups.get(key).push(edit);
    }

    const firsts = new Map();
    const resolved = [];
    const problems = [];
    for (const group of groups.values()) {
        const { expected, start, end, part } = group[0];
        const story = storyOf(group[0]);
        const found = await doc.query.match({ select: { type: 'text', pattern: expected, caseSensitive: true }, require: 'any', ...(story ? { in: story } : {}) });
        const blocks = found.items
            .filter((m) => m.matchKind === 'text' && m.target.start.blockId === m.target.end.blockId && m.target.start.offset === start && m.target.end.offset === end)
            .map((m) => m.target.start.blockId)
            .sort((a, b) => parseInt(a, 16) - parseInt(b, 16) || a.localeCompare(b));
        const ordered = [...group].sort((a, b) => a.paragraph - b.paragraph);

        let chosen = blocks.length === ordered.length ? blocks : null;
        if (!chosen) {
            if (!firsts.has(part)) firsts.set(part, await numbering(doc, story));
            const first = firsts.get(part);
            const wanted = first === null ? [] : ordered.map((e) => blocks.find((id) => id.toUpperCase() === blockOf(first, e.paragraph)));
            chosen = wanted.length && wanted.every(Boolean) ? wanted : null;
        }
        if (!chosen) {
            problems.push(`“${expected}” (${group[0].label}) is not where the template expects it in the contract.`);
            continue;
        }
        ordered.forEach((edit, i) => resolved.push({ ...edit, story, blockId: chosen[i] }));
    }

    return { resolved, problems };
}

/**
 * @returns {Promise<{placed: object[], problems: string[]}>} placed: each edit with its final range
 *          ({blockId, story, from, to}) in the filled document, for highlighting and click-to-field
 */
export async function applyFill(doc, edits) {
    const { resolved, problems } = await resolve(doc, edits.filter((e) => !STRUCTURAL.includes(e.kind)));
    const structural = await resolveStructural(doc, edits.filter((e) => STRUCTURAL.includes(e.kind)));
    problems.push(...structural.problems);
    if (problems.length) return { placed: [], removed: [], problems };

    const byBlock = new Map();
    for (const edit of resolved) {
        const key = JSON.stringify([edit.story, edit.blockId]);
        if (!byBlock.has(key)) byBlock.set(key, []);
        byBlock.get(key).push(edit);
    }

    const placed = [];
    for (const blockEdits of byBlock.values()) {
        for (const edit of [...blockEdits].sort((a, b) => b.start - a.start)) {
            // The same value as in the reference contract (the same project): nothing to write, still highlighted.
            if (edit.text === edit.expected) continue;
            const receipt = await doc.replace(
                { target: selection(edit.blockId, edit.start, edit.end, edit.story), text: edit.text, expectedText: edit.expected, ...(edit.story ? { in: edit.story } : {}) },
                { changeMode: 'direct' },
            );
            if (!receipt?.success) {
                problems.push(`“${edit.expected}” (${edit.label}) could not be replaced: ${(receipt?.failure?.message ?? 'unknown reason').replace(/\.+$/, '')}.`);
            }
        }
        // Final ranges, front to back: each earlier edit shifts the ones after it by its change in length.
        let shift = 0;
        for (const edit of [...blockEdits].sort((a, b) => a.start - b.start)) {
            placed.push({ ...edit, from: edit.start + shift, to: edit.start + shift + edit.text.length });
            shift += edit.text.length - (edit.end - edit.start);
        }
    }

    const removed = [];
    const lastAfter = new Map();
    for (const edit of structural.resolved) {
        if (edit.kind === 'clause_add') {
            // Several clauses after the same paragraph keep their order: each goes after the one added before it.
            const target = edit.placement === 'after' ? (lastAfter.get(edit.blockId) ?? edit.blockId) : edit.blockId;
            const receipt = await doc.insert(
                { type: 'ooxml', value: edit.ooxml, namespaces: edit.namespaces, target: { kind: 'block', nodeType: 'paragraph', nodeId: target }, placement: edit.placement },
                { changeMode: 'direct' },
            );
            const added = receipt?.effects?.insertedText?.[0]?.target?.blockId;
            if (!receipt?.success || !added) {
                problems.push(`The clause “${short(edit.text)}” could not be added: ${(receipt?.failure?.message ?? 'unknown reason').replace(/\.+$/, '')}.`);
                continue;
            }
            if (edit.placement === 'after') lastAfter.set(edit.blockId, added);
            placed.push({ ...edit, blockId: added, story: null, from: 0, to: edit.text.length });
        }
    }
    for (const edit of structural.resolved) {
        if (edit.kind === 'clause_remove') {
            const receipt = await doc.blocks.delete({ target: { kind: 'block', nodeType: 'paragraph', nodeId: edit.blockId } }, { changeMode: 'direct' });
            if (receipt?.success) removed.push(edit);
            else problems.push(`The clause “${short(edit.expected)}” could not be removed: ${(receipt?.failure?.message ?? 'unknown reason').replace(/\.+$/, '')}.`);
        }
    }

    return { placed, removed, problems };
}

const short = (text) => (text.length > 60 ? `${text.slice(0, 60)}…` : text);

/**
 * The block of each clause to add after (or before) and each clause to remove, by its position in the
 * body, checked against the text that must be there now: the clause itself, or the paragraph it follows.
 */
async function resolveStructural(doc, edits) {
    if (!edits.length) return { resolved: [], problems: [] };
    const first = await numbering(doc, null);
    const blocks = (await doc.blocks.list({ limit: 10000, includeText: true })).blocks;
    const resolved = [];
    const problems = [];
    for (const edit of edits) {
        const id = first === null ? null : blockOf(first, edit.paragraph);
        const block = id && blocks.find((b) => b.nodeId.toUpperCase() === id);
        if (!block || (block.text ?? '') !== edit.expected) {
            problems.push(
                edit.kind === 'clause_add'
                    ? `The place for the clause “${short(edit.text)}” could not be found in the contract.`
                    : `The clause “${short(edit.expected)}” to remove is not where the template expects it.`,
            );
            continue;
        }
        resolved.push({ ...edit, blockId: block.nodeId });
    }
    return { resolved, problems };
}

/** Highlights (or, with color null, clears) the filled ranges. Formatting only: the text is not touched. */
export async function highlight(doc, placed, color) {
    for (const p of placed) {
        await doc.format.apply({ target: selection(p.blockId, p.from, p.to, p.story), inline: { highlight: color }, ...(p.story ? { in: p.story } : {}) });
    }
}

/**
 * The filled place under a click on SuperDoc's painted page, if any. Each painted text run carries
 * data-pm-start (the run's first character offset in its paragraph, plus one) and sits inside a paragraph
 * whose data-block-id is the same hexadecimal id the fill used; header and footer paragraphs also carry
 * their story ("header:rId8", "footer:rId10"). The caret under the pointer narrows it to one character.
 */
export function placeAtClick(placed, event) {
    const run = event.target?.closest?.('.superdoc-text-run');
    const paragraph = run?.closest('[data-block-id]');
    if (!run || !paragraph || run.dataset.pmStart === undefined) return null;

    const runStart = Number(run.dataset.pmStart) - 1;
    const caret = document.caretRangeFromPoint?.(event.clientX, event.clientY);
    const offset = caret && run.contains(caret.startContainer) ? runStart + caret.startOffset : runStart;
    const [kind, refId] = (paragraph.dataset.layoutStory ?? 'body').split(':');
    const blockId = paragraph.dataset.blockId.toLowerCase();

    return (
        placed.find(
            (p) =>
                p.blockId.toLowerCase() === blockId &&
                (kind === 'body' ? !p.story : p.story?.refId === refId) &&
                offset >= p.from &&
                offset <= p.to,
        ) ?? null
    );
}
