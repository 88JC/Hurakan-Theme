interface Preferences {
    sidebar?: 'auto' | 'compact' | 'expanded';
    links?: {label: string; url: string; icon: string}[];
    quick_actions?: string;
    terminal?: string;
    timestamp?: string;
    font_size?: string;
    font_family?: string;
    graphs?: string;
    logo_url?: string;
    notifications?: string;
}

export const preferences: Preferences = JSON.parse(document.getElementById('hk-options')?.textContent || '{}');

const prompts: Record<string, string> = {
    hurakan: '\u001b[38;2;155;168;255m[Hurakan Wings Daemon]\u001b[0m ',
    linux: '\u001b[38;2;155;168;255mhurakan@wings\u001b[38;2;125;211;252m:~\u001b[0m$ ',
    classic: '\u001b[33mcontainer@pterodactyl~\u001b[0m ',
    minimal: '',
};
export const prompt = prompts[preferences.terminal || 'linux'];

const families: Record<string, string> = {
    jetbrains: '"JetBrains Mono", Consolas, monospace',
    fira: '"Fira Code", Consolas, monospace',
    mono: 'ui-monospace, monospace',
};
export const terminalOptions = {
    fontSize: Number(preferences.font_size || 14),
    fontFamily: families[preferences.font_family || 'jetbrains'],
};
