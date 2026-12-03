import type { Tone } from '@/components/status-chip';

export const transferTone: Record<string, Tone> = { in_transit: 'warn', received: 'ok', cancelled: 'off' };
export const transferLabel: Record<string, string> = { in_transit: 'In transit', received: 'Received', cancelled: 'Cancelled' };
