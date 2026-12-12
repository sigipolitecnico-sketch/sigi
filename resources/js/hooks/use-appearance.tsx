import { useCallback, useEffect, useState } from 'react';

export type Appearance = 'light' | 'dark';

const STORAGE_KEY = 'sigi-tema';

function applyTheme(mode: Appearance): void {
    if (typeof document === 'undefined') {
        return;
    }

    document.documentElement.classList.toggle('dark', mode === 'dark');
}

function readStoredTheme(): Appearance {
    if (typeof window === 'undefined') {
        return 'light';
    }

    try {
        return localStorage.getItem(STORAGE_KEY) === 'dark' ? 'dark' : 'light';
    } catch {
        return 'light';
    }
}

export function initializeTheme(): void {
    applyTheme(readStoredTheme());
}

export function useAppearance() {
    const [appearance, setAppearance] = useState<Appearance>(() => readStoredTheme());

    const updateAppearance = useCallback((mode: Appearance) => {
        setAppearance(mode);
        try {
            localStorage.setItem(STORAGE_KEY, mode);
        } catch {
            // Sin persistencia si el navegador restringe almacenamiento
        }
        applyTheme(mode);
    }, []);

    const toggleAppearance = useCallback(() => {
        updateAppearance(appearance === 'dark' ? 'light' : 'dark');
    }, [appearance, updateAppearance]);

    useEffect(() => {
        applyTheme(appearance);
    }, [appearance]);

    return { appearance, updateAppearance, toggleAppearance };
}
