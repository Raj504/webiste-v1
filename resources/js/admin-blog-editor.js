/**
 * The writing box in the admin panel.
 *
 * TipTap edits the post, and the post is stored as TipTap's own document, as
 * JSON, in the hidden <textarea name="body">. Nothing is converted on the way
 * in or out, so there is no format here that could lose somebody's writing.
 *
 * Nothing stored is ever HTML. The website builds its own markup from the
 * document, and the server rebuilds the document from an allowlist on save
 * (see App\Services\Blog\BlogDocument), so what this file allows is a
 * convenience, not the security boundary. This script runs in a browser and
 * a browser can be bypassed with one curl command.
 *
 * Built with: npm run build:admin-editor
 */

import { Editor } from '@tiptap/core';
import StarterKit from '@tiptap/starter-kit';
import { Placeholder } from '@tiptap/extensions';
import Highlight from '@tiptap/extension-highlight';
import Image from '@tiptap/extension-image';
import Subscript from '@tiptap/extension-subscript';
import Superscript from '@tiptap/extension-superscript';
import TextAlign from '@tiptap/extension-text-align';

const WORDS_PER_MINUTE = 200;

/** Addresses we are willing to turn into a link. */
const SAFE_SCHEMES = ['https://', 'http://', 'mailto:'];

function addressIsSafe(address) {
    const lower = address.toLowerCase();

    return SAFE_SCHEMES.some((scheme) => lower.startsWith(scheme));
}

/**
 * An image in a post.
 *
 * Only the path is stored, never a full address, so the pictures can be
 * moved to another disk later without rewriting a single post. `src` is
 * filled in by the server when the post is loaded and thrown away again when
 * it is saved; `path` is the part that lasts.
 */
const PostImage = Image.extend({
    addAttributes() {
        return {
            ...this.parent?.(),
            path: {
                default: null,
                renderHTML: () => ({}),
            },
        };
    },
});

/** All the words in a document, for the reading-time counter. */
function wordsIn(node) {
    if (!node) {
        return [];
    }

    if (typeof node.text === 'string') {
        return [node.text];
    }

    if (!Array.isArray(node.content)) {
        return [];
    }

    return node.content.flatMap(wordsIn);
}

function readingMinutes(document) {
    const words = wordsIn(document).join(' ').trim();
    const count = words === '' ? 0 : words.split(/\s+/).length;

    return Math.max(Math.ceil(count / WORDS_PER_MINUTE), 1);
}

