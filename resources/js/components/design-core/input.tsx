import * as React from 'react';
import { Field as BaseField } from '@base-ui/react/field';
import { cn } from '@/lib/cn';

export function Field({ className, ...props }: React.ComponentPropsWithoutRef<typeof BaseField.Root>) {
    return <BaseField.Root className={cn('flex flex-col gap-1.5', className)} {...props} />;
}

export function FieldLabel({ className, ...props }: React.ComponentPropsWithoutRef<typeof BaseField.Label>) {
    return <BaseField.Label className={cn('text-[13px] font-medium tracking-[-0.005em] text-ink', className)} {...props} />;
}

export function FieldDescription({ className, ...props }: React.ComponentPropsWithoutRef<typeof BaseField.Description>) {
    return <BaseField.Description className={cn('text-[12px] leading-snug text-ink-tertiary', className)} {...props} />;
}

export function FieldError({ className, ...props }: React.ComponentPropsWithoutRef<typeof BaseField.Error>) {
    return <BaseField.Error className={cn('text-[12px] leading-snug font-medium text-danger', className)} {...props} />;
}

export const controlSurfaceClass = cn(
    'h-10 w-full rounded-[var(--radius-control)] bg-surface px-3.5 text-[14px] text-ink',
    'border border-border-strong shadow-[var(--shadow-xs)]',
    'placeholder:text-ink-tertiary',
    'transition-[border-color,box-shadow,background-color] duration-150 ease-out',
    'hover:border-ink/30 focus:border-accent focus:shadow-[0_0_0_3px_var(--accent-ring)] focus:outline-none',
    'disabled:cursor-not-allowed disabled:opacity-50',
);

export const Input = React.forwardRef<HTMLInputElement, React.InputHTMLAttributes<HTMLInputElement>>(
    ({ className, ...props }, ref) => {
        return <input ref={ref} className={cn(controlSurfaceClass, className)} {...props} />;
    },
);
Input.displayName = 'Input';

export const Select = React.forwardRef<HTMLSelectElement, React.SelectHTMLAttributes<HTMLSelectElement>>(
    ({ className, ...props }, ref) => {
        return <select ref={ref} className={cn(controlSurfaceClass, 'cursor-pointer', className)} {...props} />;
    },
);
Select.displayName = 'Select';

export const Textarea = React.forwardRef<HTMLTextAreaElement, React.TextareaHTMLAttributes<HTMLTextAreaElement>>(
    ({ className, ...props }, ref) => {
        return (
            <textarea
                ref={ref}
                className={cn(
                    'min-h-[84px] w-full rounded-[var(--radius-control)] border border-border-strong bg-surface px-3.5 py-2.5 text-[14px] text-ink shadow-[var(--shadow-xs)]',
                    'placeholder:text-ink-tertiary',
                    'transition-[border-color,box-shadow,background-color] duration-150 ease-out',
                    'hover:border-ink/30 focus:border-accent focus:shadow-[0_0_0_3px_var(--accent-ring)] focus:outline-none',
                    'disabled:cursor-not-allowed disabled:opacity-50',
                    className,
                )}
                {...props}
            />
        );
    },
);
Textarea.displayName = 'Textarea';
