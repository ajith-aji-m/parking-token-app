import { SVGAttributes } from 'react';

/** The parking P with an orange dot for the token. The P takes the text colour. */
export default function AppLogoIcon(props: SVGAttributes<SVGElement>) {
    return (
        <svg {...props} viewBox="0 0 48 48" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
            <path
                d="M17 36V12h9.5a8 8 0 0 1 0 16H17"
                fill="none"
                stroke="currentColor"
                strokeWidth="6"
                strokeLinecap="round"
                strokeLinejoin="round"
            />
            <circle cx="26.5" cy="20" r="3.2" fill="var(--brand-orange)" />
        </svg>
    );
}
