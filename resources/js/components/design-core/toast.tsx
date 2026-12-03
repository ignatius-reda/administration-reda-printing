import { CheckCircle, Info, Warning, XCircle } from '@phosphor-icons/react';
import { Toaster as SonnerToaster, toast } from 'sonner';

export { toast };

export function Toaster({ theme = 'light' }: { theme?: 'light' | 'dark' }) {
    return (
        <SonnerToaster
            theme={theme}
            position="bottom-right"
            gap={8}
            icons={{
                success: <CheckCircle size={18} weight="fill" className="text-success" />,
                info: <Info size={18} weight="fill" className="text-accent" />,
                warning: <Warning size={18} weight="fill" className="text-warning" />,
                error: <XCircle size={18} weight="fill" className="text-danger" />,
            }}
            toastOptions={{
                classNames: {
                    toast: 'vibrancy !rounded-[16px] !border !border-hairline !shadow-[var(--shadow-popover)] !text-ink !px-4 !py-3',
                    title: '!text-[13px] !font-semibold !tracking-[-0.01em] !text-ink',
                    description: '!text-[12px] !text-ink-secondary',
                    actionButton: '!bg-accent !text-accent-fg !rounded-[8px] !text-[12px] !font-medium',
                    cancelButton: '!bg-surface-secondary !text-ink-secondary !rounded-[8px] !text-[12px]',
                },
            }}
        />
    );
}
