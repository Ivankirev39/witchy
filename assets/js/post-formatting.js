document.addEventListener("DOMContentLoaded", () => {
    const editor = document.getElementById("description-editor");
    const textarea = document.getElementById("description");
    const toolbar = document.querySelector(".formatting-toolbar");

    if (!editor || !textarea || !toolbar) {
        return;
    }

    const buttons = toolbar.querySelectorAll(".formatting-button");

    const formats = {
        b: "bold",
        i: "italic",
        u: "underline",
        s: "strikeThrough"
    };

    let savedRange = null;

    function saveSelection() {
        const selection = window.getSelection();

        if (!selection || selection.rangeCount === 0) {
            return;
        }

        const range = selection.getRangeAt(0);

        if (editor.contains(range.commonAncestorContainer)) {
            savedRange = range.cloneRange();
        }
    }

    function restoreSelection() {
        if (!savedRange) {
            editor.focus();
            return;
        }

        const selection = window.getSelection();

        if (!selection) {
            return;
        }

        selection.removeAllRanges();
        selection.addRange(savedRange);
        editor.focus();
    }

    function updateToolbar() {
        const selection = window.getSelection();

        if (
            !selection ||
            selection.rangeCount === 0 ||
            !editor.contains(selection.anchorNode)
        ) {
            buttons.forEach((button) => {
                button.classList.remove("is-active");
                button.setAttribute("aria-pressed", "false");
            });

            return;
        }

        buttons.forEach((button) => {
            const command = formats[button.dataset.format];

            if (!command) {
                return;
            }

            const isActive = document.queryCommandState(command);

            button.classList.toggle("is-active", isActive);
            button.setAttribute("aria-pressed", String(isActive));
        });
    }

    function serializeNode(node) {
        if (node.nodeType === Node.TEXT_NODE) {
            return node.textContent || "";
        }

        if (node.nodeType !== Node.ELEMENT_NODE) {
            return "";
        }

        const tag = node.tagName.toLowerCase();
        const content = Array.from(node.childNodes)
            .map(serializeNode)
            .join("");

        const wrappers = {
            strong: ["[b]", "[/b]"],
            b: ["[b]", "[/b]"],
            em: ["[i]", "[/i]"],
            i: ["[i]", "[/i]"],
            u: ["[u]", "[/u]"],
            s: ["[s]", "[/s]"],
            strike: ["[s]", "[/s]"],
            del: ["[s]", "[/s]"]
        };

        if (wrappers[tag]) {
            return wrappers[tag][0] + content + wrappers[tag][1];
        }

        if (tag === "br") {
            return "\n";
        }

        if (tag === "div" || tag === "p") {
            return content + "\n";
        }

        return content;
    }

    function syncDescription() {
        let value = Array.from(editor.childNodes)
            .map(serializeNode)
            .join("");

        value = value
            .replace(/\n{3,}/g, "\n\n")
            .replace(/\n+$/, "");

        textarea.value = value;
    }

    buttons.forEach((button) => {
        button.setAttribute("aria-pressed", "false");

        button.addEventListener("mousedown", (event) => {
            event.preventDefault();
            saveSelection();
        });

        button.addEventListener("click", () => {
            const format = button.dataset.format;
            const command = formats[format];

            if (!command) {
                return;
            }

            restoreSelection();
            document.execCommand(command, false, null);

            saveSelection();
            syncDescription();
            updateToolbar();
        });
    });

    editor.addEventListener("mouseup", () => {
        saveSelection();
        updateToolbar();
    });

    editor.addEventListener("keyup", () => {
        saveSelection();
        updateToolbar();
    });

    editor.addEventListener("input", () => {
        saveSelection();
        syncDescription();
        updateToolbar();
    });

    editor.addEventListener("focus", updateToolbar);

    document.addEventListener("selectionchange", () => {
        if (editor.contains(document.getSelection()?.anchorNode)) {
            saveSelection();
            updateToolbar();
        }
    });

    editor.addEventListener("paste", (event) => {
        event.preventDefault();

        const text = event.clipboardData?.getData("text/plain") || "";

        document.execCommand("insertText", false, text);

        saveSelection();
        syncDescription();
        updateToolbar();
    });

    const form = editor.closest("form");

    if (form) {
        form.addEventListener("submit", () => {
            syncDescription();
        });
    }

    syncDescription();
});
