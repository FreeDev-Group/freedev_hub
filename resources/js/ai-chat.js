// FreeDev AI chat helpers (resources/views/livewire/ai/chat.blade.php).
// Answers arrive as server-sanitized HTML; highlight.js only re-renders the text of code blocks (escaped).
import hljs from 'highlight.js/lib/core';
import bash from 'highlight.js/lib/languages/bash';
import c from 'highlight.js/lib/languages/c';
import cpp from 'highlight.js/lib/languages/cpp';
import csharp from 'highlight.js/lib/languages/csharp';
import css from 'highlight.js/lib/languages/css';
import dart from 'highlight.js/lib/languages/dart';
import diff from 'highlight.js/lib/languages/diff';
import dockerfile from 'highlight.js/lib/languages/dockerfile';
import go from 'highlight.js/lib/languages/go';
import java from 'highlight.js/lib/languages/java';
import javascript from 'highlight.js/lib/languages/javascript';
import json from 'highlight.js/lib/languages/json';
import kotlin from 'highlight.js/lib/languages/kotlin';
import markdown from 'highlight.js/lib/languages/markdown';
import php from 'highlight.js/lib/languages/php';
import plaintext from 'highlight.js/lib/languages/plaintext';
import python from 'highlight.js/lib/languages/python';
import rust from 'highlight.js/lib/languages/rust';
import scss from 'highlight.js/lib/languages/scss';
import sql from 'highlight.js/lib/languages/sql';
import typescript from 'highlight.js/lib/languages/typescript';
import xml from 'highlight.js/lib/languages/xml';
import yaml from 'highlight.js/lib/languages/yaml';

Object.entries({
    bash, c, cpp, csharp, css, dart, diff, dockerfile, go, java, javascript, json, kotlin,
    markdown, php, plaintext, python, rust, scss, sql, typescript, xml, yaml,
}).forEach(([name, language]) => hljs.registerLanguage(name, language));

function labels(el) {
    const root = el.closest('[data-ai-chat]');

    return { copy: root?.dataset.copyLabel ?? 'Copy', copied: root?.dataset.copiedLabel ?? 'Copied' };
}

/** Copies text, with a fallback for non-secure (HTTP) contexts. */
window.aiCopy = (text) => {
    if (navigator.clipboard && window.isSecureContext) {
        return navigator.clipboard.writeText(text);
    }

    const area = Object.assign(document.createElement('textarea'), { value: text });
    area.style.position = 'fixed';
    area.style.opacity = '0';
    document.body.appendChild(area);
    area.select();
    document.execCommand('copy');
    area.remove();

    return Promise.resolve();
};

/** Completed answer: syntax highlighting and a copy button per code block. */
window.aiMarkdown = () => ({
    init() {
        const { copy, copied } = labels(this.$el);

        this.$el.querySelectorAll('pre > code').forEach((code) => {
            const language = (code.className.match(/language-([\w#+-]+)/) ?? [])[1]?.toLowerCase();
            const source = code.textContent;

            if (language && hljs.getLanguage(language)) {
                code.innerHTML = hljs.highlight(source, { language, ignoreIllegals: true }).value;
            }
            code.classList.add('hljs');

            const pre = code.parentElement;
            const bar = document.createElement('div');
            bar.className = 'ai-code-bar';
            const name = document.createElement('span');
            name.textContent = language ?? '';
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'ai-code-copy';
            button.textContent = copy;
            button.addEventListener('click', () => window.aiCopy(source).then(() => {
                button.textContent = copied;
                setTimeout(() => (button.textContent = copy), 1500);
            }));
            bar.append(name, button);
            pre.prepend(bar);
        });
    },
});

/** Message list: follows new content while the reader is at the bottom. */
window.aiChatScroll = () => ({
    stick: true,
    observer: null,

    init() {
        this.$nextTick(() => this.toBottom());
        this.$el.addEventListener('scroll', () => {
            this.stick = this.$el.scrollHeight - this.$el.scrollTop - this.$el.clientHeight < 96;
        }, { passive: true });
        this.observer = new MutationObserver(() => this.stick && this.toBottom());
        this.observer.observe(this.$el, { childList: true, subtree: true, characterData: true });
    },

    destroy() {
        this.observer?.disconnect();
    },

    toBottom() {
        this.$el.scrollTop = this.$el.scrollHeight;
    },
});

/** Prompt box: grows with its content; Enter sends, Shift+Enter adds a line. */
window.aiComposer = () => ({
    init() {
        this.$el.dataset.aiComposer = '';
        this.$el.addEventListener('input', () => this.resize());
        this.resize();
    },

    submit(event) {
        if (event.shiftKey || event.isComposing) {
            return;
        }
        event.preventDefault();
        if (!this.$el.disabled && this.$el.value.trim() !== '') {
            this.$el.form.requestSubmit();
        }
    },

    resize() {
        this.$el.style.height = 'auto';
        this.$el.style.height = `${Math.min(this.$el.scrollHeight, 240)}px`;
    },
});

// The prompt is cleared by the server after sending: shrink the box again.
document.addEventListener('livewire:init', () => {
    window.Livewire.hook('commit', ({ succeed }) => succeed(() => queueMicrotask(() => {
        document.querySelectorAll('[data-ai-composer]').forEach((el) => {
            el.style.height = 'auto';
            el.style.height = `${Math.min(el.scrollHeight, 240)}px`;
        });
    })));
});
