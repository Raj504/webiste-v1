/**
 * The writing box on the admin blog form.
 *
 * TipTap gives the person writing a normal editor: a heading looks like a
 * heading while they type it, instead of a line beginning "## ".
 *
 * What is SAVED, though, is still the same plain text it always was. The
 * editor's document is turned back into that text on submit, and the stored
 * text is turned into a document when the page loads. Nothing about the
 * database column, the API, or the website changes, and no HTML is ever
 * stored — App\Models\BlogPost::bodyBlocks() still has the last word on how a
 * post is split up.
 *
 * That is also why the editor is cut down to the three things the format can
 * hold: a paragraph, a level-2 heading and a bulleted list. Bold, italic,
 * links, quotes and numbered lists are switched off on purpose. Offering a
 * button whose formatting is thrown away on save is worse than not having it.
 * They can come back when the website can render them.
 *
 * Built with: npm run build:admin-editor
 * The built file is committed, because the deploy runs composer only — it
 * never runs npm, so an unbuilt bundle would simply be missing on the server.
 */

import { Editor } from '@tiptap/core';
import StarterKit from '@tiptap/starter-kit';
import { Placeholder } from '@tiptap/extensions';

// Same figure as BlogPost::WORDS_PER_MINUTE.
const WORDS_PER_MINUTE = 200;

/**
 * Whether a node carries the given mark.
 */
function hasMark(node, name) {
    return (node.marks || []).some((mark) => mark.type === name);
}

/**
 * The address on a node's link mark, or null when it has none.
 */
function linkHref(node) {
    const mark = (node.marks || []).find((item) => item.type === 'link');

    return mark && mark.attrs ? mark.attrs.href || null : null;
}

/**
 * One piece of text with its bold and italic markers around it. The link is
 * not added here — see inlineText() for why.
 */
function markedText(node) {
    const text = node.text || '';

    if (text === '') {
        return '';
    }

    const bold = hasMark(node, 'bold');
    const italic = hasMark(node, 'italic');

    if (bold && italic) {
        return '***' + text + '***';
    }

    if (bold) {
        return '**' + text + '**';
    }

    if (italic) {
        return '*' + text + '*';
    }

    return text;
}

/**
 * A row of inline nodes, written back out as text.
 *
 * Neighbours that share one address are gathered into a single link first.
 * Without that, linking a sentence that already has a bold word in it would
 * write the address out once per piece — correct, but three times the text
 * for no reason.
 *
 * The marks end up inside the link, which is the order the reading end in
 * BlogPost::inlineRuns() expects: [**like this**](https://...).
 */
function inlineText(nodes) {
    let out = '';
    let index = 0;

    while (index < nodes.length) {
        const node = nodes[index];
        const href = node.type === 'text' ? linkHref(node) : null;

        if (href === null) {
            out += textOf(node);
            index += 1;
            continue;
        }

        let inner = '';
        while (
            index < nodes.length
            && nodes[index].type === 'text'
            && linkHref(nodes[index]) === href
        ) {
            inner += markedText(nodes[index]);
            index += 1;
        }

        out += '[' + inner + '](' + href + ')';
    }

    return out;
}

/**
 * All the text inside a node, with its markers, headings and list items
 * included.
 */
function textOf(node) {
    if (!node) {
        return '';
    }

    if (node.type === 'text') {
        return markedText(node);
    }

    if (!node.content) {
        return '';
    }

    return inlineText(node.content);
}

/**
 * The editor's document, written back out as the plain text we store.
 *
 * This is the half that has to agree with BlogPost::bodyBlocks(). If you
 * change the stored format, change it in app/Models/BlogPost.php too.
 */
export function docToText(doc) {
    const parts = [];

    for (const node of doc.content || []) {
        if (node.type === 'heading') {
            parts.push('## ' + textOf(node).trim());
            continue;
        }

        if (node.type === 'bulletList') {
            const lines = (node.content || [])
                .map((item) => '- ' + textOf(item).trim())
                .filter((line) => line !== '- ');

            parts.push(lines.join('\n'));
            continue;
        }

        parts.push(textOf(node).trim());
    }

    // A blank line between blocks is what separates them in the stored format.
    return parts.filter((part) => part !== '').join('\n\n');
}

