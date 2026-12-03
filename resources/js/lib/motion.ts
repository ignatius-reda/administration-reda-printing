import type { Transition } from 'motion/react';

/**
 * Apple HIG-calibrated spring presets from design-core-v1.
 * Critically damped (bounce: 0) for calm, precise UI transitions;
 * gentle bounce only where physical momentum is expected.
 */
export const springs = {
    snappy: {
        type: 'spring',
        visualDuration: 0.24,
        bounce: 0,
    } satisfies Transition,
    smooth: {
        type: 'spring',
        visualDuration: 0.34,
        bounce: 0,
    } satisfies Transition,
    tactile: {
        type: 'spring',
        visualDuration: 0.32,
        bounce: 0.18,
    } satisfies Transition,
} as const;
