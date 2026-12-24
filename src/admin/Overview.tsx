import { Button, Card, Checkbox, Dialog, Empty, EmptyDescription, EmptyHeader, EmptyTitle, formatDate, Input, PanelLink, Select, toast, useDebouncedCallback } from '@pterodactyl/sdk';
import { useState } from 'react';
import { Address, Loading, Problem, Status } from '../parts';
import { useWords } from '../words';
import { again, type AnyName, claim, type Domain, refresh, removeName, useNames } from './api';

/** Every name on every domain. */
export default function Overview({ domains }: { domains: Domain[] }) {
    const { t, problem, ago } = useWords();
    const [search, setSearch] = useState('');
    const [domain, setDomain] = useState(0);
    const [troubled, setTroubled] = useState(false);
    const [page, setPage] = useState(1);
    const [removing, setRemoving] = useState<AnyName | null>(null);
    const [deciding, setDeciding] = useState<AnyName | null>(null);
    const [trying, setTrying] = useState<number | null>(null);
    const { data, error, isFetching, isPlaceholderData, refetch } = useNames(search, domain || null, troubled, page);
    const look = useDebouncedCallback((text: string) => {
        setSearch(text.trim());
        setPage(1);
    }, 250);

    const tryAgain = async (name: AnyName) => {
        setTrying(name.id);
        try {
            await again(name.id);
        } catch (error) {
            toast.error(problem(error));
        } finally {
            setTrying(null);
            void refresh();
        }
    };

    return (
        <Card title={t('admin.all')} className='subs-all'>
            <div className='subs:grid subs:gap-4'>
                <div className='subs:flex subs:flex-wrap subs:items-center subs:gap-3'>
                    <div className='subs:min-w-0 subs:flex-1 subs:basis-64'>
                        <Input type='search' aria-label={t('admin.search')} placeholder={t('admin.search')} onChange={(event) => look(event.target.value)} />
                    </div>
                    {domains.length > 1 && (
                        <div className='subs:w-full subs:sm:w-60'>
                            <Select
                                value={domain}
                                options={[{ value: 0, label: t('admin.all_domains') }, ...domains.map((one) => ({ value: one.id, label: one.shown }))]}
                                onChange={(id) => {
                                    setDomain(Number(id));
                                    setPage(1);
                                }}
                            />
                        </div>
                    )}
                    <label className='subs:flex subs:min-h-10 subs:cursor-pointer subs:items-center subs:gap-2 subs:text-sm'>
                        <Checkbox
                            checked={troubled}
                            onChange={(on) => {
                                setTroubled(on);
                                setPage(1);
                            }}
                        />
                        {t('admin.troubled')}
                    </label>
                </div>
                {!data && error ? (
                    <Problem text={problem(error)} busy={isFetching} onAgain={() => void refetch()} />
                ) : !data ? (
                    <Loading />
                ) : data.names.length === 0 ? (
                    <Empty size='compact'>
                        <EmptyHeader>
                            <EmptyTitle>{search || troubled || domain ? t('admin.nothing_found') : t('admin.no_names')}</EmptyTitle>
                            <EmptyDescription>{search || troubled || domain ? t('admin.nothing_found_text') : t('admin.no_names_text')}</EmptyDescription>
                        </EmptyHeader>
                    </Empty>
                ) : (
                    <>
                        <ul className='subs-names' data-old={isPlaceholderData || undefined}>
                            {data.names.map((name) => (
                                <li key={name.id} className='subs-name'>
                                    <div className='subs:grid subs:min-w-0 subs:flex-1 subs:basis-72 subs:gap-1'>
                                        <Address text={name.host} shown={name.shown} />
                                        <p className='subs:flex subs:flex-wrap subs:gap-x-3 subs:text-sm subs:text-muted-foreground'>
                                            {name.server_id === null ? (
                                                <span>{t('admin.server_gone', { server: name.server })}</span>
                                            ) : (
                                                <PanelLink className='subs-quiet-link' destination={{ to: '/panel/servers/$id', params: { id: String(name.server_id) } }}>
                                                    <bdi>{name.server}</bdi>
                                                </PanelLink>
                                            )}
                                            {name.address && <bdi className='subs:break-all subs:tabular-nums'>{name.address}</bdi>}
                                            {name.made && <span title={formatDate(name.made, 'yyyy-MM-dd HH:mm')}>{name.user ? t('admin.made_by', { user: name.user, when: ago(name.made) }) : ago(name.made)}</span>}
                                        </p>
                                        {name.state !== 'ready' && (
                                            <Status tone={name.problem === 'unsure' ? 'wait' : name.state === 'problem' ? 'bad' : ['waiting', 'making', 'changing'].includes(name.state) ? 'wait' : 'none'} pulse={!name.problem && ['making', 'changing', 'going'].includes(name.state)}>
                                                {name.problem ? t(`admin.problem.${name.problem}`) : name.state === 'off' ? t('state.off') : t(`state.${name.state}`)}
                                                {name.said && name.problem !== 'unsure' && <span className='subs:break-words'> {t('admin.said', { text: name.said })}</span>}
                                            </Status>
                                        )}
                                    </div>
                                    <div className='subs:flex subs:flex-wrap subs:gap-2'>
                                        {name.problem === 'unsure' && <Button onClick={() => setDeciding(name)}>{t('admin.decide')}</Button>}
                                        {name.problem !== 'unsure' && ['problem', 'waiting', 'going'].includes(name.state) && (
                                            <Button isSecondary isLoading={trying === name.id} onClick={() => void tryAgain(name)}>
                                                {t('again')}
                                            </Button>
                                        )}
                                        <Button isSecondary aria-label={t('remove_one', { name: name.shown })} onClick={() => setRemoving(name)}>
                                            {t('remove')}
                                        </Button>
                                    </div>
                                </li>
                            ))}
                        </ul>
                        <div className='subs:flex subs:flex-wrap subs:items-center subs:justify-between subs:gap-3 subs:text-sm subs:text-muted-foreground'>
                            <span className='subs:tabular-nums'>{t('admin.total', { count: data.total })}</span>
                            {data.pages > 1 && (
                                <div className='subs:flex subs:items-center subs:gap-3'>
                                    <Button isSecondary disabled={page <= 1} onClick={() => setPage(page - 1)}>
                                        {t('admin.previous')}
                                    </Button>
                                    <span className='subs:tabular-nums'>{t('admin.page', { page: data.page, pages: data.pages })}</span>
                                    <Button isSecondary disabled={page >= data.pages} onClick={() => setPage(page + 1)}>
                                        {t('admin.next')}
                                    </Button>
                                </div>
                            )}
                        </div>
                    </>
                )}
            </div>
            {deciding && <Claim name={deciding} onClose={() => setDeciding(null)} />}
            {removing && <Remove name={removing} onClose={() => setRemoving(null)} />}
        </Card>
    );
}

