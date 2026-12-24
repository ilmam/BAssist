/**
 * Render server-provided Mermaid blocks on the standalone project export page.
 * Source is base64 in data-mermaid (avoids HTML entity corruption in script/pre tags).
 */
function decodeMermaidSource(b64) {
    if (!b64) {
        return '';
    }

    try {
        const binary = atob(b64);
        const bytes = Uint8Array.from(binary, (char) => char.charCodeAt(0));
        return new TextDecoder().decode(bytes).trim();
    } catch (error) {
        console.error(error);
        return '';
    }
}

function viewBoxSize(svg) {
    const box = svg.viewBox?.baseVal;
    if (box && box.width > 0 && box.height > 0) {
        return { width: box.width, height: box.height };
    }

    const attrWidth = Number.parseFloat(svg.getAttribute('width') || '');
    const attrHeight = Number.parseFloat(svg.getAttribute('height') || '');
    if (attrWidth > 0 && attrHeight > 0) {
        return { width: attrWidth, height: attrHeight };
    }

    return null;
}

/**
 * Mermaid sizes a journey before our wider task boxes and long title are laid out, so its viewBox
 * can stop short: the title is cut off and the last box loses its right edge. Size it from what
 * was really drawn, with a margin.
 */
function fitJourneyViewBox(svg) {
    if (svg.getAttribute('aria-roledescription') !== 'journey' || svg.hasAttribute('data-fitted')) {
        return;
    }

    try {
        const bbox = svg.getBBox();
        if (bbox.width > 0 && bbox.height > 0) {
            const margin = 24;
            svg.setAttribute(
                'viewBox',
                `${bbox.x - margin} ${bbox.y - margin} ${bbox.width + margin * 2} ${bbox.height + margin * 2}`
            );
            svg.setAttribute('data-fitted', '');
        }
    } catch (error) {
        console.error(error);
    }
}

function ensureViewBox(svg) {
    if (svg.getAttribute('viewBox')) {
        return viewBoxSize(svg);
    }

    try {
        const bbox = svg.getBBox();
        if (bbox.width > 0 && bbox.height > 0) {
            svg.setAttribute('viewBox', `${bbox.x} ${bbox.y} ${bbox.width} ${bbox.height}`);
            return { width: bbox.width, height: bbox.height };
        }
    } catch (error) {
        console.error(error);
    }

    return viewBoxSize(svg);
}

function mmToPx(mm) {
    return Math.round((mm / 25.4) * 96);
}

/**
 * Size pack diagrams to the graph. Compact (taller than wide) figures stay
 * figure-sized instead of filling the page; wide graphs still use the column.
 */
function fitExportSvg(svg, forPrint = false) {
    fitJourneyViewBox(svg);
    const size = ensureViewBox(svg);
    const host = svg.closest('.diagram');
    svg.removeAttribute('width');
    svg.removeAttribute('height');
    svg.setAttribute('preserveAspectRatio', 'xMidYMin meet');
    svg.style.display = 'block';
    svg.style.marginInline = 'auto';
    svg.style.setProperty('max-width', '100%', 'important');

    // Sequence diagrams are full of small text: they always stretch to the width of the container.
    const isSequence = svg.getAttribute('aria-roledescription') === 'sequence';
    const compact = Boolean(!isSequence && size && size.height / size.width >= 1.15);
    host?.classList.toggle('diagram--compact', compact);
    host?.closest('.artifact')?.classList.toggle('artifact--compact-diagram', compact);
    svg.toggleAttribute('data-compact', compact);

    if (size && isSequence) {
        svg.style.aspectRatio = `${size.width} / ${size.height}`;
        svg.style.setProperty('width', '100%', 'important');
        svg.style.setProperty('height', 'auto', 'important');
    } else if (size) {
        svg.style.aspectRatio = `${size.width} / ${size.height}`;
        const columnWidth = host?.clientWidth || 800;
        const maxWidth = compact
            ? Math.min(columnWidth, forPrint ? mmToPx(88) : 320)
            : columnWidth;
        const maxHeight = forPrint
            ? (compact ? mmToPx(140) : mmToPx(230))
            : (compact ? 520 : Number.POSITIVE_INFINITY);
        const scale = Math.min(1, maxWidth / size.width, maxHeight / size.height);
        svg.style.setProperty('width', `${Math.floor(size.width * scale)}px`, 'important');
        svg.style.setProperty('height', `${Math.floor(size.height * scale)}px`, 'important');
    } else {
        svg.style.setProperty('width', 'auto', 'important');
        svg.style.setProperty('height', 'auto', 'important');
    }

    if (forPrint && isSequence) {
        // Full width wins over fitting on one page; a tall diagram runs on to the next page.
        svg.style.setProperty('max-height', 'none', 'important');
        return;
    }

    if (forPrint) {
        svg.style.setProperty('max-height', compact ? '140mm' : '230mm', 'important');
        return;
    }

    svg.style.maxHeight = '';
}

