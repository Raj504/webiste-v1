{{--
    The writing box, shared by every admin screen that writes prose - a blog
    post, a section of the About page, whatever comes next.

    One file on purpose. Two copies of this markup would drift the first time
    a button was added to one of them, and the toolbar has to match what
    App\Services\Content\RichDocument allows on the way in.

    Expects:
      $document  the editor's document, as an array, with image addresses
                 already filled in by the controller.

    The textarea is the field that actually posts. The script hides it once
    the editor is up; if the script fails to load it stays visible and the
    form still submits.
--}}
<div class="editor">
    <div class="editor__bar">
        <button type="button" class="editor__btn" data-action="undo" title="Undo">Undo</button>
        <button type="button" class="editor__btn" data-action="redo" title="Redo">Redo</button>

        <span class="editor__sep" aria-hidden="true"></span>

        <button type="button" class="editor__btn" data-action="heading2" aria-pressed="false" title="Big heading">H2</button>
        <button type="button" class="editor__btn" data-action="heading3" aria-pressed="false" title="Small heading">H3</button>
        <button type="button" class="editor__btn" data-action="bulletList" aria-pressed="false" title="Bulleted list">&bull; List</button>
        <button type="button" class="editor__btn" data-action="orderedList" aria-pressed="false" title="Numbered list">1. List</button>
        <button type="button" class="editor__btn" data-action="sinkListItem" title="Indent the list item">Indent</button>
        <button type="button" class="editor__btn" data-action="liftListItem" title="Outdent the list item">Outdent</button>
        <button type="button" class="editor__btn" data-action="blockquote" aria-pressed="false" title="Quote">Quote</button>

        <span class="editor__sep" aria-hidden="true"></span>

        <button type="button" class="editor__btn editor__btn--bold" data-action="bold" aria-pressed="false" title="Bold">B</button>
        <button type="button" class="editor__btn editor__btn--italic" data-action="italic" aria-pressed="false" title="Italic">I</button>
        <button type="button" class="editor__btn editor__btn--strike" data-action="strike" aria-pressed="false" title="Strikethrough">S</button>
        <button type="button" class="editor__btn editor__btn--code" data-action="code" aria-pressed="false" title="Code">&lt;/&gt;</button>
        <button type="button" class="editor__btn editor__btn--underline" data-action="underline" aria-pressed="false" title="Underline">U</button>
        <button type="button" class="editor__btn editor__btn--highlight" data-action="highlight" aria-pressed="false" title="Highlight">H</button>
        <button type="button" class="editor__btn" data-action="link" aria-pressed="false" title="Link">Link</button>

        <span class="editor__sep" aria-hidden="true"></span>

        <button type="button" class="editor__btn" data-action="superscript" aria-pressed="false" title="Superscript">x&sup2;</button>
        <button type="button" class="editor__btn" data-action="subscript" aria-pressed="false" title="Subscript">x&#8322;</button>

        <span class="editor__sep" aria-hidden="true"></span>

        <button type="button" class="editor__btn" data-action="alignLeft" aria-pressed="false" title="Align left">Left</button>
        <button type="button" class="editor__btn" data-action="alignCenter" aria-pressed="false" title="Centre">Centre</button>
        <button type="button" class="editor__btn" data-action="alignRight" aria-pressed="false" title="Align right">Right</button>
        <button type="button" class="editor__btn" data-action="alignJustify" aria-pressed="false" title="Justify">Justify</button>

        <span class="editor__sep" aria-hidden="true"></span>

        <button type="button" class="editor__btn" data-action="image" title="Add a picture">Add picture</button>

        <span class="editor__count" id="body-count"></span>
    </div>

    <div class="editor__surface" id="body-editor"></div>

    {{-- Opened by the toolbar button; never shown. --}}
    <input type="file" id="body-image" class="editor__file"
           accept="image/jpeg,image/png,image/webp"
           data-endpoint="{{ route('admin.content.images') }}">

    <textarea class="field__input field__input--code editor__area" id="body" name="body"
              rows="18" required>{{ old('body', json_encode($document)) }}</textarea>
</div>

<span class="field__hint">
    Headings, lists, quotes, bold, italics, underline, strikethrough, code,
    highlight, superscript, subscript, alignment, links and pictures. A link
    has to start with https://, http:// or mailto: — anything else is refused
    and the words stay as ordinary writing. Pictures must be JPG, PNG or WebP
    and under 4MB.
</span>
