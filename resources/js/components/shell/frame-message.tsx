import { usePage } from '@inertiajs/react';
import { X } from 'lucide-react';
import { createContext, useContext, useState } from 'react';
import type { ReactNode } from 'react';
import { t } from '@/lib/i18n';

/*
 * The result of the last action ("Saved", or why it was refused), shown once at the top of every staff page by the
 * frame. Pages used to draw it themselves and many did not, so people could not tell whether a save had worked.
 */
type Tone = 'danger' | 'warning' | 'success' | 'info';
type Flash = Partial<Record<Tone, string | null>>;

const TONES: Tone[] = ['danger', 'warning', 'success', 'info'];

const ShownByFrame = createContext(false);

export function FrameMessageProvider({ children }: { children: ReactNode }) {
    return <ShownByFrame.Provider value>{children}</ShownByFrame.Provider>;
}

/** True inside the staff frame: a page's own <FlashMessage /> then draws nothing. */
export function useFrameShowsMessage(): boolean {
    return useContext(ShownByFrame);
}

export function FrameMessage() {
    const flash = usePage<{ flash?: Flash }>().props.flash;
    // Each answer from the server brings a new flash object, so a closed message does not hide the next one.
    const [closed, setClosed] = useState<Flash | undefined>(undefined);
    const shown = TONES.filter((tone) => flash?.[tone]);
    if (!flash || shown.length === 0 || closed === flash) {
        return null;
    }

    return (
        <div className="hr-frame-message">
            {shown.map((tone) => (
                <div
                    key={tone}
                    role={tone === 'danger' ? 'alert' : 'status'}
                    className={`hr-alert hr-alert-${tone}`}
                >
                    <span>{flash[tone]}</span>
                    <button
                        type="button"
                        className="hr-frame-message-close"
                        aria-label={t('Close message')}
                        onClick={() => setClosed(flash)}
                    >
                        <X aria-hidden="true" />
                    </button>
                </div>
            ))}
        </div>
    );
}
