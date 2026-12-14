import type { CSSProperties } from 'react';

/**
 * The dashboards are light-only, but dialogs render in a portal outside the layout, so they
 * would pick up the app's dark theme and lose the font. These pin them to light.
 */
export const DIALOG_FONT = "'Afacad', ui-sans-serif, system-ui, sans-serif";

export const DIALOG_STYLE = {
    fontFamily: DIALOG_FONT,
    colorScheme: 'light',
    '--background': '#ffffff',
    '--foreground': '#000000',
    '--accent': '#f5f5f5',
    '--accent-foreground': '#171717',
    '--muted-foreground': '#737373',
    '--border': '#d4d4d4',
    '--ring': '#15325a',
} as CSSProperties;

/** Base classes for every accounts dialog; add layout and width where it is used. */
export const DIALOG_CLASS =
    'gap-0 overflow-hidden rounded-2xl border-neutral-300 bg-white p-0 text-black';
