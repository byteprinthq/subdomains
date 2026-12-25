import { Button, Card, Dialog, Empty, EmptyContent, EmptyDescription, EmptyHeader, EmptyTitle, PageContentBlock, PageHeading, toast } from '@pterodactyl/sdk';
import { useState } from 'react';
import { Loading, Problem, Status } from '../parts';
import { useGroup, useWords } from '../words';
import { compare, deleteDomain, type Domain, refresh, type Setup, useSetup } from './api';
import Away from './Away';
import Connect from './Connect';
import Overview, { Leave } from './Overview';
import Settings from './Settings';
import Trials from './Trials';
import { useStep } from '../step';

type Opened = { what: 'add' } | { what: 'key' | 'delete' | 'settings'; id: number };

export default function Page() {
    const { t, problem, ready, dir } = useWords();
    // The guide of the dialog is there when it opens, so nothing jumps.
    useGroup('providers', 'cloudflare.one');
    const { data, error, isFetching, refetch } = useSetup();
    const [dialog, setDialog] = useState<Opened | null>(null);
    // The settings of a domain are a step of the browser, a dialog is not.
    const [rules, setRules] = useStep<number | null>(null, (id) => String(id ?? ''), Number, 'domain');
    const opened: Opened | null = rules !== null ? { what: 'settings', id: rules } : dialog;
    const setOpened = (next: Opened) => {
        setDialog(next.what === 'settings' ? null : next);
        if (next.what === 'settings') setRules(next.id);
    };
    const domain = opened && 'id' in opened ? data?.domains.find((one) => one.id === opened.id) : undefined;
    const close = () => (rules !== null ? setRules(null) : setDialog(null));
    const back = (
        <Button isSecondary onClick={close}>
            {t('admin.back')}
        </Button>
    );
    const add = <Button onClick={() => setOpened({ what: 'add' })}>{t('admin.add')}</Button>;

    return (
        <PageContentBlock title={t('title')} className='subs-page'>
            <div dir={dir}>
                <PageHeading title={opened?.what === 'settings' && domain ? domain.shown : t('title')} description={opened?.what === 'settings' && domain ? t('admin.settings_about') : t('admin.about')} actions={opened?.what === 'settings' && domain ? back : data?.domains.length ? add : undefined} />
                {!ready || (!data && !error) ? (
                    <Card>
                        <Loading />
                    </Card>
                ) : !data ? (
                    <Card>
                        <Problem text={problem(error)} busy={isFetching} onAgain={() => void refetch()} />
                    </Card>
                ) : opened?.what === 'settings' && domain ? (
                    <Settings key={domain.id} domain={domain} setup={data} onClose={close} />
                ) : data.domains.length === 0 ? (
                    <Card>
                        <Empty className='subs-none'>
                            <EmptyHeader>
                                <EmptyTitle>{t('admin.none')}</EmptyTitle>
                                <EmptyDescription>{t('admin.none_text')}</EmptyDescription>
                            </EmptyHeader>
                            <EmptyContent>{add}</EmptyContent>
                        </Empty>
                    </Card>
                ) : (
                    <div className='subs-admin subs:grid subs:gap-6'>
                        <Card title={t('admin.domains')}>
                            <ul className='subs-names'>
                                {data.domains.map((one) => (
                                    <DomainRow key={one.id} domain={one} setup={data} onOpen={(what) => setOpened({ what, id: one.id })} />
                                ))}
                            </ul>
                        </Card>
                        <Overview domains={data.domains} />
                        <Away away={data.away} />
                    </div>
                )}
                {data && !(opened?.what === 'settings' && domain) && data.trials.length > 0 && <Trials trials={data.trials} />}
                {data && opened?.what === 'add' && <Connect providers={data.providers} onClose={close} onDone={(made) => void refresh().then(() => setOpened({ what: 'settings', id: made.id }))} />}
                {data && opened?.what === 'key' && domain && <Connect providers={data.providers} domain={domain} onClose={close} onDone={close} />}
                {opened?.what === 'delete' && domain && <Delete domain={domain} onClose={close} />}
            </div>
        </PageContentBlock>
    );
}

