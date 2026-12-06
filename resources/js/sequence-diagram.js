/**
 * Draws the Mermaid text the server generated from a sequence diagram's participants and messages.
 * The server owns the text; this only renders it.
 */
async function drawSequenceDiagrams() {
    const nodes = Array.from(document.querySelectorAll('pre.mermaid[data-sequence-diagram]'));

    if (nodes.length === 0) {
        return;
    }

    try {
        const mermaid = (await import('mermaid')).default;
        mermaid.initialize({ startOnLoad: false, securityLevel: 'strict', theme: 'base' });
        await mermaid.run({ nodes });
    } catch (error) {
        console.error(error);
    }
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', drawSequenceDiagrams);
} else {
    drawSequenceDiagrams();
}
