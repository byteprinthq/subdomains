import { Button, Card, Dialog, toast } from '@pterodactyl/sdk';
import { useState } from 'react';
import { Status } from '../parts';
import { useWords } from '../words';
import { refresh, type Setup, takeAway } from './api';

/** What stays at the providers when the extension is removed, and the way to take all of it away before. */
export default function Away({ away }: { away: Setup['away'] }) {
    const { t, problem, dir } = useWords();
    const [asking, setAsking] = useState(false);
    const [busy, setBusy] = useState(false);
    const nothing = away.records === 0 && away.names === 0;
    const running = away.names > 0 && away.going === away.names;
    const go = async () => {
        setBusy(true);
        try {
            await takeAway();
            toast.success(t('admin.away_started'));
            setAsking(false);
        } catch (error) {
            toast.error(problem(error));
        } finally {
            setBusy(false);
            void refresh();
        }
    };
    return (
        <Card title={t('admin.away_title')}>
            <div className='subs:flex subs:flex-wrap subs:items-center subs:justify-between subs:gap-4'>
                <div className='subs:grid subs:min-w-0 subs:flex-1 subs:basis-72 subs:gap-2' aria-live='polite'>
                    <p className='subs:text-sm subs:text-muted-foreground'>{t(nothing ? 'admin.away_none' : 'admin.away_text')}</p>
                    {running && <Status tone='wait'>{t('admin.away_left', { count: away.names })}</Status>}
                    {away.stuck.map((one) => (
                        <Status key={`${one.domain} ${one.problem}`} tone={one.problem === 'unsure' ? 'wait' : 'bad'}>
                            {t('admin.away_stuck', { domain: one.domain, count: one.names })} {t(`admin.problem.${one.problem}`)}
                            {one.said && one.problem !== 'unsure' && <span className='subs:break-words'> {t('admin.said', { text: one.said })}</span>}
                        </Status>
                    ))}
                </div>
                {running
                    ? away.stuck.some((one) => one.problem !== 'unsure') && (
                          <Button isSecondary isLoading={busy} onClick={() => void go()}>
                              {t('again')}
                          </Button>
                      )
                    : !nothing && (
                          <Button isSecondary onClick={() => setAsking(true)}>
                              {t('admin.away')}
                          </Button>
                      )}
            </div>
            {asking && (
                <Dialog.Confirm open onClose={() => setAsking(false)} title={t('admin.away_ask')} confirm={t('admin.away')} pending={busy} onConfirmed={() => void go()}>
                    <div dir={dir} className='subs-dialog subs:grid subs:gap-4'>
                        <p className='subs:font-medium subs:tabular-nums'>{t('admin.away_count', { records: away.records, names: away.names })}</p>
                        <p>{t('admin.away_what')}</p>
                        <p className='subs:text-muted-foreground'>{t('admin.away_how')}</p>
                    </div>
                </Dialog.Confirm>
            )}
        </Card>
    );
}
