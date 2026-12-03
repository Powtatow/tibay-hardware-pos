import type { SVGAttributes } from 'react';

/** Hex-bolt mark. */
export default function AppLogoIcon(props: SVGAttributes<SVGElement>) {
    return (
        <svg {...props} viewBox="0 0 30 30" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
            <path d="M15 2 L26 8.5 V21.5 L15 28 L4 21.5 V8.5 Z" fill="currentColor" />
            <circle cx="15" cy="15" r="5" fill="var(--sidebar)" />
        </svg>
    );
}
