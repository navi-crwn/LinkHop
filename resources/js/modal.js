// x-modal="isOpen": dialog semantics for a modal panel.
// - role="dialog", aria-modal and aria-labelledby (first heading inside)
// - moves focus into the dialog when it opens and back to the opener when it closes
// - keeps Tab inside the dialog
// - Escape closes it: runs data-modal-close="..." if given, otherwise sets `isOpen = false`
// Works for dialogs shown with x-show (the expression toggles) and with x-if
// (the element is created and removed; the expression is then always truthy).
const FOCUSABLE = 'a[href], button:not([disabled]), input:not([disabled]):not([type="hidden"]), select:not([disabled]), textarea:not([disabled]), iframe, [contenteditable="true"], [tabindex]:not([tabindex="-1"])';
let uid = 0;

const visible = (node) => !!node && node.isConnected && node.offsetParent !== null;
const focusables = (el) => Array.from(el.querySelectorAll(FOCUSABLE))
    .filter((node) => visible(node) || node === document.activeElement);

export default function (Alpine) {
    Alpine.directive('modal', (el, { expression }, { evaluate, evaluateLater, effect, cleanup }) => {
        el.setAttribute('role', el.getAttribute('role') || 'dialog');
        el.setAttribute('aria-modal', 'true');
        if (!el.hasAttribute('tabindex')) el.setAttribute('tabindex', '-1');
        if (!el.hasAttribute('aria-labelledby') && !el.hasAttribute('aria-label')) {
            const heading = el.querySelector('h1, h2, h3, h4, .modal-title');
            if (heading) {
                heading.id ||= `modal-title-${++uid}`;
                el.setAttribute('aria-labelledby', heading.id);
            }
        }

        const close = evaluateLater(el.dataset.modalClose || `${expression} = false`);
        let opener = null;
        let open = false;

        const focusInside = (tries = 20) => {
            // Wait for x-show / x-if to make the dialog visible.
            setTimeout(() => {
                if (!open || !el.isConnected) return;
                // What opened it may be gone by now (the search box of the command palette): then what has the focus instead.
                if (!visible(opener) && !el.contains(document.activeElement)) opener = document.activeElement;
                if (el.contains(document.activeElement)) return;
                const items = focusables(el);
                // On a touch screen a focused field opens the keyboard over the dialog: there the dialog itself takes the focus.
                const target = window.matchMedia('(pointer: coarse)').matches ? el
                    : items.find((node) => node.hasAttribute('autofocus')) || items.find((node) => node.matches('input, select, textarea')) || items[0] || el;
                target.focus({ preventScroll: true });
                if (document.activeElement !== target && tries > 0) focusInside(tries - 1);
            }, 30);
        };
        const restoreFocus = () => {
            const target = opener;
            opener = null;
            setTimeout(() => {
                // Not when the page has already put the focus somewhere itself.
                const now = document.activeElement;
                if (visible(target) && (!visible(now) || now === document.body || el.contains(now))) target.focus({ preventScroll: true });
            }, 0);
        };

        effect(() => {
            const now = !!evaluate(expression);
            const was = open;
            open = now;
            if (now && !was) {
                opener = document.activeElement;
                focusInside();
            } else if (!now && was) {
                restoreFocus();
            }
        });

        const onKeydown = (event) => {
            if (event.key === 'Escape') {
                event.preventDefault();
                event.stopPropagation();
                close();
                return;
            }
            if (event.key !== 'Tab') return;
            const items = focusables(el);
            if (items.length === 0) {
                event.preventDefault();
                return;
            }
            const first = items[0];
            const last = items[items.length - 1];
            if (event.shiftKey && (document.activeElement === first || document.activeElement === el)) {
                event.preventDefault();
                last.focus();
            } else if (!event.shiftKey && document.activeElement === last) {
                event.preventDefault();
                first.focus();
            }
        };
        el.addEventListener('keydown', onKeydown);
        cleanup(() => {
            el.removeEventListener('keydown', onKeydown);
            if (open) restoreFocus();
        });
    });
}
