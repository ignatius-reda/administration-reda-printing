import * as React from 'react';
import { cn } from '@/lib/cn';
import { Input } from './input';

export interface NumericInputProps
    extends Omit<React.InputHTMLAttributes<HTMLInputElement>, 'type' | 'value' | 'onChange'> {
    value: number | string | null | undefined;
    onValueChange: (value: number) => void;
    allowDecimal?: boolean;
    allowNegative?: boolean;
}

function addThousandDots(digits: string): string {
    return digits.replace(/\B(?=(\d{3})+(?!\d))/g, '.');
}

function formatNumberForDisplay(
    value: number | string | null | undefined,
    allowDecimal: boolean,
    allowNegative: boolean,
): string {
    if (value === null || value === undefined || value === '') {
        return '';
    }
    const num = typeof value === 'number' ? value : Number(value);
    if (!Number.isFinite(num) || num === 0) {
        return '';
    }
    const isNeg = allowNegative && num < 0;
    const abs = Math.abs(num);

    if (!allowDecimal) {
        const intStr = addThousandDots(String(Math.trunc(abs)));
        return `${isNeg ? '-' : ''}${intStr}`;
    }

    const [intPart, decPart] = String(abs).split('.');
    const formattedInt = intPart === '0' ? '0' : addThousandDots(intPart);
    return `${isNeg ? '-' : ''}${formattedInt}${decPart !== undefined ? `,${decPart}` : ''}`;
}

function countMeaningfulChars(text: string): number {
    let count = 0;
    for (let i = 0; i < text.length; i++) {
        const ch = text[i];
        if ((ch >= '0' && ch <= '9') || ch === ',' || ch === '-') {
            count++;
        }
    }
    return count;
}

function caretIndexForCount(formatted: string, targetCount: number): number {
    if (targetCount <= 0) {
        return 0;
    }
    let seen = 0;
    for (let i = 0; i < formatted.length; i++) {
        const ch = formatted[i];
        if ((ch >= '0' && ch <= '9') || ch === ',' || ch === '-') {
            seen++;
            if (seen === targetCount) {
                return i + 1;
            }
        }
    }
    return formatted.length;
}

