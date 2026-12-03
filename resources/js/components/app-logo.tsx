import { usePage } from '@inertiajs/react';
import AppLogoIcon from '@/components/app-logo-icon';

export default function AppLogo() {
    const { auth } = usePage().props;

    return (
        <>
            <AppLogoIcon className="size-8 shrink-0 text-safety" />
            <div className="ml-1 grid flex-1 text-left leading-tight">
                <span className="truncate font-display text-base font-extrabold tracking-[0.06em] text-white">TIBAY</span>
                <span className="truncate text-[11px] tracking-[0.08em] text-sidebar-foreground/70 uppercase">
                    {auth.branchName ?? 'Hardware POS'}
                </span>
            </div>
        </>
    );
}
