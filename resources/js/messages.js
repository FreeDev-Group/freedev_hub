// Messaging workspace (resources/views/livewire/messages/workspace.blade.php).
// Message HTML is sanitized on the server; code blocks reuse the FreeDev AI highlighter (window.aiMarkdown).

/** Thread: starts at the latest message (or the linked one), follows new messages while at the bottom. */
window.messageThread = (focusId) => ({
    stick: true,
    observer: null,

    init() {
        this.$nextTick(() => {
            const target = focusId ? document.getElementById(`message-${focusId}`) : null;
            if (target) {
                target.scrollIntoView({ block: 'center' });
                this.stick = false;
            } else {
                this.toBottom();
            }
        });
        this.$el.addEventListener('scroll', () => {
            this.stick = this.$el.scrollHeight - this.$el.scrollTop - this.$el.clientHeight < 120;
        }, { passive: true });
        this.observer = new MutationObserver(() => this.stick && this.toBottom());
        this.observer.observe(this.$el, { childList: true, subtree: true });
    },

    destroy() {
        this.observer?.disconnect();
    },

    toBottom() {
        this.stick = true;
        this.$el.scrollTop = this.$el.scrollHeight;
    },
});
