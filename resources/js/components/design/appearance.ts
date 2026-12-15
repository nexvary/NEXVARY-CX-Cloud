// Accept only a known theme when restoring CX preferences in public builds.
export function parseAppearance(raw: string): { theme: string } {
    try {
        const theme: unknown = JSON.parse(raw)?.theme;
        if (theme === 'dark' || theme === 'light') return { theme };
    } catch {
        // Corrupt local settings fall back to the system color preference.
    }
    return { theme: 'system' };
}
