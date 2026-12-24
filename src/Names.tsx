import { Button, Dialog, Select, toast } from '@pterodactyl/sdk';
import { useState } from 'react';
import { type Allocation, move, type Name, type Overview, refresh, remove, useAnswers } from './api';
import { Field, Friends, Status } from './parts';
import { useWords } from './words';

export function NameStatus({ uuid, name }: { uuid: string; name: Name }) {
    const { t } = useWords();
    const { data: answers } = useAnswers(uuid, name);
    if (name.state === 'going') return <Status tone='none' pulse>{t('state.going')}</Status>;
    if (name.state === 'off') return <Status tone='none'>{t('state.off')}</Status>;
    if (name.state === 'making' || name.state === 'changing') return <Status tone='wait' pulse>{t(`state.${name.state}`)}</Status>;
    if (name.state === 'waiting') return <Status tone='wait' pulse>{t('state.waiting')}</Status>;
    if (name.state === 'problem') return <Status tone='bad'>{t(`state.${name.problem ?? 'owner'}`)}</Status>;
    if (answers === 'yes') return <Status tone='good'>{t('state.yes')}</Status>;
    if (answers === 'not_yet') return <Status tone='wait' pulse>{t('state.not_yet')}</Status>;
    if (answers === 'late') return <Status tone='wait'>{t('state.late')}</Status>;
    if (answers === 'unknown') return <Status tone='none'>{t('state.unknown')}</Status>;
    return <Status tone='none' pulse>{t('state.checking')}</Status>;
}

/** The name, and while it can be used, what friends type. */
export function NameHead({ name, game }: { name: Name; game: string }) {
    return (
        <>
            <p className='subs-title'>
                <bdi>{name.shown}</bdi>
            </p>
            {['ready', 'changing', 'waiting'].includes(name.state) && <Friends join={name.join} host={name.host} shown={name.shown} game={game} />}
        </>
    );
}

export default function Names({ uuid, data }: { uuid: string; data: Overview }) {
    const { t } = useWords();
    const [opened, setOpened] = useState<{ what: 'move' | 'remove'; name: Name } | null>(null);
    return (
        <>
            <ul className='subs-names'>
                {data.names.map((name) => (
                    <li key={name.id} className='subs-name'>
                        <div className='subs:grid subs:min-w-0 subs:flex-1 subs:basis-72 subs:gap-1'>
                            <NameHead name={name} game={data.kind.name} />
                            <NameStatus uuid={uuid} name={name} />
                            {name.address && data.allocations.length > 0 && (
                                <p className='subs:text-sm subs:text-muted-foreground'>
                                    {name.allocation === null ? t('to_main') : t('to')} <bdi className='subs:break-all subs:tabular-nums'>{name.address}</bdi>
                                </p>
                            )}
                        </div>
                        {name.state !== 'going' && (
                            <div className='subs:flex subs:flex-wrap subs:gap-2'>
                                {data.can.update && data.allocations.length > 1 && (
                                    <Button isSecondary onClick={() => setOpened({ what: 'move', name })} aria-label={t('move_one', { name: name.shown })}>
                                        {t('move')}
                                    </Button>
                                )}
                                {data.can.delete && (
                                    <Button isSecondary onClick={() => setOpened({ what: 'remove', name })} aria-label={t('remove_one', { name: name.shown })}>
                                        {t('remove')}
                                    </Button>
                                )}
                            </div>
                        )}
                    </li>
                ))}
            </ul>
            {opened?.what === 'move' && <Move uuid={uuid} name={opened.name} allocations={data.allocations} onClose={() => setOpened(null)} />}
            {opened?.what === 'remove' && <Remove uuid={uuid} name={opened.name} onClose={() => setOpened(null)} />}
        </>
    );
}

export function AllocationSelect({ id, value, allocations, onChange }: { id: string; value: number | null; allocations: Allocation[]; onChange: (value: number | null) => void }) {
    const { t } = useWords();
    const main = allocations.find((one) => one.main);
    return (
        <Select
            id={id}
            value={value ?? 0}
            aria-describedby={`${id}-help`}
            options={[{ value: 0, label: t('main', { address: main?.address ?? '' }) }, ...allocations.filter((one) => !one.main || one.id === value).map((one) => ({ value: one.id, label: one.address }))]}
            onChange={(one) => onChange(Number(one) || null)}
        />
    );
}

function Move({ uuid, name, allocations, onClose }: { uuid: string; name: Name; allocations: Allocation[]; onClose: () => void }) {
    const { t, problem, dir } = useWords();
    const [to, setTo] = useState(name.allocation);
    const [busy, setBusy] = useState(false);
    const save = async () => {
        setBusy(true);
        try {
            await move(uuid, name.id, to);
            toast.success(t('moved'));
            onClose();
        } catch (error) {
            toast.error(problem(error));
        } finally {
            setBusy(false);
            void refresh(uuid);
        }
    };
    return (
        <Dialog open onClose={onClose} title={name.shown} preventExternalClose={busy}>
            <div dir={dir} className='subs-dialog'>
                <Field id='subs-move' label={t('leads_to')} help={t(to === null ? 'main_help' : 'own_help')}>
                    <AllocationSelect id='subs-move' value={to} allocations={allocations} onChange={setTo} />
                </Field>
            </div>
            <Dialog.Footer>
                <Button isSecondary disabled={busy} onClick={onClose}>
                    {t('cancel')}
                </Button>
                <Button isLoading={busy} disabled={to === name.allocation} onClick={() => void save()}>
                    {t('save')}
                </Button>
            </Dialog.Footer>
        </Dialog>
    );
}

function Remove({ uuid, name, onClose }: { uuid: string; name: Name; onClose: () => void }) {
    const { t, problem, dir } = useWords();
    const [busy, setBusy] = useState(false);
    const go = async () => {
        setBusy(true);
        try {
            await remove(uuid, name.id);
            toast.success(t('removed_later'));
            onClose();
        } catch (error) {
            toast.error(problem(error));
        } finally {
            setBusy(false);
            void refresh(uuid);
        }
    };
    return (
        <Dialog.Confirm open onClose={onClose} title={t('remove_ask', { name: name.shown })} confirm={t('remove')} pending={busy} onConfirmed={() => void go()}>
            <p dir={dir} className='subs-dialog'>{t('remove_text')}</p>
        </Dialog.Confirm>
    );
}
