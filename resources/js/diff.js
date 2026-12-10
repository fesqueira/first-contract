// Word-level differences between two versions of a clause, to show Renee what changed.

const tokens = (text) => text.split(/(\s+)/).filter((t) => t !== '');

/**
 * Splits `text` into parts, marking the words that are not in `other` (longest common subsequence of words).
 * @returns {{text: string, changed: boolean}[]}
 */
export function wordDiff(text, other) {
    const a = tokens(text);
    if (other === null || other === undefined) return [{ text, changed: false }];
    const b = tokens(other);
    const words = (list) => list.map((t, i) => [t, i]).filter(([t]) => !/^\s+$/.test(t));
    const wa = words(a);
    const wb = words(b);

    // lengths[i][j]: common words between wa[i..] and wb[j..]
    const lengths = Array.from({ length: wa.length + 1 }, () => new Array(wb.length + 1).fill(0));
    for (let i = wa.length - 1; i >= 0; i--) {
        for (let j = wb.length - 1; j >= 0; j--) {
            lengths[i][j] = wa[i][0] === wb[j][0] ? lengths[i + 1][j + 1] + 1 : Math.max(lengths[i + 1][j], lengths[i][j + 1]);
        }
    }

    const kept = new Set();
    for (let i = 0, j = 0; i < wa.length && j < wb.length; ) {
        if (wa[i][0] === wb[j][0]) {
            kept.add(wa[i][1]);
            i++;
            j++;
        } else if (lengths[i + 1][j] >= lengths[i][j + 1]) i++;
        else j++;
    }

    // Join neighbouring tokens with the same state, so a changed phrase is one highlighted stretch.
    const parts = [];
    a.forEach((token, index) => {
        const space = /^\s+$/.test(token);
        const changed = !space && !kept.has(index);
        const last = parts[parts.length - 1];
        if (last && (last.changed === changed || (space && last.changed))) last.text += token;
        else parts.push({ text: token, changed });
    });
    // A trailing space inside a highlighted stretch is moved out of it.
    return parts.flatMap((p) => {
        const m = p.changed && p.text.match(/^(.*?)(\s+)$/s);
        return m ? [{ text: m[1], changed: true }, { text: m[2], changed: false }] : [p];
    });
}
