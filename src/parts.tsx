import { Button, Spinner, toast } from '@pterodactyl/sdk';
import { Check, Copy } from 'lucide-react';
import { type ReactNode, useEffect, useState } from 'react';
import { useWords } from './words';

export type Tone = 'good' | 'wait' | 'bad' | 'none';
const tones: Record<Tone, string> = { good: 'subs:bg-success', wait: 'subs:bg-warning', bad: 'subs:bg-destructive', none: 'subs:bg-muted-foreground' };

/** A small dot and what it means. */
export function Status({ tone, pulse = false, children }: { tone: Tone; pulse?: boolean; children: ReactNode }) {
    return (
        <span className='subs-status subs:flex subs:min-w-0 subs:items-baseline subs:gap-2 subs:text-sm subs:text-muted-foreground'>
            <span aria-hidden className={`subs-dot subs:size-2 subs:shrink-0 subs:rounded-full ${tones[tone]} ${pulse ? 'subs-pulse' : ''}`} />
            <span className='subs:min-w-0'>{children}</span>
        </span>
    );
}

/** Browsers only offer the clipboard on https. Panels at home often have none, so the old way is tried as well. */
async function copy(text: string): Promise<boolean> {
    try {
        await navigator.clipboard.writeText(text);
        return true;
    } catch {
        const field = document.createElement('textarea');
        field.value = text;
        field.style.position = 'fixed';
        field.style.opacity = '0';
        const before = document.activeElement;
        document.body.append(field);
        field.select();
        const good = document.execCommand('copy');
        field.remove();
        if (before instanceof HTMLElement) before.focus();
        return good;
    }
}

/** An address people pass on: pressing it copies it. */
export function Address({ text, shown }: { text: string; shown: string }) {
    const { t } = useWords();
    const [done, setDone] = useState(false);
    useEffect(() => {
        if (!done) return;
        const timer = setTimeout(() => setDone(false), 1600);
        return () => clearTimeout(timer);
    }, [done]);
    return (
        <button
            type='button'
            className='subs-address'
            aria-label={t('copy', { name: shown })}
            onClick={() => void copy(text).then((good) => (good ? setDone(true) : toast.error(t('copy_failed'))))}
        >
            <bdi className='subs:min-w-0 subs:break-all'>{shown}</bdi>
            <span aria-hidden key={String(done)} className='subs-address-sign'>
                {done ? <Check size={16} /> : <Copy size={16} />}
            </span>
            <span role='status' className='subs:sr-only'>
                {done ? t('copied') : ''}
            </span>
        </button>
    );
}

/** What friends type to join, to copy as it stands there. */
export function Friends({ join, host, shown, game }: { join: string; host: string; shown: string; game: string }) {
    const { t } = useWords();
    const port = join.slice(host.length);
    return (
        <div className='subs:grid subs:min-w-0 subs:gap-x-2 subs:text-sm'>
            <p className='subs-friends'>
                <span>{t('friends')}</span> <Address text={shown + port} shown={shown + port} />
            </p>
            {port && <p className='subs:text-muted-foreground'>{game ? t('port_why', { game }) : t('port_why_other')}</p>}
            {shown !== host && (
                <p className='subs-friends subs:text-muted-foreground'>
                    <span>{t('coded')}</span> <Address text={join} shown={join} />
                </p>
            )}
        </div>
    );
}

/** Says that it loads, not only a turning sign. */
export function Loading() {
    const { loading } = useWords();
    return (
        <div role='status' className='subs:flex subs:items-center subs:justify-center subs:gap-3 subs:py-6 subs:text-sm'>
            <Spinner size='small' />
            <span>{loading}</span>
        </div>
    );
}

export function Problem({ text, busy, onAgain }: { text: string; busy: boolean; onAgain: () => void }) {
    const { t } = useWords();
    return (
        <div role='alert' className='subs-problem subs:flex subs:flex-wrap subs:items-center subs:justify-between subs:gap-4'>
            <p className='subs:min-w-0'>{text}</p>
            <Button isSecondary isLoading={busy} onClick={onAgain}>
                {t('again')}
            </Button>
        </div>
    );
}

export function Field({ id, label, help, error, children }: { id: string; label: string; help?: ReactNode; error?: string | undefined; children: ReactNode }) {
    return (
        <div className='subs-field subs:grid subs:min-w-0 subs:content-start subs:gap-1.5'>
            <label htmlFor={id} className='subs:text-sm subs:font-medium'>
                {label}
            </label>
            {children}
            {(error ?? help) && (
                <p id={`${id}-help`} className={`subs:text-sm ${error ? 'subs:text-destructive' : 'subs:text-muted-foreground'}`}>
                    {error ?? help}
                </p>
            )}
        </div>
    );
}
