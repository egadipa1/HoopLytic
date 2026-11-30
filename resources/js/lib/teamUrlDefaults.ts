import { router } from '@inertiajs/vue3';
import type { Team } from '@/types';
import { setUrlDefaults } from '@/wayfinder';

let activeTeamSlug: string | undefined;

function syncTeamSlugFromPage(pageProps: unknown): void {
    const props = pageProps as { currentTeam?: Team | null } | undefined;
    activeTeamSlug = props?.currentTeam?.slug || undefined;
}

export function initializeTeamUrlDefaults(): void {
    if (typeof document !== 'undefined') {
        const appElement = document.getElementById('app');
        const initialPage = appElement?.dataset.page;

        if (initialPage) {
            try {
                const parsed = JSON.parse(initialPage) as {
                    props?: unknown;
                };
                syncTeamSlugFromPage(parsed.props);
            } catch {
                // Ignore invalid initial page JSON
            }
        }
    }

    setUrlDefaults(() =>
        activeTeamSlug ? { current_team: activeTeamSlug } : {},
    );

    router.on('navigate', (event) => {
        const detail = (event as CustomEvent).detail as
            | { page?: { props?: unknown } }
            | undefined;
        syncTeamSlugFromPage(detail?.page?.props);
    });

    router.on('success', (event) => {
        const detail = (event as CustomEvent).detail as
            | { page?: { props?: unknown } }
            | undefined;
        syncTeamSlugFromPage(detail?.page?.props);
    });
}
