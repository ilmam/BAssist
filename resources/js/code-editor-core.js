import { minimalSetup } from 'codemirror';
import { EditorView, keymap, highlightActiveLine } from '@codemirror/view';
import { EditorState } from '@codemirror/state';
import { defaultKeymap, history, historyKeymap } from '@codemirror/commands';
import {
    HighlightStyle,
    LanguageSupport,
    StreamLanguage,
    syntaxHighlighting,
} from '@codemirror/language';
import { tags as t } from '@lezer/highlight';
import { markdown } from '@codemirror/lang-markdown';
import { javascript, json } from '@codemirror/legacy-modes/mode/javascript';
import { standardSQL } from '@codemirror/legacy-modes/mode/sql';
import { yaml } from '@codemirror/legacy-modes/mode/yaml';
import { gherkinFragment } from './gherkin-mode.js';
import { mermaidFragment } from './mermaid-mode.js';

// CodeMirror itself. code-editor.js imports this only when a page or modal has an editor.

const READY_ATTR = 'data-code-ready';

/**
 * Explicit token colors so Metronic / theme inheritance cannot wash out
 * StreamLanguage highlighting. Not a fallback — must win over default styles.
 * The colors are CSS variables (--code-*, code-editor.css) so dark mode can use a lighter palette.
 */
const codeHighlightStyle = HighlightStyle.define([
    { tag: t.keyword, color: 'var(--code-keyword)', fontWeight: '700' },
    { tag: t.tagName, color: 'var(--code-tag)', fontWeight: '700' },
    { tag: t.comment, color: 'var(--code-comment)', fontStyle: 'italic' },
    { tag: t.string, color: 'var(--code-string)' },
    { tag: t.heading, color: 'var(--code-property)', fontWeight: '600' },
    { tag: t.variableName, color: 'var(--code-variable)' },
    { tag: t.bracket, color: 'var(--code-punct)' },
    { tag: t.meta, color: 'var(--code-tag)', fontWeight: '600' },
    { tag: t.atom, color: 'var(--code-atom)' },
    { tag: t.propertyName, color: 'var(--code-property)' },
    { tag: t.typeName, color: 'var(--code-keyword)' },
    { tag: t.number, color: 'var(--code-string)' },
    { tag: t.bool, color: 'var(--code-atom)' },
    { tag: t.null, color: 'var(--code-atom)' },
    { tag: t.operator, color: 'var(--code-punct)' },
]);

/**
 * Map language ids (from data-language) to CodeMirror extensions.
 * Unknown / plaintext → no highlighter (still a real editor).
 */
const LANGUAGE_EXTENSIONS = {
    gherkin: () => new LanguageSupport(StreamLanguage.define(gherkinFragment)),
    mermaid: () => new LanguageSupport(StreamLanguage.define(mermaidFragment)),
    javascript: () => new LanguageSupport(StreamLanguage.define(javascript)),
    js: () => new LanguageSupport(StreamLanguage.define(javascript)),
    typescript: () => new LanguageSupport(StreamLanguage.define(javascript)),
    ts: () => new LanguageSupport(StreamLanguage.define(javascript)),
    json: () => new LanguageSupport(StreamLanguage.define(json)),
    sql: () => new LanguageSupport(StreamLanguage.define(standardSQL)),
    yaml: () => new LanguageSupport(StreamLanguage.define(yaml)),
    yml: () => new LanguageSupport(StreamLanguage.define(yaml)),
    markdown: () => markdown(),
    md: () => markdown(),
};

const editorTheme = EditorView.theme({
    '&': {
        fontSize: '0.875rem',
        backgroundColor: 'transparent',
        minHeight: '220px',
    },
    '.cm-scroller': {
        fontFamily: "ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, 'Liberation Mono', 'Courier New', monospace",
        lineHeight: '1.55',
        overflow: 'auto',
        backgroundColor: 'transparent',
    },
    '.cm-content': {
        padding: '0.75rem 0.85rem',
        caretColor: 'var(--foreground, #111827)',
        minHeight: '200px',
        color: 'var(--foreground, #111827)',
    },
    '.cm-activeLine': {
        backgroundColor: 'color-mix(in srgb, var(--muted, #f3f4f6) 55%, transparent)',
    },
    '&.cm-focused': {
        outline: '2px solid color-mix(in srgb, var(--primary, #3b82f6) 35%, transparent)',
        outlineOffset: '1px',
    },
});

const readonlyTheme = EditorView.theme({
    '&': {
        minHeight: '120px',
    },
    '.cm-content': {
        minHeight: '100px',
        caretColor: 'transparent',
    },
    '.cm-activeLine, .cm-activeLineGutter': {
        backgroundColor: 'transparent',
    },
});

function languageExtension(language) {
    const key = String(language || 'plaintext').trim().toLowerCase();
    const factory = LANGUAGE_EXTENSIONS[key];

    return factory ? factory() : [];
}

function bindCopyButton(root, view, copyText) {
    const button = root.querySelector('[data-code-copy]');
    if (!(button instanceof HTMLElement)) {
        return;
    }

    button.addEventListener('click', async () => {
        await copyText(view.state.doc.toString(), button);
    });
}

export function bindCodeEditor(root, copyText) {
    if (!(root instanceof HTMLElement) || root.hasAttribute(READY_ATTR)) {
        return;
    }

    const textarea = root.querySelector('[data-code-input]');
    const mount = root.querySelector('[data-code-mount]');
    if (!(textarea instanceof HTMLTextAreaElement) || !(mount instanceof HTMLElement)) {
        return;
    }

    root.setAttribute(READY_ATTR, '1');

    const language = root.getAttribute('data-language')
        || mount.getAttribute('data-language')
        || 'plaintext';
    const readonly = root.hasAttribute('data-readonly')
        || root.getAttribute('data-readonly') === 'true'
        || textarea.readOnly
        || textarea.disabled;

    const sync = (view) => {
        textarea.value = view.state.doc.toString();
        textarea.dispatchEvent(new Event('input', { bubbles: true }));
        textarea.dispatchEvent(new Event('change', { bubbles: true }));
    };

    const extensions = [
        minimalSetup,
        history(),
        highlightActiveLine(),
        keymap.of([...defaultKeymap, ...historyKeymap]),
        languageExtension(language),
        // Must not be fallback — otherwise default muted colors win.
        syntaxHighlighting(codeHighlightStyle),
        editorTheme,
        EditorView.updateListener.of((update) => {
            if (update.docChanged && !readonly) {
                sync(update.view);
            }
        }),
        EditorView.editable.of(!readonly),
    ];

    if (readonly) {
        extensions.push(readonlyTheme);
        root.classList.add('code-editor--readonly');
    }

    const view = new EditorView({
        state: EditorState.create({
            doc: textarea.value ?? '',
            extensions,
        }),
        parent: mount,
    });

    root._codeEditorView = view;
    bindCopyButton(root, view, copyText);

    const form = textarea.closest('form');
    const onSubmit = () => {
        if (!readonly) {
            sync(view);
        }
    };
    form?.addEventListener('submit', onSubmit);

    root._codeEditorDestroy = () => {
        form?.removeEventListener('submit', onSubmit);
        view.destroy();
        root.removeAttribute(READY_ATTR);
        delete root._codeEditorView;
        delete root._codeEditorDestroy;
    };
}
