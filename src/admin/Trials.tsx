import { Button, Card, toast } from '@pterodactyl/sdk';
import { useState } from 'react';
import { Status } from '../parts';
import { useWords } from '../words';
import { clearTrial, forgetTrial, refresh, type Trial } from './api';

/** Records of tests the provider did not let us take away again. */
export default function Trials({ trials }: { trials: Trial[] }) {
    const { t, problem } = useWords();
    const [busy, setBusy] = useState<string | null>(null);
    const go = async (trial: Trial, what: 'again' | 'forget') => {
        setBusy(`${what} ${trial.id}`);
        try {
            if (what === 'again') await clearTrial(trial.id);
            else {
                await forgetTrial(trial.id);
                toast.success(t('admin.trial_gone'));
            }
        } catch (error) {
            toast.error(problem(error));
        } finally {
            setBusy(null);
            void refresh();
        }
    };
    return (
        <Card title={t('admin.trials')} className='subs-trials'>
            <div className='subs:grid subs:gap-4'>
                <p className='subs:text-sm subs:text-muted-foreground'>{t('admin.trials_text')}</p>
                <ul className='subs-names'>
                    {trials.map((trial) => (
                        <li key={trial.id} className='subs-name'>
                            <div className='subs:grid subs:min-w-0 subs:flex-1 subs:basis-72 subs:gap-1'>
                                <p className='subs:font-semibold subs:break-all'>
                                    <bdi>{trial.host}</bdi>
                                </p>
                                <Status tone='wait' pulse={trial.problem === 'trying'}>
                                    <bdi>{trial.provider}</bdi>: {trial.problem === 'rights' ? t('admin.lacks.remove') : t(`admin.problem.${trial.problem}`)}
                                    {trial.said && <span className='subs:break-words'> {t('admin.said', { text: trial.said })}</span>}
                                </Status>
                            </div>
                            <div className='subs:flex subs:flex-wrap subs:gap-2'>
                                <Button isSecondary disabled={busy !== null} isLoading={busy === `forget ${trial.id}`} onClick={() => void go(trial, 'forget')}>
                                    {t('admin.trial_done')}
                                </Button>
                                <Button disabled={busy !== null || trial.problem === 'trying'} isLoading={busy === `again ${trial.id}`} onClick={() => void go(trial, 'again')}>
                                    {t('again')}
                                </Button>
                            </div>
                        </li>
                    ))}
                </ul>
            </div>
        </Card>
    );
}
