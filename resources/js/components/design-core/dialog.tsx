import * as React from 'react';
import { Dialog as BaseDialog } from '@base-ui/react/dialog';
import { X } from '@phosphor-icons/react';
import { cn } from '@/lib/cn';

export const Dialog = BaseDialog.Root;
export const DialogTrigger = BaseDialog.Trigger;
export const DialogClose = BaseDialog.Close;

export function DialogContent({
    className,
    children,
    showClose = true,
    ...props
}: React.ComponentPropsWithoutRef<typeof BaseDialog.Popup> & { showClose?: boolean }) {
    return (
        <BaseDialog.Portal>
            <BaseDialog.Backdrop
                className={cn(
                    'fixed inset-0 z-50 bg-[var(--bg-scrim)] backdrop-blur-[6px]',
                    'transition-opacity duration-200 ease-out',
                    'data-[starting-style]:opacity-0 data-[ending-style]:opacity-0',
                )}
            />
            <BaseDialog.Popup
                className={cn(
                    'fixed top-1/2 left-1/2 z-50 max-h-[90dvh] w-[min(92vw,480px)] -translate-x-1/2 -translate-y-1/2 overflow-y-auto',
                    'rounded-[var(--radius-card)] border border-hairline bg-surface p-6 shadow-[var(--shadow-dialog)]',
                    'transition-[transform,opacity] duration-200 ease-out',
                    'data-[starting-style]:scale-[0.96] data-[starting-style]:opacity-0',
                    'data-[ending-style]:scale-[0.97] data-[ending-style]:opacity-0',
                    'focus:outline-none',
                    className,
                )}
                {...props}
            >
                {children}
                {showClose && (
                    <BaseDialog.Close
                        aria-label="Tutup dialog"
                        className={cn(
                            'absolute top-4 right-4 inline-flex h-7 w-7 cursor-pointer items-center justify-center rounded-full',
                            'focus-ring bg-surface-secondary text-ink-secondary transition-colors hover:text-ink',
                        )}
                    >
                        <X size={14} weight="bold" />
                    </BaseDialog.Close>
                )}
            </BaseDialog.Popup>
        </BaseDialog.Portal>
    );
}

export function DialogTitle({ className, ...props }: React.ComponentPropsWithoutRef<typeof BaseDialog.Title>) {
    return <BaseDialog.Title className={cn('pr-8 text-[18px] font-semibold tracking-[-0.02em] text-ink', className)} {...props} />;
}

export function DialogDescription({ className, ...props }: React.ComponentPropsWithoutRef<typeof BaseDialog.Description>) {
    return <BaseDialog.Description className={cn('mt-1.5 text-[14px] leading-relaxed text-ink-secondary', className)} {...props} />;
}

export function DialogFooter({ className, ...props }: React.HTMLAttributes<HTMLDivElement>) {
    return <div className={cn('mt-6 flex items-center justify-end gap-2.5', className)} {...props} />;
}
