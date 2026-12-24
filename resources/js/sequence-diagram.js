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
        mermaid.initialize({
            startOnLoad: false,
            securityLevel: 'strict',
            theme: 'base',
            themeVariables: {
                // alt / opt / loop frames: a clear coloured label tab and border.
                labelBoxBkgColor: '#ede9fe',
                labelBoxBorderColor: '#6d28d9',
                labelTextColor: '#3b0764',
                loopTextColor: '#3b0764',
            },
            // The frame lines (alt / opt / loop / par) are thin and dashed by default.
            themeCSS: '.loopLine { stroke: #6d28d9 !important; stroke-width: 2.5px !important; stroke-dasharray: 6,4 !important; }',
        });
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
