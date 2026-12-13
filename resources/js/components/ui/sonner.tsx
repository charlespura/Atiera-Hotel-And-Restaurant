import { useFlashToast } from '@/hooks/use-flash-toast';
import { useAppearance } from '@/hooks/use-appearance';
import { Toaster as Sonner, type ToasterProps } from 'sonner';

function Toaster({ ...props }: ToasterProps) {
    const { appearance } = useAppearance();

    useFlashToast();

    return (
        <Sonner
            theme={appearance}
            className="toaster group"
            position="bottom-right"
            richColors
            style={
                {
                    // main's hr-alert colours (theme.css)
                    '--normal-bg': 'var(--surface)',
                    '--normal-text': 'var(--text)',
                    '--normal-border': 'var(--border)',
                    '--success-bg': 'var(--success-bg)',
                    '--success-text': 'var(--success-text)',
                    '--success-border': 'var(--success-border)',
                    '--info-bg': 'var(--info-bg)',
                    '--info-text': 'var(--info-text)',
                    '--info-border': 'var(--info-border)',
                    '--warning-bg': 'var(--warning-bg)',
                    '--warning-text': 'var(--warning-text)',
                    '--warning-border': 'var(--warning-border)',
                    '--error-bg': 'var(--danger-bg)',
                    '--error-text': 'var(--danger-text)',
                    '--error-border': 'var(--danger-border)',
                } as React.CSSProperties
            }
            {...props}
        />
    );
}

export { Toaster };
