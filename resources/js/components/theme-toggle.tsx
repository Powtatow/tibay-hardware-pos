import { Moon, Sun } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { useAppearance } from '@/hooks/use-appearance';

/** Switches light/dark; the choice is saved (starter kit appearance setting). */
export function ThemeToggle() {
    const { resolvedAppearance, updateAppearance } = useAppearance();
    const dark = resolvedAppearance === 'dark';

    return (
        <Button
            variant="outline"
            size="icon"
            className="size-11"
            aria-label={dark ? 'Switch to light mode' : 'Switch to dark mode'}
            onClick={() => updateAppearance(dark ? 'light' : 'dark')}
        >
            {dark ? <Sun /> : <Moon />}
        </Button>
    );
}
