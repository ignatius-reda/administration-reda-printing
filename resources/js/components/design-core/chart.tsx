export interface TooltipPayloadItem {
    name?: string | number;
    value?: string | number;
    color?: string;
    dataKey?: string | number;
}

export interface ChartTooltipProps {
    active?: boolean;
    label?: string | number;
    payload?: TooltipPayloadItem[];
    formatter?: (value: number | string) => string;
}

/**
 * Apple HIG vibrancy chart tooltip with hairline border and tabular numerals.
 */
export function ChartTooltip({ active, label, payload, formatter }: ChartTooltipProps) {
    if (!active || !payload?.length) return null;

    return (
        <div className="vibrancy rounded-[14px] border border-hairline px-3.5 py-2.5 shadow-[var(--shadow-popover)]">
            {label !== undefined && <div className="mb-1 text-[11px] font-medium text-ink-tertiary">{label}</div>}
            <div className="flex flex-col gap-1">
                {payload.map((entry, idx) => (
                    <div key={`${entry.dataKey ?? idx}`} className="flex items-center justify-between gap-4 text-[13px]">
                        <span className="flex items-center gap-1.5 text-ink-secondary">
                            <span className="h-2 w-2 rounded-full" style={{ backgroundColor: entry.color || 'var(--accent)' }} />
                            <span>{entry.name}</span>
                        </span>
                        <span className="font-semibold text-ink tabular-nums">
                            {formatter && entry.value !== undefined ? formatter(entry.value) : entry.value}
                        </span>
                    </div>
                ))}
            </div>
        </div>
    );
}

export function Sparkline({
    data,
    stroke = 'var(--accent)',
    width = 84,
    height = 28,
}: {
    data: number[];
    stroke?: string;
    width?: number;
    height?: number;
}) {
    if (data.length < 2) return null;
    const min = Math.min(...data);
    const max = Math.max(...data);
    const range = max - min || 1;
    const pad = 3;

    const points = data
        .map((val, i) => {
            const x = pad + (i / (data.length - 1)) * (width - pad * 2);
            const y = height - pad - ((val - min) / range) * (height - pad * 2);
            return `${x.toFixed(1)},${y.toFixed(1)}`;
        })
        .join(' ');

    return (
        <svg width={width} height={height} viewBox={`0 0 ${width} ${height}`} className="shrink-0 overflow-visible" aria-hidden="true">
            <polyline fill="none" stroke={stroke} strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" points={points} />
        </svg>
    );
}
