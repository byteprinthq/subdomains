import { Button, Card, httpErrorToHuman, Input, NumberInput, Select, Switch, TextArea, toast, useNavigationBlocker } from '@pterodactyl/sdk';
import { type ReactNode, useState } from 'react';
import { Field } from '../parts';
import { refusalOf, useWords } from '../words';
import { changeDomain, type Domain, refresh, type Rules, type Setup } from './api';
import { freely, letGo, sure } from '../step';

/** What people may do with one domain. Opened with values that work. */
export default function Settings({ domain, setup, onClose }: { domain: Domain; setup: Setup; onClose: () => void }) {
    const { t, problem } = useWords();
    const [rules, setRules] = useState<Rules>(domain.rules);
    const [words, setWords] = useState(domain.rules.blocked.join('\n'));
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [busy, setBusy] = useState(false);
    const set = (more: Partial<Rules>) => setRules((before) => ({ ...before, ...more }));
    const now: Rules = { ...rules, blocked: words.split('\n').map((word) => word.trim()).filter(Boolean) };
    const isChanged = JSON.stringify(now) !== JSON.stringify(domain.rules);
    useNavigationBlocker(() => isChanged && !busy && !freely(), { confirm: sure(t('leave_page')) });
    const nodes = setup.nodes.filter((node) => rules.nodes.length === 0 || rules.nodes.includes(node.id));

    const save = async () => {
        setBusy(true);
        setErrors({});
        try {
            await changeDomain(domain.id, { rules: now });
            toast.success(t('admin.saved'));
            await refresh();
            letGo();
            onClose();
        } catch (error) {
            const found = (error as { response?: { data?: { errors?: { detail?: string; meta?: { source_field?: string } }[] } } }).response?.data?.errors ?? [];
            const named = Object.fromEntries(found.filter((one) => one.meta?.source_field).map((one) => [String(one.meta?.source_field).replace('rules.', ''), one.detail ?? '']));
            setErrors(named);
            toast.error(refusalOf(error) ? problem(error) : Object.keys(named).length ? t('admin.look') : httpErrorToHuman(error));
        } finally {
            setBusy(false);
        }
    };
    const number = (key: 'limit' | 'min' | 'max' | 'ttl', label: string, help: string | undefined, min: number, max: number): ReactNode => (
        <Field id={`subs-s-${key}`} label={label} help={help} error={errors[key]}>
            <NumberInput id={`subs-s-${key}`} value={rules[key]} min={min} max={max} $hasError={!!errors[key]} aria-describedby={`subs-s-${key}-help`} onValueChange={(value) => set({ [key]: value ?? min })} />
        </Field>
    );

    return (
        <div className='subs-settings subs-in subs:grid subs:gap-6'>
            <Card title={t('admin.who')}>
                <div className='subs:grid subs:gap-5 subs:md:grid-cols-2'>
                    <div className='subs:md:col-span-2'>
                        <Switch checked={rules.open} label={t('admin.open')} description={t('admin.open_help')} controlPosition='end' onChange={(open) => set({ open })} />
                    </div>
                    <Field id='subs-s-eggs' label={t('admin.eggs')} help={t('admin.eggs_help')}>
                        <Select id='subs-s-eggs' multiple value={rules.eggs} placeholder={t('admin.all_eggs')} options={setup.eggs.map((egg) => ({ value: egg.id, label: egg.name }))} aria-describedby='subs-s-eggs-help' onChange={(eggs) => set({ eggs: eggs.map(Number) })} />
                    </Field>
                    <Field id='subs-s-nodes' label={t('admin.nodes')} help={t('admin.nodes_help')}>
                        <Select id='subs-s-nodes' multiple value={rules.nodes} placeholder={t('admin.all_nodes')} options={setup.nodes.map((node) => ({ value: node.id, label: node.name }))} aria-describedby='subs-s-nodes-help' onChange={(list) => set({ nodes: list.map(Number) })} />
                    </Field>
                    {number('limit', t('admin.limit'), t('admin.limit_help'), 0, 100)}
                </div>
            </Card>
            <Card title={t('admin.names_rules')}>
                <div className='subs:grid subs:gap-5 subs:md:grid-cols-2'>
                    {number('min', t('admin.min'), undefined, 1, 63)}
                    {number('max', t('admin.max'), undefined, 1, 63)}
                    <div className='subs:grid subs:gap-5 subs:md:col-span-2'>
                        <Switch checked={rules.international} label={t('admin.international')} description={t('admin.international_help')} controlPosition='end' onChange={(international) => set({ international })} />
                        <Switch checked={rules.ready} label={t('admin.ready')} description={t('admin.ready_help', { words: setup.ready.slice(0, 12).join(', '), count: setup.ready.length })} controlPosition='end' onChange={(ready) => set({ ready })} />
                    </div>
                    <Field id='subs-s-blocked' label={t('admin.blocked')} help={t('admin.blocked_help')} error={errors.blocked}>
                        <TextArea id='subs-s-blocked' dir='auto' rows={5} value={words} aria-describedby='subs-s-blocked-help' onChange={(event) => setWords(event.target.value)} />
                    </Field>
                    <Field id='subs-s-pattern' label={t('admin.pattern')} help={t('admin.pattern_help')} error={errors.pattern}>
                        <Input id='subs-s-pattern' dir='ltr' value={rules.pattern} placeholder='[a-z]+[0-9]*' spellCheck={false} $hasError={!!errors.pattern} aria-describedby='subs-s-pattern-help' onChange={(event) => set({ pattern: event.target.value })} />
                    </Field>
                </div>
            </Card>
            <Card title={t('admin.records')}>
                <div className='subs:grid subs:gap-5 subs:md:grid-cols-2'>
                    {nodes.map((node) => (
                        <Field key={node.id} id={`subs-s-node-${node.id}`} label={t('admin.target', { node: node.name })} help={node.lacks_address ? t('admin.target_needed') : t('admin.target_help')} error={errors[`targets.${node.id}`]}>
                            <Input
                                id={`subs-s-node-${node.id}`}
                                dir='ltr'
                                value={rules.targets[node.id] ?? ''}
                                placeholder='node1.example.com'
                                autoComplete='off'
                                spellCheck={false}
                                $hasError={!!errors[`targets.${node.id}`]}
                                aria-describedby={`subs-s-node-${node.id}-help`}
                                onChange={(event) => {
                                    const { [node.id]: _, ...targets } = rules.targets;
                                    set({ targets: event.target.value === '' ? targets : { ...targets, [node.id]: event.target.value } });
                                }}
                            />
                        </Field>
                    ))}
                    {number('ttl', t('admin.ttl'), t('admin.ttl_help', { least: Math.max(60, domain.least) }), Math.max(60, domain.least), 86400)}
                    <div className='subs:md:col-span-2'>
                        <Switch checked={rules.suspended} label={t('admin.suspended')} description={t('admin.suspended_help')} controlPosition='end' onChange={(suspended) => set({ suspended })} />
                    </div>
                </div>
            </Card>
            <div className='subs-save' data-changed={isChanged || undefined}>
                <Button isSecondary disabled={busy} onClick={onClose}>
                    {isChanged ? t('admin.discard') : t('admin.back')}
                </Button>
                <Button isLoading={busy} disabled={!isChanged} onClick={() => void save()}>
                    {t('save')}
                </Button>
            </div>
        </div>
    );
}