export const NumericInput = React.forwardRef<HTMLInputElement, NumericInputProps>(
    (
        {
            value,
            onValueChange,
            allowDecimal = false,
            allowNegative = false,
            placeholder = '0',
            className,
            onBlur,
            onFocus,
            ...props
        },
        forwardedRef,
    ) => {
        const innerRef = React.useRef<HTMLInputElement | null>(null);
        const setRefs = React.useCallback(
            (node: HTMLInputElement | null) => {
                innerRef.current = node;
                if (typeof forwardedRef === 'function') {
                    forwardedRef(node);
                } else if (forwardedRef) {
                    forwardedRef.current = node;
                }
            },
            [forwardedRef],
        );

        const [draft, setDraft] = React.useState<string | null>(null);
        const pendingCaretRef = React.useRef<number | null>(null);

        const canonicalDisplay = formatNumberForDisplay(value, allowDecimal, allowNegative);
        const displayValue = draft !== null ? draft : canonicalDisplay;

        React.useLayoutEffect(() => {
            if (pendingCaretRef.current !== null && innerRef.current) {
                const pos = pendingCaretRef.current;
                pendingCaretRef.current = null;
                try {
                    innerRef.current.setSelectionRange(pos, pos);
                } catch {
                    // Ignore selection errors on unfocused/unsupported inputs
                }
            }
        }, [displayValue]);

        const handleChange = (e: React.ChangeEvent<HTMLInputElement>) => {
            const raw = e.target.value;
            const prevDisplay = displayValue;
            const caret = e.target.selectionStart ?? raw.length;

            // Detect sign
            const isNeg = allowNegative && raw.trimStart().startsWith('-');
            let working = raw;

            if (!allowDecimal) {
                const digitsBeforeCaret = countMeaningfulChars(raw.slice(0, caret));
                const rawDigits = working.replace(/\D/g, '');
                const stripped = rawDigits.replace(/^0+/, '');

                if (stripped === '') {
                    if (isNeg) {
                        setDraft('-');
                        pendingCaretRef.current = 1;
                        onValueChange(0);
                        return;
                    }
                    setDraft(null);
                    pendingCaretRef.current = 0;
                    onValueChange(0);
                    return;
                }

                const leadingZerosRemoved = rawDigits.length - stripped.length;
                const formatted = `${isNeg ? '-' : ''}${addThousandDots(stripped)}`;
                const adjustedCount = Math.max(0, digitsBeforeCaret - leadingZerosRemoved);
                pendingCaretRef.current = caretIndexForCount(formatted, adjustedCount);
                setDraft(null);
                const parsed = Number(stripped) * (isNeg ? -1 : 1);
                onValueChange(Number.isFinite(parsed) ? parsed : 0);
                return;
            }

            // allowDecimal === true
            // Normalize trailing '.' typed by user or pasted decimal '.' into ','
            if (!working.includes(',')) {
                if (working.endsWith('.') && !prevDisplay.endsWith('.')) {
                    working = `${working.slice(0, -1)},`;
                } else if (working.length - prevDisplay.length > 1) {
                    const dotCount = (working.match(/\./g) ?? []).length;
                    if (dotCount === 1) {
                        const [beforeDot, afterDot] = working.split('.');
                        const beforeDigits = beforeDot.replace(/\D/g, '');
                        const afterDigits = afterDot.replace(/\D/g, '');
                        if (beforeDigits === '0' || afterDigits.length !== 3) {
                            working = `${beforeDot},${afterDot}`;
                        }
                    }
                }
            }

            const meaningfulBeforeCaret = countMeaningfulChars(working.slice(0, caret));
            const hasComma = working.includes(',');
            const [rawIntPart, ...restDecParts] = working.split(',');
            const rawIntDigits = rawIntPart.replace(/\D/g, '');
            const decDigits = restDecParts.join('').replace(/\D/g, '');

            if (rawIntDigits === '' && !hasComma) {
                if (isNeg) {
                    setDraft('-');
                    pendingCaretRef.current = 1;
                    onValueChange(0);
                    return;
                }
                setDraft(null);
                pendingCaretRef.current = 0;
                onValueChange(0);
                return;
            }

            const strippedInt = rawIntDigits.replace(/^0+/, '');
            let leadingZerosRemoved = 0;
            let finalIntDigits = strippedInt;

            if (strippedInt === '') {
                // User typed "0", "0,", or ",5"
                finalIntDigits = '0';
                leadingZerosRemoved = Math.max(0, rawIntDigits.length - 1);
            } else {
                leadingZerosRemoved = rawIntDigits.length - strippedInt.length;
            }

            const formattedInt = finalIntDigits === '0' ? '0' : addThousandDots(finalIntDigits);
            const formatted = `${isNeg ? '-' : ''}${formattedInt}${hasComma ? `,${decDigits}` : ''}`;
            const parsed = Number(`${finalIntDigits}${hasComma && decDigits !== '' ? `.${decDigits}` : ''}`) * (isNeg ? -1 : 1);
            const safeNum = Number.isFinite(parsed) ? parsed : 0;

            const canonicalForNext = formatNumberForDisplay(safeNum, true, allowNegative);
            if (formatted !== canonicalForNext) {
                setDraft(formatted);
            } else {
                setDraft(null);
            }

            const adjustedCount = Math.max(0, meaningfulBeforeCaret - leadingZerosRemoved);
            pendingCaretRef.current = caretIndexForCount(formatted, adjustedCount);
            onValueChange(safeNum);
        };

        const handleFocus = (e: React.FocusEvent<HTMLInputElement>) => {
            onFocus?.(e);
        };

        const handleBlur = (e: React.FocusEvent<HTMLInputElement>) => {
            setDraft(null);
            onBlur?.(e);
        };

        return (
            <Input
                ref={setRefs}
                type="text"
                inputMode={allowDecimal ? 'decimal' : 'numeric'}
                autoComplete="off"
                value={displayValue}
                placeholder={placeholder}
                onChange={handleChange}
                onFocus={handleFocus}
                onBlur={handleBlur}
                className={cn('tabular-nums', className)}
                {...props}
            />
        );
    },
);

NumericInput.displayName = 'NumericInput';
