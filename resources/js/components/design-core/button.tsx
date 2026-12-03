import * as React from 'react';
import { cn } from '@/lib/cn';

export type ButtonVariant = 'primary' | 'secondary' | 'tinted' | 'ghost' | 'destructive';
export type ButtonSize = 'sm' | 'md' | 'lg' | 'icon';

export interface ButtonProps extends React.ButtonHTMLAttributes<HTMLButtonElement> {
    variant?: ButtonVariant;
    size?: ButtonSize;
    pill?: boolean;
}

const variantClasses: Record<ButtonVariant, string> = {
    primary: 'bg-accent text-accent-fg hover:bg-accent-hover shadow-[var(--shadow-xs)]',
    secondary: 'bg-surface text-ink border border-hairline hover:bg-surface-hover shadow-[var(--shadow-xs)]',
    tinted: 'bg-accent-soft text-accent hover:opacity-90',
    ghost: 'bg-transparent text-ink-secondary hover:text-ink hover:bg-surface-hover',
    destructive: 'bg-danger-soft text-danger hover:opacity-90',
};

const sizeClasses: Record<ButtonSize, string> = {
    sm: 'h-8 px-3 text-[13px] gap-1.5 rounded-[10px]',
    md: 'h-10 px-4 text-[14px] gap-2 rounded-[var(--radius-control)]',
    lg: 'h-11 px-5 text-[15px] gap-2 rounded-[14px]',
    icon: 'h-9 w-9 p-0 rounded-[10px]',
};

export const Button = React.forwardRef<HTMLButtonElement, ButtonProps>(
    ({ className, variant = 'primary', size = 'md', pill = false, type = 'button', ...props }, ref) => {
        return (
            <button
                ref={ref}
                type={type}
                className={cn(
                    'inline-flex cursor-pointer items-center justify-center font-medium tracking-[-0.01em] select-none',
                    'transition-[transform,background-color,color,opacity,box-shadow] duration-100 ease-out',
                    'active:scale-[0.97] disabled:pointer-events-none disabled:opacity-45',
                    'focus-ring',
                    variantClasses[variant],
                    sizeClasses[size],
                    pill && 'rounded-full',
                    className,
                )}
                {...props}
            />
        );
    },
);
Button.displayName = 'Button';
