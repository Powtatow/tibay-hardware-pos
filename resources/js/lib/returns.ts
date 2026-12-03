import type { Tone } from '@/components/status-chip';

export const returnTone: Record<string, Tone> = { waiting: 'warn', approved: 'ok', rejected: 'off' };
export const returnLabel: Record<string, string> = { waiting: 'Waiting for approval', approved: 'Approved', rejected: 'Rejected' };