function DomainRow({ domain, setup, onOpen }: { domain: Domain; setup: Setup; onOpen: (what: 'key' | 'delete' | 'settings') => void }) {
    const { t, problem, ago } = useWords();
    const [busy, setBusy] = useState(false);
    const look = async () => {
        setBusy(true);
        try {
            await compare(domain.id);
        } catch (error) {
            toast.error(problem(error));
        } finally {
            setBusy(false);
            void refresh();
        }
    };
    const lacking = setup.nodes.filter((node) => node.lacks_address && !domain.rules.targets[node.id] && (domain.rules.nodes.length === 0 || domain.rules.nodes.includes(node.id)));
    return (
        <li className='subs-name subs-domain'>
            <div className='subs:grid subs:min-w-0 subs:flex-1 subs:basis-72 subs:gap-1'>
                <p className='subs:text-base subs:font-semibold subs:break-all'>
                    <bdi>{domain.shown}</bdi>
                </p>
                <p className='subs:flex subs:flex-wrap subs:gap-x-3 subs:text-sm subs:text-muted-foreground'>
                    <span>{setup.providers.find((one) => one.id === domain.provider)?.name}</span>
                    <span className='subs:tabular-nums'>{t('admin.count', { count: domain.names })}</span>
                    {domain.comparing ? <span>{t('admin.comparing')}</span> : domain.checked && <span>{t('admin.checked', { when: ago(domain.checked) })}</span>}
                </p>
                {domain.going ? (
                    <Status tone='none' pulse>{t('admin.going')}</Status>
                ) : domain.problem ? (
                    <Status tone='bad'>
                        {t(`admin.problem.${domain.problem}`)} {domain.said && t('admin.said', { text: domain.said })}
                    </Status>
                ) : domain.note === 'pending' ? (
                    <Status tone='wait'>{t('admin.pending')}</Status>
                ) : domain.note === 'elsewhere' ? (
                    <Status tone='bad'>{t('admin.elsewhere')}</Status>
                ) : !domain.rules.open ? (
                    <Status tone='none'>{t('admin.closed')}</Status>
                ) : domain.troubled > 0 ? (
                    <Status tone='wait'>{t('admin.some_troubled', { count: domain.troubled })}</Status>
                ) : (
                    <Status tone='good'>{t('admin.works')}</Status>
                )}
                {!domain.going && lacking.length > 0 && <Status tone='wait'>{t('admin.lacking', { nodes: lacking.map((node) => node.name).join(', ') })}</Status>}
            </div>
            <div className='subs:flex subs:flex-wrap subs:gap-2'>
                {!domain.going && (
                    <>
                        <Button isSecondary isLoading={busy} onClick={() => void look()}>
                            {t('admin.compare')}
                        </Button>
                        <Button isSecondary aria-label={t('admin.key_of', { domain: domain.shown })} onClick={() => onOpen('key')}>
                            {t('admin.key')}
                        </Button>
                    </>
                )}
                <Button isSecondary aria-label={t('remove_one', { name: domain.shown })} onClick={() => onOpen('delete')}>
                    {t('remove')}
                </Button>
                {!domain.going && (
                    <Button aria-label={t('admin.settings_of', { domain: domain.shown })} onClick={() => onOpen('settings')}>
                        {t('admin.settings')}
                    </Button>
                )}
            </div>
        </li>
    );
}

function Delete({ domain, onClose }: { domain: Domain; onClose: () => void }) {
    const { t, problem, dir } = useWords();
    const [leave, setLeave] = useState(false);
    const [busy, setBusy] = useState(false);
    const go = async () => {
        setBusy(true);
        try {
            const { later } = await deleteDomain(domain.id, leave);
            toast.success(later ? t('admin.going') : t('removed', { name: domain.shown }));
            onClose();
        } catch (error) {
            toast.error(problem(error));
        } finally {
            setBusy(false);
            void refresh();
        }
    };
    return (
        <Dialog.Confirm open onClose={onClose} title={t('remove_ask', { name: domain.shown })} confirm={t('remove')} pending={busy} onConfirmed={() => void go()}>
            <div dir={dir} className='subs-dialog subs:grid subs:gap-4'>
                <p>{domain.names > 0 ? t('admin.delete_text', { count: domain.names }) : t('admin.delete_empty')}</p>
                {domain.names > 0 && <Leave checked={leave} onChange={setLeave} />}
            </div>
        </Dialog.Confirm>
    );
}
