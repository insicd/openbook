import { Fragment, Schema, Slice } from 'prosemirror-model';
import { EditorState, Selection } from 'prosemirror-state';
import { EditorView } from 'prosemirror-view';
import { baseKeymap, toggleMark } from 'prosemirror-commands';
import { keymap } from 'prosemirror-keymap';
import { history, undo, redo } from 'prosemirror-history';
import { schema as common, MarkdownParser, MarkdownSerializer, defaultMarkdownParser, defaultMarkdownSerializer } from 'prosemirror-markdown';
import MarkdownIt from 'markdown-it';

// Media belong to the attachment picker. Never request remote images from a draft.
const schema = new Schema({
    nodes: common.spec.nodes.remove('image').update('heading', { ...common.spec.nodes.get('heading'), content: 'text*' }),
    marks: common.spec.marks.addToEnd('strike', { toDOM: () => ['s', 0] }),
});
const { image, ...tokens } = defaultMarkdownParser.tokens;
const parser = new MarkdownParser(schema, MarkdownIt('commonmark', { html: false }).enable('strikethrough'), {
    ...tokens,
    s: { mark: 'strike' },
    softbreak: { node: 'hard_break' },
});
const serializer = new MarkdownSerializer({
    ...defaultMarkdownSerializer.nodes,
    hard_break: state => state.write('\n'),
}, {
    ...defaultMarkdownSerializer.marks,
    strike: { open: '~~', close: '~~', mixable: true, expelEnclosingWhitespace: true },
}, {
    // Preserve literal tags and entities when CommonMark renders ordinary text.
    escapeExtraCharacters: /<(?=[a-zA-Z/!?])|&(?=(?:[a-zA-Z][a-zA-Z0-9]+|#[0-9]+|#[xX][0-9a-fA-F]+);)/g,
});
const commands = Object.fromEntries(['strong', 'em', 'strike', 'code'].map(name => [name, toggleMark(schema.marks[name])]));

function lineBreak(state, dispatch) {
    if (state.selection.$from.parent.type !== schema.nodes.paragraph) return false;
    // Close inline formatting before the break, even across consecutive empty lines.
    dispatch?.(state.tr.replaceSelectionWith(schema.nodes.hard_break.create(), false).scrollIntoView());
    return true;
}

// Keep blank lines and avoid creating a Markdown paragraph for each pasted line.
function clipboardTextParser(text, context) {
    if (context.parent.type !== schema.nodes.paragraph) return null;
    const nodes = [];
    const marks = context.marks();
    for (const [index, line] of text.split(/\r\n?|\n/).entries()) {
        if (index) nodes.push(schema.nodes.hard_break.create());
        if (line) nodes.push(schema.text(line, marks));
    }
    return new Slice(Fragment.from(nodes), 0, 0);
}

const plugins = [history(), keymap({
    Enter: lineBreak, 'Shift-Enter': lineBreak,
    'Mod-b': commands.strong, 'Mod-i': commands.em, 'Mod-Shift-s': commands.strike,
    'Mod-`': commands.code, 'Mod-z': undo, 'Shift-Mod-z': redo, 'Mod-y': redo,
}), keymap(baseKeymap)];

// External drops must follow the same plain-text policy as clipboard paste.
function insertPlainText(editor, event) {
    const drop = event.type === 'drop';
    if (drop && editor.dragging) return false;

    event.preventDefault();
    const text = (drop ? event.dataTransfer : event.clipboardData)?.getData('text/plain');
    if (!text) return true;
    if (drop) {
        const point = editor.posAtCoords({ left: event.clientX, top: event.clientY });
        if (!point) return true;
        const cursor = Selection.near(editor.state.doc.resolve(point.pos));
        editor.dispatch(editor.state.tr.setSelection(cursor));
    }
    editor.pasteText(text);
    return true;
}

function createEditor(field) {
    const box = field.closest('.ob-composer__body-field');
    const tools = box.querySelector('[data-formatting]');
    const buttons = tools.querySelectorAll('button');
    const error = box.querySelector('[data-editor-error]');
    let view;
    let markdown;

    function updateButtons() {
        const { selection, storedMarks, doc } = view.state;
        for (const button of buttons) {
            const mark = schema.marks[button.dataset.mark];
            const active = selection.empty
                ? mark.isInSet(storedMarks || selection.$from.marks())
                : doc.rangeHasMark(selection.from, selection.to, mark);
            button.setAttribute('aria-pressed', Boolean(active));
        }
    }

    function sync() {
        markdown = field.value = serializer.serialize(view.state.doc);
        field.setCustomValidity(markdown.length > field.maxLength ? field.dataset.tooLong : '');
        error.textContent = field.validity.customError ? field.validationMessage : '';
        field.dispatchEvent(new Event('input', { bubbles: true }));
    }

    function load() {
        if (markdown === field.value) return;
        markdown = field.value;
        let doc;
        try {
            doc = parser.parse(markdown);
            // Preserve non-round-trippable Markdown (tables, custom syntax, etc.) verbatim.
            if (serializer.serialize(doc) !== markdown) doc = null;
        } catch {
            doc = null;
        }
        field.setCustomValidity('');
        error.textContent = '';
        field.hidden = Boolean(doc);
        tools.hidden = !doc;
        if (!doc) {
            view?.destroy();
            view = field.obEditor = null;
            field.style.height = '';
            return;
        }

        const state = EditorState.create({ doc, plugins });
        if (view) {
            view.updateState(state);
        } else {
            view = new EditorView(element => field.after(element), {
                state,
                attributes: state => ({
                    role: 'textbox', 'aria-multiline': 'true', 'aria-required': 'true',
                    'aria-label': field.labels[0].textContent.trim(),
                    'data-placeholder': state.doc.childCount === 1 && !state.doc.firstChild.content.size ? field.placeholder : '',
                }),
                clipboardTextParser,
                handleDOMEvents: { paste: insertPlainText, drop: insertPlainText },
                dispatchTransaction(transaction) {
                    view.updateState(view.state.apply(transaction));
                    if (transaction.docChanged) sync();
                    updateButtons();
                },
            });
            field.obEditor = {
                dom: view.dom,
                focus: () => view.focus(),
                beforeCursor() {
                    const { empty, $from } = view.state.selection;
                    return empty ? $from.parent.textBetween(0, $from.parentOffset, '\n', '\n') : '';
                },
                insert(text, replace = 0) {
                    const { from, to } = view.state.selection;
                    view.dispatch(view.state.tr.insertText(text, from - replace, to).scrollIntoView());
                    view.focus();
                },
            };
        }
        updateButtons();
    }

    tools.addEventListener('mousedown', event => event.preventDefault());
    tools.addEventListener('click', event => {
        const button = event.target.closest('button');
        if (!button) return;
        commands[button.dataset.mark](view.state, view.dispatch);
        view.focus();
    });
    field.addEventListener('composer:load', load);
    field.form.addEventListener('reset', () => {
        // Even an empty draft may still contain private text in undo history.
        markdown = undefined;
        queueMicrotask(load);
    });
    field.addEventListener('invalid', event => {
        if (!view) return;
        event.preventDefault();
        error.textContent = field.validationMessage;
        view.focus();
    });
    const focused = document.activeElement === field;
    load();
    if (focused) view?.focus();
}

// Avoid constructing a full editor for every collapsed reply in a thread.
const observer = new IntersectionObserver(entries => {
    for (const entry of entries) {
        if (!entry.isIntersecting) continue;
        observer.unobserve(entry.target);
        createEditor(entry.target);
    }
});
document.querySelectorAll('[data-composer-body]').forEach(field => observer.observe(field));
