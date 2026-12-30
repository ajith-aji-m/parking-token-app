import { SVGAttributes } from 'react';

/** A simple "P" parking sign. */
export default function AppLogoIcon(props: SVGAttributes<SVGElement>) {
    return (
        <svg {...props} viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
            <path d="M7 3h6.5a5.5 5.5 0 0 1 0 11H10.5v7H7V3Zm3.5 3.2v4.6h3a2.3 2.3 0 0 0 0-4.6h-3Z" />
        </svg>
    );
}
