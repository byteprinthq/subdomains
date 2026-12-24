import { Button, Input, Select, toast, useDebouncedCallback } from '@pterodactyl/sdk';
import { type FormEvent, useState } from 'react';
import { create, type Overview, refresh, useFree } from './api';
import { AllocationSelect } from './Names';
import { Field, Status } from './parts';
import { refusalOf, useWords } from './words';

/** Type a name, see at once whether it is free, make it. */
export default function Create({ uuid, data }: { uuid: string; data: Overview }) {
    const { t, problem } = useWords();
    const open = data.domains.filter((one) => one.left !== 0);
    const [chosen, setChosen] = useState<number>();
    const domain = open.find((one) => one.id === chosen) ?? open[0];
    const [name, setName] = useState('');
    const [asked, setAsked] = useState('');
    const [allocation, setAllocation] = useState<number | null>(null);
    const [busy, setBusy] = useState(false);
    const ask = useDebouncedCallback((text: string) => setAsked(text), 350);
    const typed = name.trim().toLowerCase();
    const { data: free, error, isFetching } = useFree(uuid, domain?.id, asked);

    if (!domain) return null;

    const isSettled = typed === asked && !isFetching;
    const refused = isSettled && typed !== '' && error;
    const submit = async (event: FormEvent) => {
        event.preventDefault();
        if (busy || typed === '') return;
        setBusy(true);
        try {
            await create(uuid, { domain: domain.id, name: typed, allocation });
            setName('');
            setAsked('');
            setAllocation(null);
            toast.success(t('created', { name: `${typed}.${domain.shown}` }));
        } catch (error) {
            toast.error(problem(error));
        } finally {
            setBusy(false);
            void refresh(uuid);
        }
    };

    return (
        <form className='subs-create subs:grid subs:gap-5' onSubmit={(event) => void submit(event)}>
            <div className='subs:grid subs:gap-1.5'>
                <label htmlFor='subs-name' className='subs:text-sm subs:font-medium'>
                    {t('name')}
                </label>
                {/* An address reads from left to right in every language. */}
                <div dir='ltr' className='subs-typed'>
                    <Input
                        id='subs-name'
                        value={name}
                        maxLength={domain.max}
                        autoComplete='off'
                        autoCapitalize='none'
                        spellCheck={false}
                        placeholder={t('example')}
                        $hasError={!!refused}
                        aria-invalid={!!refused}
                        aria-describedby='subs-name-help'
                        onChange={(event) => {
                            setName(event.target.value);
                            ask(event.target.value.trim().toLowerCase());
                        }}
                    />
                    {open.length > 1 ? (
                        <Select id='subs-domain' value={domain.id} options={open.map((one) => ({ value: one.id, label: `.${one.shown}`, textLabel: one.shown }))} onChange={(id) => setChosen(Number(id))} />
                    ) : (
                        <span className='subs-suffix'>.{domain.shown}</span>
                    )}
                </div>
                <div id='subs-name-help' aria-live='polite' className='subs:min-h-6'>
                    {typed === '' ? (
                        <p className='subs:text-sm subs:text-muted-foreground'>{domain.international ? t('rules_open', { min: domain.min, max: domain.max }) : t('rules', { min: domain.min, max: domain.max })}</p>
                    ) : !isSettled ? (
                        <Status tone='none' pulse>{t('looking')}</Status>
                    ) : error ? (
                        <Status tone='bad'>{refusalOf(error) ? problem(error) : t('free_unknown')}</Status>
                    ) : free?.free ? (
                        <Status tone='good'>{t('free')}</Status>
                    ) : (
                        <Status tone='none'>{t('free_unknown')}</Status>
                    )}
                    {typed !== '' && typed !== name.trim() && (
                        <p className='subs:text-sm subs:text-muted-foreground'>
                            {t('small')} <bdi className='subs:font-medium subs:text-foreground'>{typed}</bdi>
                        </p>
                    )}
                </div>
            </div>
            {data.allocations.length > 1 && (
                <Field id='subs-to' label={t('leads_to')} help={t(allocation === null ? 'main_help' : 'own_help')}>
                    <div className='subs:max-w-md'>
                        <AllocationSelect id='subs-to' value={allocation} allocations={data.allocations} onChange={setAllocation} />
                    </div>
                </Field>
            )}
            <div className='subs:flex subs:flex-wrap subs:items-center subs:gap-x-4 subs:gap-y-3'>
                <Button type='submit' className='subs:min-h-10' isLoading={busy} disabled={typed === '' || !!refused}>
                    {t('create')}
                </Button>
                <p className='subs-port subs:min-w-0 subs:flex-1 subs:basis-64 subs:text-sm subs:text-muted-foreground'>{data.kind.finds_port ? t('no_port', { game: data.kind.name }) : data.kind.name ? t('port_game', { game: data.kind.name }) : t('port')}</p>
            </div>
        </form>
    );
}
