import { Link, router, usePage } from '@inertiajs/react';
import type { PropsWithChildren } from 'react';
import { ButtonLink } from '@/components/ui';
import { Brand, Flash, LanguageButton, ThemeButton } from '@/layouts/shared';
import { useText } from '@/lib/i18n';
import { to } from '@/lib/path';
import type { Shared } from '@/types';

/** Public pages, sign-in and first steps. */
export default function PlainLayout({ children }: PropsWithChildren) {
    const { props, component } = usePage<Shared>();
    const { t } = useText();
    const wide = component.startsWith('public/');
    const user = props.auth.user;

    return (
        <div className="flex min-h-dvh flex-col">
            <header className="no-print border-b border-line bg-sheet">
                <div className="mx-auto flex max-w-6xl flex-wrap items-center justify-between gap-x-4 px-4 py-2 sm:px-6">
                    <Link href={to('/')}>
                        <Brand small />
                    </Link>
                    <div className="flex items-center gap-1">
                        <LanguageButton />
                        <ThemeButton />
                        {wide && (
                            <ButtonLink look="plain" href={to(user ? '/dashboard' : '/login')} className="ml-1">
                                {t(user ? 'nav.open_app' : 'auth.login')}
                            </ButtonLink>
                        )}
                        {!wide && user && (
                            <button type="button" className="min-h-11 px-3 font-medium" onClick={() => router.post(to('/logout'))}>
                                {t('nav.logout')}
                            </button>
                        )}
                    </div>
                </div>
            </header>
            <main id="content" className={wide ? 'flex-1' : 'mx-auto w-full max-w-lg flex-1 px-4 py-10 sm:px-6'}>
                <div className={wide ? 'mx-auto max-w-6xl px-4 pt-4 empty:hidden sm:px-6' : ''}>
                    <Flash />
                </div>
                {children}
            </main>
            <footer className="no-print border-t border-line bg-sheet">
                <div className="mx-auto flex max-w-6xl flex-wrap gap-x-6 gap-y-1 px-4 py-6 text-sm sm:px-6">
                    {(['help', 'terms', 'privacy', 'refund', 'disclaimer'] as const).map((slug) => (
                        <Link key={slug} href={to(`/page/${slug}`)} className="inline-flex min-h-9 items-center hover:underline">
                            {t(`page.${slug}`)}
                        </Link>
                    ))}
                    <a href={`mailto:${props.supportEmail}`} className="inline-flex min-h-9 items-center hover:underline">
                        {props.supportEmail}
                    </a>
                    <span className="inline-flex min-h-9 items-center text-soft sm:ml-auto">GeckoX Technology</span>
                </div>
            </footer>
        </div>
    );
}
