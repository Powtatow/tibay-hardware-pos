import type { ReactNode } from 'react';

export function PageHeader({ eyebrow, title, children }: { eyebrow?: ReactNode; title: string; children?: ReactNode }) {
    return (
        <header className="flex flex-wrap items-end justify-between gap-4">
            <div className="flex flex-col gap-1">
                {eyebrow ? <span className="text-[11px] font-semibold tracking-[0.08em] text-muted-foreground uppercase">{eyebrow}</span> : null}
                <h1 className="text-3xl font-bold">{title}</h1>
            </div>
            {children ? <div className="flex flex-wrap items-center gap-2.5">{children}</div> : null}
        </header>
    );
}
