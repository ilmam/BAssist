import '../css/code-editor.css';

const READY_ATTR = 'data-code-ready';
const TAGS_READY_ATTR = 'data-tags-ready';

function parseTagTokens(raw) {
    const found = String(raw || '').match(/@[^\s@]+/g);
    if (!found) {
        return [];
    }

    return [...new Set(found.filter((token) => token.length > 1))];
}

function renderTagChips(container, raw) {
    const tags = parseTagTokens(raw);
    container.replaceChildren();

    if (tags.length === 0) {
        container.hidden = true;
        return;
    }

    container.hidden = false;
    tags.forEach((tag) => {
        const chip = document.createElement('span');
        chip.className = 'gherkin-tag-chip';
        chip.textContent = tag;
        container.appendChild(chip);
    });
}

function ensureHint(parent, className, text) {
    let hint = parent.querySelector(`.${className}`);
    if (!(hint instanceof HTMLElement)) {
        hint = document.createElement('p');
        hint.className = className;
        parent.appendChild(hint);
    }
    hint.textContent = text;
    return hint;
}

function bindTagsInput(input) {
    if (!(input instanceof HTMLInputElement) || input.hasAttribute(TAGS_READY_ATTR)) {
        return;
    }

    input.setAttribute(TAGS_READY_ATTR, '1');

    if (!input.placeholder) {
        input.placeholder = '@edge-case @smoke @priority:high';
    }

    const wrap = document.createElement('div');
    wrap.className = 'gherkin-tags-field';

    const parent = input.parentElement;
    if (!parent) {
        return;
    }

    parent.insertBefore(wrap, input);
    wrap.appendChild(input);

    const preview = document.createElement('div');
    preview.className = 'gherkin-tags-preview';
    preview.setAttribute('data-tags-preview', 'true');
    wrap.appendChild(preview);

    // Prefer server-rendered field help when present; otherwise add a short hint.
    if (! parent.querySelector('.field-help')) {
        ensureHint(
            wrap,
            'gherkin-tags-hint',
            'Type whitespace-separated @tags (e.g. @edge-case @smoke). Chips preview below.'
        );
    }

    const sync = () => renderTagChips(preview, input.value);
    input.addEventListener('input', sync);
    input.addEventListener('change', sync);
    sync();
}

function initTagsInputs(scope = document) {
    scope.querySelectorAll?.('input[name="tags"]:not([type="hidden"])').forEach((input) => {
        bindTagsInput(input);
    });

    scope.querySelectorAll?.('[data-tags-display]').forEach((node) => {
        if (!(node instanceof HTMLElement)) {
            return;
        }
        renderTagChips(node, node.getAttribute('data-tags-display') || node.textContent || '');
    });
}

async function copyTextToClipboard(text, button) {
    try {
        await navigator.clipboard.writeText(text);
        if (button instanceof HTMLElement) {
            const original = button.textContent;
            button.textContent = 'Copied';
            window.setTimeout(() => {
                button.textContent = original || 'Copy';
            }, 1500);
        }
        return true;
    } catch {
        if (button instanceof HTMLElement) {
            button.textContent = 'Copy failed';
        }
        return false;
    }
}

/**
 * Read text from a CodeMirror-backed code document (or nested host).
 */
export function getCodeEditorText(host) {
    if (!host) {
        return '';
    }

    const editorRoot = host.matches?.('[data-code-editor]')
        ? host
        : host.querySelector?.('[data-code-editor]');
    const view = editorRoot?._codeEditorView;
    if (view) {
        return view.state.doc.toString();
    }

    const textarea = editorRoot?.querySelector?.('[data-code-input]')
        ?? (host instanceof HTMLTextAreaElement && host.hasAttribute('data-code-input')
            ? host
            : host.querySelector?.('[data-code-input]'));

    if (textarea instanceof HTMLTextAreaElement) {
        return textarea.value ?? '';
    }

    return host.textContent ?? '';
}

/**
 * Update a CodeMirror-backed code document (or nested host) with new text.
 * Used by diagram previews that refresh Mermaid source on each render.
 */
export function setCodeEditorText(host, text) {
    if (!host) {
        return;
    }

    const value = text ?? '';
    const editorRoot = host.matches?.('[data-code-editor]')
        ? host
        : host.querySelector?.('[data-code-editor]');
    const textarea = editorRoot?.querySelector?.('[data-code-input]')
        ?? (host instanceof HTMLTextAreaElement && host.hasAttribute('data-code-input')
            ? host
            : host.querySelector?.('[data-code-input]'));

    if (textarea instanceof HTMLTextAreaElement) {
        textarea.value = value;
    }

    const view = editorRoot?._codeEditorView;
    if (view) {
        const current = view.state.doc.toString();
        if (current !== value) {
            view.dispatch({
                changes: { from: 0, to: view.state.doc.length, insert: value },
            });
        }
        return;
    }

    if (editorRoot && !editorRoot.hasAttribute(READY_ATTR)) {
        initCodeEditors(editorRoot.parentElement instanceof HTMLElement
            ? editorRoot.parentElement
            : document);
        return;
    }

    if (!editorRoot) {
        host.textContent = value;
    }
}

