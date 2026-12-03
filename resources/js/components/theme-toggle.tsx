import { Moon, Sun } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { useAppearance } from '@/hooks/use-appearance';

/** Switches light/dark; the choice is saved. Icons switch by CSS so server and browser render the same HTML. */
export function ThemeToggle() {
    const { updateAppearance } = useAppearance();

    return (
        <Button
            variant="outline"
            size="icon"
            className="size-11"
            aria-label="Switch light or dark mode"
            onClick={() => updateAppearance(document.documentElement.classList.contains('dark') ? 'light' : 'dark')}
        >
            <Moon className="dark:hidden" />
            <Sun className="hidden dark:block" />
        </Button>
    );
}