/**
 * Addresses we are willing to turn into a link. Anything else is left as
 * writing, the same refusal BlogPost::addressIsSafe() makes.
 */
const SAFE_SCHEMES = ['https://', 'http://', 'mailto:'];

function addressIsSafe(address) {
    const lower = address.toLowerCase();

    return SAFE_SCHEMES.some((scheme) => lower.startsWith(scheme));
}

/**
 * One line of stored text, read into the editor's text nodes and their marks.
 *
 * This is the mirror of BlogPost::inlineRuns(). Bold-and-italic is looked for
 * before bold, and bold before italic, for the same reason: "***x***" has to
 * be read whole or the bold rule takes "**" and leaves a stray "*".
 */
function inlineNodes(text, href) {
    const nodes = [];

    function push(value, bold, italic) {
        if (value === '') {
            return;
        }

        const marks = [];
        if (bold) {
            marks.push({ type: 'bold' });
        }
        if (italic) {
            marks.push({ type: 'italic' });
        }
        if (href) {
            marks.push({ type: 'link', attrs: { href: href } });
        }

        const node = { type: 'text', text: value };
        if (marks.length > 0) {
            node.marks = marks;
        }

        nodes.push(node);
    }

    // A link inside a link is not a thing, so it is only looked for at the
    // top level.
    const pattern = href
        ? /\*\*\*(.+?)\*\*\*|\*\*(.+?)\*\*|\*(.+?)\*/g
        : /\*\*\*(.+?)\*\*\*|\*\*(.+?)\*\*|\*(.+?)\*|\[([^\]]+)\]\(([^)\s]+)\)/g;

    let offset = 0;
    let match;

    while ((match = pattern.exec(text)) !== null) {
        if (match.index > offset) {
            push(text.slice(offset, match.index), false, false);
        }

        if (match[1] !== undefined) {
            push(match[1], true, true);
        } else if (match[2] !== undefined) {
            push(match[2], true, false);
        } else if (match[3] !== undefined) {
            push(match[3], false, true);
        } else if (addressIsSafe(match[5])) {
            for (const inner of inlineNodes(match[4], match[5])) {
                nodes.push(inner);
            }
        } else {
            // Not an address we will link to, so it stays as writing.
            push(match[0], false, false);
        }

        offset = match.index + match[0].length;
    }

    if (offset < text.length) {
        push(text.slice(offset), false, false);
    }

    return nodes;
}

/**
 * The stored text, read into a document the editor can show.
 */
export function textToDoc(text) {
    const content = [];

    let paragraph = [];
    let items = [];

    function paragraphNode(value) {
        const inline = inlineNodes(value, null);

        // A paragraph with no text nodes at all is how an empty one is
        // written; a text node holding an empty string is not allowed.
        return inline.length === 0
            ? { type: 'paragraph' }
            : { type: 'paragraph', content: inline };
    }

    function flushParagraph() {
        if (paragraph.length > 0) {
            content.push(paragraphNode(paragraph.join(' ')));
            paragraph = [];
        }
    }

    function flushList() {
        if (items.length > 0) {
            content.push({
                type: 'bulletList',
                content: items.map((item) => ({
                    type: 'listItem',
                    content: [paragraphNode(item)],
                })),
            });
            items = [];
        }
    }

    const lines = (text || '').replace(/\r\n/g, '\n').split('\n');

    for (const raw of lines) {
        const line = raw.trim();

        if (line === '') {
            flushParagraph();
            flushList();
            continue;
        }

        if (line.startsWith('## ')) {
            flushParagraph();
            flushList();
            content.push({
                type: 'heading',
                attrs: { level: 2 },
                content: inlineNodes(line.slice(3).trim(), null),
            });
            continue;
        }

        if (line.startsWith('- ')) {
            flushParagraph();
            items.push(line.slice(2).trim());
            continue;
        }

        flushList();
        paragraph.push(line);
    }

    flushParagraph();
    flushList();

    // ProseMirror will not accept a document with nothing in it.
    if (content.length === 0) {
        content.push({ type: 'paragraph' });
    }

    return { type: 'doc', content };
}

/**
 * Reading time, rounded up, at least a minute. Same sum as
 * BlogPost::readingMinutesFor(), which is what actually gets stored.
 */