/** Only the owner can know whose this record is. */
function Claim({ name, onClose }: { name: AnyName; onClose: () => void }) {
    const { t, problem, dir } = useWords();
    const [busy, setBusy] = useState<'ours' | 'not_ours' | null>(null);
    const say = async (what: 'ours' | 'not_ours') => {
        setBusy(what);
        try {
            await claim(name.id, what === 'ours');
            onClose();
        } catch (error) {
            toast.error(problem(error));
        } finally {
            setBusy(null);
            void refresh();
        }
    };
    return (
        <Dialog open onClose={onClose} title={t('admin.claim')} preventExternalClose={busy !== null}>
            <div dir={dir} className='subs-dialog subs:grid subs:gap-4'>
                <p className='subs:font-medium subs:break-all'>
                    <bdi>{name.said}</bdi>
                </p>
                <p>{t('admin.claim_text')}</p>
                <p className='subs:text-muted-foreground'>{t('admin.claim_what')}</p>
            </div>
            <Dialog.Footer>
                <Button isSecondary isLoading={busy === 'not_ours'} disabled={busy !== null} onClick={() => void say('not_ours')}>
                    {t('admin.not_ours')}
                </Button>
                <Button isSecondary isLoading={busy === 'ours'} disabled={busy !== null} onClick={() => void say('ours')}>
                    {t('admin.ours')}
                </Button>
            </Dialog.Footer>
        </Dialog>
    );
}

function Remove({ name, onClose }: { name: AnyName; onClose: () => void }) {
    const { t, problem, dir } = useWords();
    const [leave, setLeave] = useState(false);
    const [busy, setBusy] = useState(false);
    const go = async () => {
        setBusy(true);
        try {
            const { later } = await removeName(name.id, leave);
            toast.success(later ? t('removed_later') : t('removed', { name: name.shown }));
            onClose();
        } catch (error) {
            toast.error(problem(error));
        } finally {
            setBusy(false);
            void refresh();
        }
    };
    return (
        <Dialog.Confirm open onClose={onClose} title={t('remove_ask', { name: name.shown })} confirm={t('remove')} pending={busy} onConfirmed={() => void go()}>
            <div dir={dir} className='subs-dialog subs:grid subs:gap-4'>
                <p>{t('remove_text')}</p>
                <Leave checked={leave} onChange={setLeave} />
            </div>
        </Dialog.Confirm>
    );
}

export function Leave({ checked, onChange }: { checked: boolean; onChange: (on: boolean) => void }) {
    const { t } = useWords();
    return (
        <label className='subs-leave subs:flex subs:cursor-pointer subs:items-start subs:gap-3'>
            <Checkbox className='subs:mt-0.5' checked={checked} onChange={onChange} />
            <span>
                <span className='subs:block subs:font-medium'>{t('admin.leave')}</span>
                <span className='subs:text-sm subs:text-muted-foreground'>{t('admin.leave_help')}</span>
            </span>
        </label>
    );
}