export function start() {
    const surface = window.document.getElementById('body-editor');
    const textarea = window.document.getElementById('body');

    // Not the post form. Nothing to do.
    if (!surface || !textarea) {
        return;
    }

    const form = textarea.form;
    const count = window.document.getElementById('body-count');
    const buttons = Array.from(window.document.querySelectorAll('.editor__btn'));
    const picker = window.document.getElementById('body-image');

    let startingDocument;

    try {
        startingDocument = JSON.parse(textarea.value);
    } catch (error) {
        // A row saved before this format existed, or one edited by hand. An
        // empty box is better than a page that will not load.
        startingDocument = { type: 'doc', content: [{ type: 'paragraph' }] };
    }

    const editor = new Editor({
        element: surface,
        content: startingDocument,
        extensions: [
            StarterKit.configure({
                heading: { levels: [2, 3] },

                // Switched off: there is nowhere to store these and nothing
                // on the website to render them, so a button for them would
                // quietly drop the writing on save.
                codeBlock: false,
                horizontalRule: false,

                link: {
                    openOnClick: false,
                    autolink: false,
                    protocols: ['http', 'https', 'mailto'],
                },
            }),
            Placeholder.configure({ placeholder: 'Write the post here.' }),
            Highlight,
            Superscript,
            Subscript,
            TextAlign.configure({ types: ['heading', 'paragraph'] }),
            PostImage.configure({ inline: false }),
        ],
        onUpdate: refresh,
        onSelectionUpdate: refreshButtons,
        onCreate: refresh,
    });

    /**
     * Whether the cursor is sitting in the thing a button makes.
     *
     * The name on the button is the editor's own name for it, apart from the
     * handful below that need an argument.
     */
    function isOn(name) {
        if (name === 'heading2') {
            return editor.isActive('heading', { level: 2 });
        }

        if (name === 'heading3') {
            return editor.isActive('heading', { level: 3 });
        }

        if (name.startsWith('align')) {
            return editor.isActive({ textAlign: name.slice(5).toLowerCase() });
        }

        if (name === 'undo' || name === 'redo' || name === 'image') {
            return false;
        }

        return editor.isActive(name);
    }

    function refreshButtons() {
        for (const button of buttons) {
            const on = isOn(button.dataset.action);

            button.classList.toggle('is-active', on);
            button.setAttribute('aria-pressed', on ? 'true' : 'false');
        }
    }

    function refresh() {
        refreshButtons();

        if (count) {
            const minutes = readingMinutes(editor.getJSON());

            count.textContent = minutes + ' min read';
        }
    }

    /**
     * Puts a link on the selected words, or takes one off.
     *
     * window.prompt is not pretty, but this is an internal page used by one
     * person, and a prompt needs no markup and nothing to go wrong. Leaving
     * the box empty removes the link.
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

    /**
     * Sends the chosen file to the admin panel and drops the picture in where
     * the cursor is. The post keeps the path; the address is only for showing
     * it here and now.
     */
    async function uploadPicture(file) {
        const body = new FormData();

        body.append('image', file);
        body.append('_token', form.querySelector('input[name="_token"]').value);

        let response;

        try {
            response = await window.fetch(picker.dataset.endpoint, {
                method: 'POST',
                body: body,
                credentials: 'same-origin',
            });
        } catch (error) {
            window.alert('Could not reach the server. Please try again.');
            return;
        }

        if (!response.ok) {
            const problem = await response.json().catch(() => ({}));

            window.alert(problem.message || 'Could not upload that picture.');
            return;
        }

        const saved = await response.json();
        const alt = (window.prompt('Describe the picture, for readers who cannot see it:', '') || '').trim();

        // The path goes in with the rest of the attributes, not afterwards:
        // updateAttributes works on whatever the cursor is on, and after an
        // image is inserted that is not reliably the image. Without the path
        // the server drops the picture on save and it quietly disappears.
        editor.chain().focus().setImage({
            src: saved.url,
            alt: alt,
            path: saved.path,
        }).run();
    }

    for (const button of buttons) {
        button.addEventListener('click', () => {
            const chain = editor.chain().focus();

            switch (button.dataset.action) {
                case 'undo':          chain.undo().run(); break;
                case 'redo':          chain.redo().run(); break;
                case 'heading2':      chain.toggleHeading({ level: 2 }).run(); break;
                case 'heading3':      chain.toggleHeading({ level: 3 }).run(); break;
                case 'bulletList':    chain.toggleBulletList().run(); break;
                case 'orderedList':   chain.toggleOrderedList().run(); break;
                case 'sinkListItem':  chain.sinkListItem('listItem').run(); break;
                case 'liftListItem':  chain.liftListItem('listItem').run(); break;
                case 'blockquote':    chain.toggleBlockquote().run(); break;
                case 'bold':          chain.toggleBold().run(); break;
                case 'italic':        chain.toggleItalic().run(); break;
                case 'strike':        chain.toggleStrike().run(); break;
                case 'code':          chain.toggleCode().run(); break;
                case 'underline':     chain.toggleUnderline().run(); break;
                case 'highlight':     chain.toggleHighlight().run(); break;
                case 'superscript':   chain.toggleSuperscript().run(); break;
                case 'subscript':     chain.toggleSubscript().run(); break;
                case 'alignLeft':     chain.setTextAlign('left').run(); break;
                case 'alignCenter':   chain.setTextAlign('center').run(); break;
                case 'alignRight':    chain.setTextAlign('right').run(); break;
                case 'alignJustify':  chain.setTextAlign('justify').run(); break;
                case 'link':          editLink(); break;
                case 'image':         picker.click(); break;
            }
        });
    }

    if (picker) {
        picker.addEventListener('change', () => {
            const file = picker.files[0];

            if (file) {
                uploadPicture(file);
            }

            // Cleared, so picking the same file twice in a row still fires.
            picker.value = '';
        });
    }

    // The textarea is the field that actually posts. It is filled from the
    // editor at the last moment, so if this script ever fails to load the
    // form still submits whatever was already stored.
    form.addEventListener('submit', () => {
        textarea.value = JSON.stringify(editor.getJSON());
    });

    textarea.style.display = 'none';
    textarea.removeAttribute('required');
}

start();
