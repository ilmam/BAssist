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

        // Mermaid caps the drawing at its natural width; fill the container instead.
        nodes.forEach((node) => {
            const svg = node.querySelector('svg');
            if (svg) {
                svg.style.width = '100%';
                svg.style.maxWidth = '100%';
                svg.style.height = 'auto';
            }
        });
    } catch (error) {
        console.error(error);
    }
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', drawSequenceDiagrams);
} else {
    drawSequenceDiagrams();
}
