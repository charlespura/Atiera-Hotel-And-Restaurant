import { t as translate } from '@/lib/i18n';
import { useEffect, useRef, useSyncExternalStore } from 'react';
import { createPortal } from 'react-dom';

/*
 * Main's confirm window (components.js: ui-modal ui-modal-confirm) for every `confirm('…')` the pages call.
 *
 * The pages ask synchronously: `if (!confirm('Delete this?')) return;`. The browser's own box can block for an answer;
 * this one cannot, so the first call remembers the click or form submit that asked, shows the window and answers
 * "no". On accept, that same click or submit is replayed and this time `confirm()` answers "yes" for that question.
 * A question asked outside a click or submit still uses the browser's box.
 */
type Ask = {
    title: string;
    message: string;
    accept: string;
    danger: boolean;
    replay: () => void;
};

type Trigger = {
    kind: 'click' | 'submit';
    target: HTMLElement;
    submitter: HTMLElement | null;
    at: number;
};

const listeners = new Set<() => void>();
let current: Ask | null = null;
let trigger: Trigger | null = null;
const approved = new Set<string>();
let installed = false;

const DANGER =
    /\b(delete|remove|void|archive|reject|cancel|withdraw|disable|turn off|switch off|revoke|reset|clear|discard|dispose|terminate|deactivate|sign out|end)\b/i;

function htmlAncestor(node: Element): HTMLElement | null {
    let current: Element | null = node;
    while (current && !(current instanceof HTMLElement)) {
        current = current.parentElement;
    }

    return current;
}

function set(next: Ask | null) {
    current = next;
    listeners.forEach((listener) => listener());
}

/** "Delete this employee? This cannot be undone." → title + message, like main's window. */
function split(
    question: string,
): Pick<Ask, 'title' | 'message' | 'accept' | 'danger'> {
    const text = question.trim();
    const mark = text.indexOf('?');
    const title = mark > 0 && mark < 140 ? text.slice(0, mark + 1) : text;
    const message = mark > 0 && mark < 140 ? text.slice(mark + 1).trim() : '';
    const first = title.split(/\s+/)[0]?.replace(/[^A-Za-z-]/g, '') ?? '';
    const verb =
        /^[A-Za-z-]{2,14}$/.test(first) &&
        !/^(are|is|do|does|did|should|will|would|can|this|the)$/i.test(first);

    // Two-word verbs: "Turn off …?" → "Turn off", not "Turn".
    const phrasal = title.match(/^(turn|switch|sign|log|clock|check)\s+(on|off|out|in)\b/i);
    if (phrasal) {
        return {
            title,
            message,
            accept: phrasal[1][0].toUpperCase() + phrasal[1].slice(1).toLowerCase() + ' ' + phrasal[2].toLowerCase(),
            danger: DANGER.test(title),
        };
    }

    return {
        title,
        message,
        accept: verb
            ? first[0].toUpperCase() + first.slice(1).toLowerCase()
            : 'Confirm',
        danger: DANGER.test(title),
    };
}

export function installConfirm(): void {
    if (installed || typeof window === 'undefined') {
        return;
    }
    installed = true;
    const native = window.confirm.bind(window);
    document.addEventListener(
        'click',
        (event) => {
            // A click on an icon button lands on its <svg>/<path> (not an HTMLElement): remember the button itself.
            const element =
                event.target instanceof Element
                    ? (event.target.closest<HTMLElement>(
                          'button, a, input, label, select, [role="button"]',
                      ) ??
                      htmlAncestor(event.target))
                    : null;
            if (element) {
                trigger = {
                    kind: 'click',
                    target: element,
                    submitter: null,
                    at: performance.now(),
                };
            }
        },
        true,
    );
    document.addEventListener(
        'submit',
        (event) => {
            if (event.target instanceof HTMLFormElement) {
                trigger = {
                    kind: 'submit',
                    target: event.target,
                    submitter: (event as SubmitEvent).submitter,
                    at: performance.now(),
                };
            }
        },
        true,
    );
    window.confirm = (value?: string): boolean => {
        const question = String(value ?? '');
        if (approved.has(question)) {
            approved.delete(question);
            return true;
        }
        const asked = trigger;
        if (
            !asked ||
            performance.now() - asked.at > 1500 ||
            !asked.target.isConnected
        ) {
            return native(question);
        }
        trigger = null;
        set({
            ...split(question),
            replay: () => {
                approved.add(question);
                if (
                    asked.kind === 'submit' &&
                    asked.target instanceof HTMLFormElement
                ) {
                    asked.target.requestSubmit(
                        asked.submitter instanceof HTMLButtonElement ||
                            asked.submitter instanceof HTMLInputElement
                            ? asked.submitter
                            : undefined,
                    );
                } else {
                    asked.target.click();
                }
                approved.delete(question);
            },
        });

        return false;
    };
}

/** Renders main's confirm window while a question is open. Mounted once by the shell. */
export function ConfirmHost() {
    const ask = useSyncExternalStore(
        (callback) => {
            listeners.add(callback);
            return () => listeners.delete(callback);
        },
        () => current,
        () => null,
    );
    const acceptButton = useRef<HTMLButtonElement>(null);
    const returnFocus = useRef<Element | null>(null);

    useEffect(() => {
        if (!ask) {
            return;
        }
        returnFocus.current = document.activeElement;
        document.documentElement.classList.add('ui-modal-open');
        acceptButton.current?.focus();
        const onKey = (event: KeyboardEvent) => {
            if (event.key === 'Escape') {
                event.preventDefault();
                set(null);
            }
        };
        document.addEventListener('keydown', onKey);

        return () => {
            document.removeEventListener('keydown', onKey);
            document.documentElement.classList.remove('ui-modal-open');
            if (returnFocus.current instanceof HTMLElement) {
                returnFocus.current.focus();
            }
        };
    }, [ask]);

    if (!ask) {
        return null;
    }

    return createPortal(
        <div
            className="ui-modal ui-modal-confirm"
            role="alertdialog"
            aria-modal="true"
            aria-labelledby="ui-confirm-title"
            aria-describedby={ask.message ? 'ui-confirm-message' : undefined}
            onMouseDown={(event) => {
                if (event.target === event.currentTarget) {
                    set(null);
                }
            }}
        >
            <div className="ui-modal-panel">
                <h2 id="ui-confirm-title">{ask.title}</h2>
                {ask.message && (
                    <p
                        id="ui-confirm-message"
                        style={{ whiteSpace: 'pre-line' }}
                    >
                        {ask.message}
                    </p>
                )}
                <div className="ui-modal-footer">
                    <button
                        type="button"
                        className="ui-button ui-button-secondary"
                        onClick={() => set(null)}
                    >
                        {translate("Cancel")}</button>
                    <button
                        ref={acceptButton}
                        type="button"
                        className={`ui-button ${ask.danger ? 'ui-button-danger' : 'ui-button-primary'}`}
                        onClick={() => {
                            const { replay } = ask;
                            set(null);
                            replay();
                        }}
                    >
                        {ask.accept}
                    </button>
                </div>
            </div>
        </div>,
        document.body,
    );
}
