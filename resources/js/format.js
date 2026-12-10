// Display helpers. Dates arrive as Y-m-d and are shown the way the contracts write them ("May 11, 2026").

export function formatDate(ymd) {
    if (!ymd) return '';
    const [y, m, d] = ymd.slice(0, 10).split('-').map(Number);
    return new Date(Date.UTC(y, m - 1, d)).toLocaleDateString('en-US', { month: 'long', day: 'numeric', year: 'numeric', timeZone: 'UTC' });
}

export function formatSize(bytes) {
    return bytes < 1024 * 1024 ? `${Math.max(1, Math.round(bytes / 1024))} KB` : `${(bytes / 1024 / 1024).toFixed(1)} MB`;
}

export function plural(n, one, many = `${one}s`) {
    return `${n} ${n === 1 ? one : many}`;
}

/** A clause that differs between contracts, by name: "GOVERNING LAW" + "8.1 This…" → "Governing law · 8.1"; header and footer clauses are named by where they are. */
export function clauseTitle(d) {
    let name = { header: 'Page header', footer: 'Page footer' }[d.story] ?? 'Opening of the contract';
    if (d.heading) {
        const text = d.heading.replace(/^ARTICLE\s+\d+\.?\s*/i, '');
        name = text.charAt(0) + text.slice(1).toLowerCase();
    }
    const number = d.variants.map((v) => v.text?.match(/^(\d+(?:\.\d+)+)\s/)?.[1]).find(Boolean);
    return number ? `${name} · ${number}` : name;
}
