/**
 * Draws the Mermaid text the server derived from a journey's steps and the screens' clicks
 * (docs/screen-flow.md). The server owns the text; this only renders it.
 */
/** Mermaid keeps journey task labels on one line (white-space: pre); let them wrap inside their box. */
function allowJourneyTextToWrap() {
    if (document.getElementById('journey-wrap-style')) {
        return;
    }

    const style = document.createElement('style');
    style.id = 'journey-wrap-style';
    style.textContent =
        'svg[aria-roledescription="journey"] foreignObject .label{white-space:normal !important;line-height:1.25;padding:0 6px;box-sizing:border-box}';
    document.head.appendChild(style);
}

async function drawJourneyDiagrams() {
    allowJourneyTextToWrap();

    const nodes = Array.from(document.querySelectorAll('pre.mermaid[data-journey-diagram]'));

    if (nodes.length === 0) {
        return;
    }

    try {
        const mermaid = (await import('mermaid')).default;
        mermaid.initialize({
            startOnLoad: false,
            securityLevel: 'strict',
            theme: 'base',
            journey: {
                // Task text wraps inside its box (an HTML label) instead of being cut off; boxes are wider and taller for it.
                textPlacement: 'fo',
                width: 190,
                height: 76,
                taskMargin: 18,
                // A section box over several tasks is sized with this margin between them; keep it equal to taskMargin or sections overlap.
                diagramMarginX: 18,
                // No legend column on the left: the chart uses the full width (the actor is shown under it).
                leftMargin: 20,
            },
            themeVariables: {
                primaryColor: '#f5f3ff',
                primaryTextColor: '#111827',
                primaryBorderColor: '#111827',
                lineColor: '#111827',
                secondaryColor: '#ffffff',
                tertiaryColor: '#ffffff',
            },
        });
        await mermaid.run({ nodes });
    } catch (error) {
        console.error(error);
    }
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', drawJourneyDiagrams);
} else {
    drawJourneyDiagrams();
}
