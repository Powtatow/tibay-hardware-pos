import { StatusChip } from '@/components/status-chip';
import { peso } from '@/lib/format';

export type Movement = { id: number; type: string; amount: number; reason: string; paid_to: string | null; status: string; by: string; branch: string | null; at: string; has_photo: boolean; decision_note: string | null; user_id: number };

/** Exact / Short / Over chip for a shift result (null = still open). */
export function Difference({ value }: { value: number | null }) {
    if (value === null) return <StatusChip tone="info">Open</StatusChip>;
    if (value === 0) return <StatusChip tone="ok">Exact</StatusChip>;
    return value < 0 ? <StatusChip tone="bad">Short {peso(-value)}</StatusChip> : <StatusChip tone="warn">Over {peso(value)}</StatusChip>;
}