function readingMinutes(text) {
    const words = text
        .replace(/## /g, '')
        .replace(/- /g, '')
        .split(/\s+/)
        .filter((word) => word !== '').length;

    return Math.max(Math.ceil(words / WORDS_PER_MINUTE), 1);
}

function start() {
    const textarea = document.getElementById('body');
    const mount = document.getElementById('body-editor');
    const counter = document.getElementById('body-count');

    if (textarea === null || mount === null) {
        return;
    }

    const editor = new Editor({
        element: mount,
        extensions: [
            StarterKit.configure({
                // Kept: paragraph, heading, bulletList, listItem, text.
                heading: { levels: [2] },

                // Only these three schemes become a link. The server refuses
                // anything else again when it reads the text back, and
                // openOnClick keeps a click in the admin from following one.
                link: {
                    openOnClick: false,
                    autolink: false,
                    protocols: ['http', 'https', 'mailto'],
                },

                // Still switched off: the stored format has nowhere to put
                // any of these, so a button for them would quietly lose the
                // writing.
                strike: false,
                underline: false,
                code: false,
                codeBlock: false,
                blockquote: false,
                horizontalRule: false,
                orderedList: false,
                // A soft break inside a paragraph would be flattened to a
                // space on save, so it is off as well.
                hardBreak: false,
            }),

            // An empty box with no prompt in it looks broken rather than
            // empty. The text lives here; the stylesheet reads it off the
            // data attribute, so it is written in one place only.
            Placeholder.configure({ placeholder: 'Write the post here.' }),
        ],
        content: textToDoc(textarea.value),
        onUpdate: refreshCount,
        onSelectionUpdate: refreshButtons,
        onTransaction: refreshButtons,
    });

    function currentText() {
        return docToText(editor.getJSON());
    }

    function refreshCount() {
        if (counter !== null) {
            counter.textContent = readingMinutes(currentText()) + ' min read';
        }
    }

    const buttons = Array.from(document.querySelectorAll('.editor__btn'));

    /**
     * Whether the cursor is currently sitting in the thing a button makes.
     */
    function isOn(name) {
        if (name === 'heading') {
            return editor.isActive('heading', { level: 2 });
        }

        return editor.isActive(name);
    }

    function refreshButtons() {
        for (const button of buttons) {
            const on = isOn(button.dataset.block);

            button.classList.toggle('is-active', on);
            button.setAttribute('aria-pressed', on ? 'true' : 'false');
        }
    }

    /**
     * Puts a link on the selected words, or takes one off.
     *
     * window.prompt is not pretty, but this is an internal page used by one
     * person, and a prompt needs no markup, no styling and nothing to go
     * wrong. Leaving the box empty removes the link.
     */
    function editLink() {
        const existing = editor.getAttributes('link').href || '';
        const answer = window.prompt('Address for this link (leave empty to remove it):', existing);

        // Cancelled: change nothing.
        if (answer === null) {
            return;
        }

        const address = answer.trim();

        if (address === '') {
            editor.chain().focus().unsetLink().run();
            return;
        }

        if (!addressIsSafe(address)) {
            window.alert('A link has to start with https://, http:// or mailto:.');
            return;
        }

        editor.chain().focus().extendMarkRange('link').setLink({ href: address }).run();
    }

    for (const button of buttons) {
        button.addEventListener('click', () => {
            const what = button.dataset.block;

            if (what === 'heading') {
                editor.chain().focus().toggleHeading({ level: 2 }).run();
            } else if (what === 'bulletList') {
                editor.chain().focus().toggleBulletList().run();
            } else if (what === 'bold') {
                editor.chain().focus().toggleBold().run();
            } else if (what === 'italic') {
                editor.chain().focus().toggleItalic().run();
            } else if (what === 'link') {
                editLink();
            }
        });
    }

    // The textarea is still the field that gets posted. It is hidden rather
    // than removed, so if this script ever fails to load the form is a plain
    // textarea again and the post can still be written.
    textarea.style.display = 'none';
    // A hidden field that is `required` makes Chrome refuse to submit the form
    // and report a control it cannot focus. The server validates this anyway.
    textarea.removeAttribute('required');

    const form = textarea.form;
    if (form !== null) {
        form.addEventListener('submit', () => {
            textarea.value = currentText();
        });
    }

    refreshCount();
    refreshButtons();
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', start);
} else {
    start();
}
