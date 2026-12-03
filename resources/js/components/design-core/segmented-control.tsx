import * as React from 'react';
import { motion } from 'motion/react';
import { cn } from '@/lib/cn';
import { springs } from '@/lib/motion';

export interface SegmentedOption<T extends string = string> {
    value: T;
    label: string;
    icon?: React.ReactNode;
}

export interface SegmentedControlProps<T extends string = string> {
    options: SegmentedOption<T>[];
    value: T;
    onValueChange: (value: T) => void;
    size?: 'sm' | 'md';
    className?: string;
    'aria-label'?: string;
}

export function SegmentedControl<T extends string = string>({
    options,
    value,
    onValueChange,
    size = 'md',
    className,
    'aria-label': ariaLabel = 'Segmented control',
}: SegmentedControlProps<T>) {
    const id = React.useId();

    return (
        <div
            role="radiogroup"
            aria-label={ariaLabel}
            className={cn(
                'inline-flex items-center rounded-[12px] border border-hairline bg-surface-secondary p-[3px]',
                className,
            )}
        >
            {options.map((opt) => {
                const active = opt.value === value;
                return (
                    <button
                        key={opt.value}
                        type="button"
                        role="radio"
                        aria-checked={active}
                        onClick={() => onValueChange(opt.value)}
                        className={cn(
                            'relative z-10 inline-flex cursor-pointer items-center justify-center gap-1.5 font-medium tracking-[-0.01em] select-none',
                            'focus-ring rounded-[9px] transition-colors duration-150',
                            size === 'sm' ? 'h-7 px-2.5 text-[12px]' : 'h-8 px-3.5 text-[13px]',
                            active ? 'text-ink' : 'text-ink-tertiary hover:text-ink-secondary',
                        )}
                    >
                        {active && (
                            <motion.span
                                layoutId={`segment-${id}`}
                                transition={springs.snappy}
                                className="absolute inset-0 -z-10 rounded-[9px] border border-hairline bg-surface shadow-[var(--shadow-xs)]"
                            />
                        )}
                        {opt.icon}
                        <span>{opt.label}</span>
                    </button>
                );
            })}
        </div>
    );
}
