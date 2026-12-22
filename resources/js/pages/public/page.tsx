import { Head } from '@inertiajs/react';
import { Fragment } from 'react';
import { useText } from '@/lib/i18n';

/** Plain text with three marks: "## " for a heading, "- " for a list and an empty line between paragraphs. */
export default function ContentPage({ title, body, updated_at }: { title: string; body: string; updated_at: string }) {
    const { t, date } = useText();
    const blocks = body.replace(/\r/g, '').split(/\n{2,}/);

    return (
        <article className="mx-auto max-w-2xl px-4 py-10 sm:px-6">
            <Head title={title} />
            <h1 className="text-3xl">{title}</h1>
            <p className="mt-2 mb-8 text-sm text-soft">{t('page.updated', { date: date(updated_at) })}</p>
            {blocks.map((block, index) => {
                const lines = block.split('\n');
                const heading = lines[0].startsWith('## ') ? lines.shift()!.slice(3) : null;
                const list = lines.length > 0 && lines.every((line) => line.startsWith('- '));

                return (
                    <Fragment key={index}>
                        {heading && <h2 className="mt-8 mb-2 text-xl">{heading}</h2>}
                        {list ? (
                            <ul className="mb-4 list-disc space-y-1.5 pl-6">
                                {lines.map((line) => (
                                    <li key={line}>{line.slice(2)}</li>
                                ))}
                            </ul>
                        ) : (
                            lines.length > 0 && <p className="mb-4 whitespace-pre-line">{lines.join('\n')}</p>
                        )}
                    </Fragment>
                );
            })}
        </article>
    );
}