function exportDiagramSvgs() {
    return Array.from(document.querySelectorAll('[data-export-diagram] svg'));
}

function applyScreenFit() {
    exportDiagramSvgs().forEach((svg) => fitExportSvg(svg, false));
}

function applyPrintFit() {
    exportDiagramSvgs().forEach((svg) => fitExportSvg(svg, true));
}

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

async function renderExportDiagrams() {
    allowJourneyTextToWrap();

    const diagrams = Array.from(document.querySelectorAll('[data-export-diagram]'));
    if (diagrams.length === 0) {
        return;
    }

    try {
        const mermaid = (await import('mermaid')).default;
        mermaid.initialize({
            startOnLoad: false,
            securityLevel: 'strict',
            theme: 'base',
            fontFamily: 'system-ui, sans-serif',
            flowchart: {
                useMaxWidth: true,
                htmlLabels: true,
            },
            state: {
                useMaxWidth: true,
            },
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
            class: {
                useMaxWidth: true,
            },
            er: {
                useMaxWidth: true,
            },
            themeVariables: {
                primaryColor: '#f5f3ff',
                primaryTextColor: '#111827',
                primaryBorderColor: '#111827',
                lineColor: '#111827',
                secondaryColor: '#ffffff',
                tertiaryColor: '#ffffff',
                fontSize: '16px',
                // Sequence alt / opt / loop frames: clear coloured label tab and border.
                labelBoxBkgColor: '#ede9fe',
                labelBoxBorderColor: '#6d28d9',
                labelTextColor: '#3b0764',
                loopTextColor: '#3b0764',
            },
            themeCSS: '.loopLine { stroke: #6d28d9 !important; stroke-width: 2.5px !important; stroke-dasharray: 6,4 !important; }',
        });

        for (const host of diagrams) {
            const text = decodeMermaidSource(host.getAttribute('data-mermaid') ?? '');
            if (text === '') {
                continue;
            }

            const node = document.createElement('pre');
            node.className = 'mermaid bassist-mermaid';
            node.textContent = text;
            host.replaceChildren(node);

            try {
                await mermaid.run({ nodes: [node] });
                const svg = node.querySelector('svg');
                if (svg) {
                    fitExportSvg(svg, false);
                }
            } catch (error) {
                // Never print the Mermaid source in an export; say the diagram could not be drawn.
                node.textContent = 'Unable to render diagram.';
                console.error(error);
            }
        }
    } catch (error) {
        diagrams.forEach((host) => {
            host.textContent = 'Unable to render diagram.';
        });
        console.error(error);
    }
}

document.addEventListener('DOMContentLoaded', () => {
    const printBtn = document.querySelector('[data-print-pack]');
    const diagramsReady = renderExportDiagrams();

    if (printBtn) {
        printBtn.addEventListener('click', async (event) => {
            event.preventDefault();
            printBtn.disabled = true;
            try {
                await diagramsReady;
                applyPrintFit();
                window.print();
            } finally {
                printBtn.disabled = false;
            }
        });
    }

    window.addEventListener('beforeprint', applyPrintFit);
    window.addEventListener('afterprint', applyScreenFit);
});
