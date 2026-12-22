import { Head } from '@inertiajs/react';
import { useState } from 'react';
import { Form } from '@/components/form';
import { GapBar } from '@/components/gap-bar';
import { VerdictTag } from '@/components/tender';
import { Button, Dialog, Empty, Facts, Notice, Section, Table, Tag, Title, type Tone } from '@/components/ui';
import type { Verdict } from '@/types';

const TONES: Tone[] = ['good', 'gap', 'stop', 'note', 'dull'];
const VERDICTS: Verdict[] = ['LIKELY', 'GAP_LIKELY', 'NEEDS_DOC', 'BLOCKED'];

/** Every shared component in each state, for a developer. The route exists on a local machine only. */
export default function Preview() {
    const [open, setOpen] = useState(false);

    return (
        <>
            <Head title="Components" />
            <Title note="উদাহরণ: every figure here is made up." actions={<Button onClick={() => setOpen(true)}>Dialog</Button>}>
                Components
            </Title>
            <Section title="Gap bar">
                <div className="sheet space-y-4 p-4">
                    <GapBar label="Enough" min="20000000" have="26000000" short={null} status="good" />
                    <GapBar label="Inside a range" min="12000000" max="19200000" have="17500000" short={null} status="between" />
                    <GapBar label="Short" min="6500000" have="4000000" short="2500000" status="gap" note="ITT 14.1(b)" />
                    <GapBar label="Short in years" min="5" have="3" short="2" status="gap" unit="years" />
                    <GapBar label="Unknown" min="6500000" have={null} short={null} status="unknown" />
                    <GapBar label="Small" min="6500000" have="4000000" short="2500000" status="gap" small />
                </div>
            </Section>
            <Section title="Verdicts and tags">
                <div className="flex flex-wrap gap-2">
                    {VERDICTS.map((verdict) => (
                        <VerdictTag key={verdict} verdict={verdict} />
                    ))}
                    {TONES.map((tone) => (
                        <Tag key={tone} tone={tone}>
                            {tone}
                        </Tag>
                    ))}
                </div>
            </Section>
            <Section title="Notices">
                <div className="space-y-2">
                    {TONES.map((tone) => (
                        <Notice key={tone} tone={tone}>
                            {tone}
                        </Notice>
                    ))}
                </div>
            </Section>
            <Section title="Form">
                <Form
                    action="/preview"
                    submit="Save"
                    fields={[
                        { name: 'text', label: 'Text' },
                        { name: 'money', label: 'Money', type: 'money' },
                        { name: 'date', label: 'Date', type: 'date' },
                        { name: 'choice', label: 'Choice', type: 'select', options: [{ value: 'a', label: 'One' }] },
                    ]}
                />
            </Section>
            <Section title="Facts and table">
                <Facts
                    rows={[
                        ['Office', 'Sample'],
                        ['Method', 'OTM'],
                    ]}
                />
                <div className="mt-4">
                    <Table head={['Name', 'Value']} rows={[['One', '1']]} />
                </div>
            </Section>
            <Empty title="Nothing here">An empty list says what to do next.</Empty>
            <Dialog title="Dialog" open={open} onClose={() => setOpen(false)}>
                <p>Escape closes it, and the focus goes back.</p>
            </Dialog>
        </>
    );
}
