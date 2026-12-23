import { t as translate } from '@/lib/i18n';
import { usePage } from '@inertiajs/react';
import { useEffect, useId, useRef, useState } from 'react';
import type { ReactNode } from 'react';
import { createPortal } from 'react-dom';

type Flash = { danger?: string | null };

/** A rule that says no comes back as a red message, not as a field error: keep the window open then. */
export const wasRefused = (page: { props: object }) => Boolean((page.props as { flash?: Flash }).flash?.danger);

/** The refusal of what was just sent, inside the window: the frame shows it at the top of the page, behind the window. */
function Refusal() {
    const { flash } = usePage<{ flash?: Flash }>().props;
    const [opened] = useState(flash);
    return flash !== opened && flash?.danger ? <div role="alert" className="hr-alert hr-alert-danger mb-4">{flash.danger}</div> : null;
}

/**
 * main's add / edit window (hr_edit_modal_open(): ui-modal ui-modal-form > ui-modal-panel), so components.css styles
 * it like main. Escape, the Cancel button or a click outside the panel close it; the first field gets the focus.
 */
/** Without `title`, the window shows the page's own form card (its card title is the heading; app.css drops its box). */
export function FormModal({ title, onClose, children, wide = false }: { title?: ReactNode; onClose: () => void; children: ReactNode; wide?: boolean }) {
    const id = useId();
    const panel = useRef<HTMLDivElement>(null);
    const close = useRef(onClose);
    close.current = onClose;

    useEffect(() => {
        const returnFocus = document.activeElement;
        document.documentElement.classList.add('ui-modal-open');
        const first = panel.current?.querySelector<HTMLElement>('input:not([type="hidden"]):not([disabled]), select:not([disabled]), textarea:not([disabled])');
        first?.focus();
        const onKey = (event: KeyboardEvent) => {
            if (event.key === 'Escape' && !document.querySelector('.ui-modal-confirm')) {
                event.preventDefault();
                close.current();
            }
        };
        document.addEventListener('keydown', onKey);

        return () => {
            document.removeEventListener('keydown', onKey);
            document.documentElement.classList.remove('ui-modal-open');
            if (returnFocus instanceof HTMLElement && returnFocus.isConnected) {
                returnFocus.focus();
            }
        };
    }, []);

    return createPortal(
        <div
            className="ui-modal ui-modal-form"
            role="dialog"
            aria-modal="true"
            aria-labelledby={title ? id : undefined}
            aria-label={title ? undefined : translate("Form")}
            onMouseDown={(event) => {
                if (event.target === event.currentTarget) {
                    close.current();
                }
            }}
        >
            <div ref={panel} className={`ui-modal-panel${wide ? ' ui-modal-panel-wide' : ''}`}>
                {title && <h2 className="ui-modal-header" id={id}>{title}</h2>}
                <Refusal />
                {children}
            </div>
        </div>,
        document.body,
    );
}

/** The modal's buttons, as in main: Cancel, then the save button. */
export function ModalFooter({ onCancel, label, processing = false, children }: { onCancel: () => void; label: string; processing?: boolean; children?: ReactNode }) {
    return (
        <div className="ui-modal-footer">
            {children}
            <button type="button" className="ui-button ui-button-secondary" onClick={onCancel}>{translate("Cancel")}</button>
            <button type="submit" className="ui-button ui-button-primary" disabled={processing}>{label}</button>
        </div>
    );
}
