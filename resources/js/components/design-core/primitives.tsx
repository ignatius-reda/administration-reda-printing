import * as React from 'react';
import { cn } from '@/lib/cn';

export type SpaceScale = 'none' | 'xs' | 'sm' | 'md' | 'lg' | 'xl';

const gapMap: Record<SpaceScale, string> = {
    none: 'gap-0',
    xs: 'gap-1.5',
    sm: 'gap-3',
    md: 'gap-5',
    lg: 'gap-8',
    xl: 'gap-12',
};

export interface ContainerProps extends React.HTMLAttributes<HTMLDivElement> {
    measure?: 'prose' | 'app' | 'wide' | 'full';
}

const measureMap: Record<NonNullable<ContainerProps['measure']>, string> = {
    prose: 'max-w-[68ch]',
    app: 'max-w-[1160px]',
    wide: 'max-w-[1360px]',
    full: 'max-w-none',
};

export function Container({ className, measure = 'app', ...props }: ContainerProps) {
    return <div className={cn('mx-auto w-full px-5 sm:px-8', measureMap[measure], className)} {...props} />;
}

export function Stack({ className, gap = 'md', ...props }: React.HTMLAttributes<HTMLDivElement> & { gap?: SpaceScale }) {
    return <div className={cn('flex flex-col', gapMap[gap], className)} {...props} />;
}

export function BentoGrid({ className, ...props }: React.HTMLAttributes<HTMLDivElement>) {
    return <div className={cn('grid grid-cols-1 gap-4 md:grid-cols-12 md:auto-rows-[minmax(120px,auto)]', className)} {...props} />;
}

export interface BentoCellProps extends React.HTMLAttributes<HTMLDivElement> {
    cols?: 4 | 5 | 6 | 7 | 8 | 12;
    rows?: 1 | 2;
    surface?: 'elevated' | 'recessed' | 'contrast';
}

const colSpanMap: Record<NonNullable<BentoCellProps['cols']>, string> = {
    4: 'md:col-span-4',
    5: 'md:col-span-5',
    6: 'md:col-span-6',
    7: 'md:col-span-7',
    8: 'md:col-span-8',
    12: 'md:col-span-12',
};

const rowSpanMap: Record<NonNullable<BentoCellProps['rows']>, string> = {
    1: 'md:row-span-1',
    2: 'md:row-span-2',
};

const surfaceMap: Record<NonNullable<BentoCellProps['surface']>, string> = {
    elevated: 'bg-surface border border-hairline shadow-[var(--shadow-card)] text-ink',
    recessed: 'bg-surface-secondary/75 border border-hairline text-ink',
    contrast: 'bg-ink text-canvas border border-transparent shadow-[var(--shadow-card)]',
};

export function BentoCell({ className, cols = 6, rows = 1, surface = 'elevated', ...props }: BentoCellProps) {
    return (
        <div
            className={cn(
                'flex flex-col justify-between rounded-[var(--radius-card)] p-6',
                colSpanMap[cols],
                rowSpanMap[rows],
                surfaceMap[surface],
                className,
            )}
            {...props}
        />
    );
}

export function InsetGroup({
    className,
    title,
    footer,
    children,
}: {
    className?: string;
    title?: string;
    footer?: string;
    children: React.ReactNode;
}) {
    return (
        <div className={cn('flex flex-col gap-1.5', className)}>
            {title && <div className="px-4 text-[12px] font-medium tracking-[0.04em] text-ink-tertiary uppercase">{title}</div>}
            <div className="divide-y divide-hairline overflow-hidden rounded-[16px] border border-hairline bg-surface shadow-[var(--shadow-xs)]">
                {children}
            </div>
            {footer && <div className="px-4 text-[12px] leading-snug text-ink-tertiary">{footer}</div>}
        </div>
    );
}

export function InsetRow({ className, ...props }: React.HTMLAttributes<HTMLDivElement>) {
    return <div className={cn('flex items-center justify-between gap-4 px-4 py-3 text-[14px]', className)} {...props} />;
}
