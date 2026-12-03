import { useState } from 'react';
import { peso } from '@/lib/format';

export type Series = { id: number; name: string; color: string };
export type Point = { label: string; full: string; byBranch: Record<string, number> };

const W = 800, TOP = 16, H = 200, X0 = 52, X1 = 790;

/** Hand-made SVG line chart with a hover readout (no chart library). */
export function LineChart({ points, series }: { points: Point[]; series: Series[] }) {
    const [hi, setHi] = useState(points.length - 1);
    const max = Math.max(1, ...points.flatMap((p) => series.map((s) => p.byBranch[s.id] ?? 0)));
    const step = 10 ** Math.floor(Math.log10(max)) * (max / 10 ** Math.floor(Math.log10(max)) > 5 ? 2 : 1);
    const top = Math.ceil(max / step) * step;
    const ticks = Array.from({ length: Math.round(top / step) + 1 }, (_, i) => i * step);
    const dx = (X1 - X0) / Math.max(1, points.length - 1);
    const x = (i: number) => X0 + i * dx;
    const y = (v: number) => TOP + (1 - v / top) * H;
    const line = (s: Series) => points.map((p, i) => `${i ? 'L' : 'M'}${x(i).toFixed(1)} ${y(p.byBranch[s.id] ?? 0).toFixed(1)}`).join(' ');
    const sel = points[hi];
    const short = (c: number) => (c >= 100000 ? `₱${Math.round(c / 100000)}k` : peso(c).replace('.00', ''));

    return (
        <div className="flex flex-col gap-3.5">
            <div className="flex flex-wrap gap-6">
                <div className="flex min-w-28 flex-col gap-0.5">
                    <span className="text-[11px] font-semibold tracking-[0.08em] text-muted-foreground uppercase">{sel.full}</span>
                    <span className="font-display text-[22px] font-bold tabular">{peso(series.reduce((t, s) => t + (sel.byBranch[s.id] ?? 0), 0))}</span>
                </div>
                {series.map((s) => (
                    <div key={s.id} className="flex min-w-24 flex-col gap-0.5">
                        <span className="inline-flex items-center gap-1.5 text-xs font-semibold text-ink-2"><span className="h-1 w-4 rounded-full" style={{ background: s.color }} />{s.name}</span>
                        <span className="font-display text-[22px] font-bold tabular">{peso(sel.byBranch[s.id] ?? 0)}</span>
                    </div>
                ))}
            </div>
            <div className="overflow-x-auto">
                <svg viewBox={`0 0 ${W} 250`} role="img" aria-label="Daily sales per branch, last 14 days" className="block h-auto w-full min-w-[560px]">
                    {ticks.map((t) => (
                        <g key={t}>
                            <line x1={X0} x2={X1} y1={y(t)} y2={y(t)} style={{ stroke: t === 0 ? 'var(--input)' : 'var(--grid)' }} />
                            <text x={X0 - 8} y={y(t) + 4} textAnchor="end" style={{ fill: 'var(--muted-foreground)', font: '11px Inter, sans-serif' }}>{short(t)}</text>
                        </g>
                    ))}
                    {series.map((s, n) => (
                        <path key={`a${s.id}`} d={`${line(s)} L${x(points.length - 1)} ${TOP + H} L${X0} ${TOP + H} Z`} style={{ fill: s.color, opacity: n === 0 ? 0.07 : 0.14 }} />
                    ))}
                    <line x1={x(hi)} x2={x(hi)} y1={TOP} y2={TOP + H} style={{ stroke: 'var(--input)', strokeWidth: 1.5, strokeDasharray: '4 4' }} />
                    {series.map((s) => (
                        <path key={`l${s.id}`} d={line(s)} style={{ fill: 'none', stroke: s.color, strokeWidth: 2.5, strokeLinejoin: 'round', strokeLinecap: 'round' }} />
                    ))}
                    {series.map((s) => (
                        <circle key={`c${s.id}`} cx={x(hi)} cy={y(sel.byBranch[s.id] ?? 0)} r={5.5} style={{ fill: 'var(--card)', stroke: s.color, strokeWidth: 2.5 }} />
                    ))}
                    {points.map((p, i) => (
                        <g key={p.label + i}>
                            <text x={x(i)} y={240} textAnchor="middle" style={{ fill: i === hi ? 'var(--foreground)' : 'var(--muted-foreground)', font: `${i === hi ? 700 : 400} 11px Inter, sans-serif` }}>{p.label}</text>
                            <rect x={x(i) - dx / 2} y={8} width={dx} height={240} fill="transparent" className="cursor-pointer" onMouseEnter={() => setHi(i)} onClick={() => setHi(i)} />
                        </g>
                    ))}
                </svg>
            </div>
        </div>
    );
}