let editorCore = null;

function loadEditorCore() {
    editorCore ??= import('./code-editor-core.js').catch((error) => {
        editorCore = null;
        throw error;
    });

    return editorCore;
}

function initCodeEditors(scope = document) {
    const roots = [...(scope.querySelectorAll?.(`[data-code-editor]:not([${READY_ATTR}])`) ?? [])];
    if (roots.length === 0) {
        return;
    }

    loadEditorCore()
        .then(({ bindCodeEditor }) => {
            roots.forEach((root) => bindCodeEditor(root, copyTextToClipboard));
        })
        .catch((error) => {
            console.error('Code editor failed to load', error);
            // Keep the content readable and editable as a plain textarea.
            roots.forEach((root) => {
                root.querySelector('[data-code-input]')?.classList.remove('code-editor__input');
            });
        });
}

/** Re-measure CodeMirror after a hidden/collapsed host becomes visible. */
export function refreshCodeEditors(host = document) {
    const roots = host instanceof HTMLElement && host.matches?.('[data-code-editor]')
        ? [host]
        : [...(host?.querySelectorAll?.('[data-code-editor]') ?? [])];

    roots.forEach((root) => {
        root._codeEditorView?.requestMeasure?.();
    });
}

function bindMermaidSourceReveal(scope = document) {
    scope.querySelectorAll?.('details:has([data-mermaid-source])').forEach((details) => {
        if (!(details instanceof HTMLDetailsElement) || details.dataset.codeRevealBound === '1') {
            return;
        }
        details.dataset.codeRevealBound = '1';
        details.addEventListener('toggle', () => {
            if (details.open) {
                refreshCodeEditors(details);
            }
        });
    });
}

function readClipboardSourceText(source) {
    if (source instanceof HTMLTextAreaElement || source instanceof HTMLInputElement) {
        return source.value;
    }

    if (source instanceof HTMLScriptElement) {
        const raw = source.textContent ?? '';
        if (source.type === 'application/json') {
            try {
                const parsed = JSON.parse(raw);
                return typeof parsed === 'string' ? parsed : raw;
            } catch {
                return raw;
            }
        }

        return raw;
    }

    return source?.textContent ?? '';
}

function initClipboardButtons(scope = document) {
    scope.querySelectorAll?.('[data-clipboard-from]:not([data-clipboard-ready])').forEach((button) => {
        if (!(button instanceof HTMLElement)) {
            return;
        }

        button.setAttribute('data-clipboard-ready', '1');
        button.addEventListener('click', async () => {
            const selector = button.getAttribute('data-clipboard-from');
            if (!selector) {
                return;
            }

            const source = document.querySelector(selector);
            await copyTextToClipboard(readClipboardSourceText(source), button);
        });
    });
}

function initFeatureRawDialogs(scope = document) {
    const root = scope instanceof Element ? scope : document;

    root.querySelectorAll?.('[data-feature-raw-open]').forEach((button) => {
        if (!(button instanceof HTMLElement) || button.dataset.rawBound === '1') {
            return;
        }

        button.dataset.rawBound = '1';
        button.addEventListener('click', () => {
            const id = button.getAttribute('data-feature-raw-open');
            const dialog = id ? document.getElementById(id) : null;
            if (!(dialog instanceof HTMLDialogElement)) {
                return;
            }

            dialog.showModal();
            document.dispatchEvent(new CustomEvent('bassist:modal-loaded', {
                detail: { container: dialog },
            }));
        });
    });

    root.querySelectorAll?.('[data-feature-raw-close]').forEach((button) => {
        if (!(button instanceof HTMLElement) || button.dataset.rawBound === '1') {
            return;
        }

        button.dataset.rawBound = '1';
        button.addEventListener('click', () => {
            const dialog = button.closest('dialog');
            if (dialog instanceof HTMLDialogElement) {
                dialog.close();
            }
        });
    });
}

function initAll(scope = document) {
    initCodeEditors(scope);
    initTagsInputs(scope);
    initClipboardButtons(scope);
    initFeatureRawDialogs(scope);
    bindMermaidSourceReveal(scope);
}

document.addEventListener('DOMContentLoaded', () => {
    initAll(document);
});

document.addEventListener('bassist:modal-loaded', (event) => {
    const container = event?.detail?.container;
    initAll(container instanceof HTMLElement ? container : document);
});

window.bassistCodeEditor = {
    init: initAll,
    getText: getCodeEditorText,
    setText: setCodeEditorText,
    refresh: refreshCodeEditors,
};
