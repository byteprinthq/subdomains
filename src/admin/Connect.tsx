import { Button, Checkbox, Dialog, Input, Select, toast } from '@pterodactyl/sdk';
import { type FormEvent, useState } from 'react';
import { Field, Status } from '../parts';
import { useGroup, useWords } from '../words';
import { type Access, addDomain, changeDomain, type Domain, type Provider, refresh, type Step, test } from './api';

const pages: Record<string, string> = {
    cloudflare: 'https://dash.cloudflare.com/profile/api-tokens',
    desec: 'https://desec.io/tokens',
    hetzner: 'https://console.hetzner.com/projects',
    bunny: 'https://dash.bunny.net',
    digitalocean: 'https://cloud.digitalocean.com/account/api/tokens',
    porkbun: 'https://porkbun.com/account/api',
    ovh: 'https://eu.api.ovh.com/createToken/',
};

/** Domain, provider and key on one card. The key is tried for real before anything is saved. */
export default function Connect({ providers, domain, onClose, onDone }: { providers: Provider[]; domain?: Domain; onClose: () => void; onDone: (domain: Domain) => void }) {
    const { t, problem, dir } = useWords();
    const { t: guide, ready } = useGroup('providers', 'cloudflare.one');
    const [access, setAccess] = useState<Access>({ provider: domain?.provider ?? 'cloudflare', name: domain?.name ?? '', keys: { ...domain?.keys } });
    const [steps, setSteps] = useState<Step[] | null>(null);
    const [left, setLeft] = useState<string | null>(null);
    const [wrong, setWrong] = useState<string | null>(null);
    const [busy, setBusy] = useState(false);
    const provider = providers.find((one) => one.id === access.provider);
    const change = (more: Partial<Access>) => {
        setAccess((before) => ({ ...before, ...more }));
        setSteps(null);
        setLeft(null);
        setWrong(null);
    };
    // PowerDNS on the machine itself is the one place where http can be allowed.
    const isPlain = access.provider === 'powerdns' && /^http:\/\/(localhost|127\.[\d.]+|\[::1\]|host\.docker\.internal)(:|\/|$)/i.test((access.keys.url ?? '').trim());

    const submit = async (event: FormEvent) => {
        event.preventDefault();
        if (busy) return;
        setBusy(true);
        setSteps(null);
        setLeft(null);
        setWrong(null);
        try {
            const result = await test(access, domain?.id);
            setSteps(result.steps);
            setLeft(result.left);
            if (result.left) void refresh();
            if (result.steps.every((step) => step.ok)) {
                const saved = domain ? await changeDomain(domain.id, access) : await addDomain(access);
                toast.success(domain ? t('admin.key_changed') : t('admin.added', { domain: saved.shown }));
                void refresh();
                onDone(saved);
            }
        } catch (error) {
            setWrong(problem(error));
        } finally {
            setBusy(false);
        }
    };

    return (
        <Dialog open onClose={onClose} title={domain ? t('admin.key_of', { domain: domain.shown }) : t('admin.add')} preventExternalClose={busy}>
            <form id='subs-connect' dir={dir} className='subs-connect subs-dialog subs:grid subs:gap-5' onSubmit={(event) => void submit(event)}>
                {!domain && (
                    <Field id='subs-c-name' label={t('admin.domain')} help={t('admin.domain_help')}>
                        <Input id='subs-c-name' dir='ltr' value={access.name} placeholder='example.com' autoComplete='off' autoCapitalize='none' spellCheck={false} aria-describedby='subs-c-name-help' onChange={(event) => change({ name: event.target.value })} />
                    </Field>
                )}
                <Field id='subs-c-provider' label={t('admin.provider')} help={t('admin.provider_help')}>
                    <Select id='subs-c-provider' value={access.provider} options={providers.map((one) => ({ value: one.id, label: one.name }))} aria-describedby='subs-c-provider-help' onChange={(id) => change({ provider: String(id), keys: String(id) === domain?.provider ? { ...domain.keys } : {} })} />
                </Field>
                {ready && (
                    <div className='subs-guide'>
                        <p className='subs:font-medium'>{t('admin.guide', { provider: provider?.name ?? '' })}</p>
                        <ol>
                            {(['one', 'two', 'three'] as const).map((line) => (
                                <li key={line}>{guide(`${access.provider}.${line}`)}</li>
                            ))}
                        </ol>
                        {pages[access.provider] && (
                            <a className='subs-link' href={pages[access.provider]} target='_blank' rel='noreferrer noopener'>
                                {t('admin.open_provider', { provider: provider?.name ?? '' })}
                            </a>
                        )}
                    </div>
                )}
                {provider?.fields.map((field) => (
                    <Field key={`${provider.id} ${field.id}`} id={`subs-c-${field.id}`} label={guide(`${provider.id}.${field.id}`)} help={domain && field.secret && provider.id === domain.provider ? t('admin.key_stays') : undefined}>
                        <Input
                            id={`subs-c-${field.id}`}
                            dir='ltr'
                            type={field.secret ? 'password' : 'text'}
                            autoComplete={field.secret ? 'new-password' : 'off'}
                            spellCheck={false}
                            value={access.keys[field.id] ?? ''}
                            placeholder={field.id === 'url' ? 'https://dns.example.com:8081' : undefined}
                            onChange={(event) => change({ keys: { ...access.keys, [field.id]: event.target.value } })}
                        />
                    </Field>
                ))}
                {isPlain && (
                    <label className='subs-leave subs:flex subs:cursor-pointer subs:items-start subs:gap-3'>
                        <Checkbox className='subs:mt-0.5' checked={access.keys.plain === '1'} onChange={(on) => change({ keys: { ...access.keys, plain: on ? '1' : '' } })} />
                        <span>
                            <span className='subs:block subs:font-medium'>{t('admin.plain')}</span>
                            <span className='subs:text-sm subs:text-muted-foreground'>{t('admin.plain_help')}</span>
                        </span>
                    </label>
                )}
                <div aria-live='polite' className='subs-live subs:grid subs:gap-2'>
                    {steps?.map((step) => (
                        <div key={step.id} className='subs-step'>
                            <Status tone={step.ok ? 'good' : 'bad'}>
                                <span className='subs:text-foreground'>{t(`admin.step.${step.id}`)}</span>
                            </Status>
                            {!step.ok && (
                                <div className='subs:ps-4 subs:text-sm'>
                                    <p>{step.problem === 'rights' ? t(`admin.lacks.${step.id}`) : t(`admin.problem.${step.problem ?? 'refused'}`)}</p>
                                    {step.said && <p className='subs:break-words subs:text-muted-foreground'>{t('admin.said', { text: step.said })}</p>}
                                </div>
                            )}
                        </div>
                    ))}
                    {left && <p className='subs-step subs:text-sm subs:break-words'>{t('admin.left', { host: left })}</p>}
                    {wrong && <p className='subs-step subs:text-sm subs:text-destructive'>{wrong}</p>}
                </div>
                <p className='subs:text-sm subs:text-muted-foreground'>{t('admin.test_about')}</p>
            </form>
            <Dialog.Footer>
                <Button isSecondary disabled={busy} onClick={onClose}>
                    {t('cancel')}
                </Button>
                <Button type='submit' form='subs-connect' isLoading={busy}>
                    {domain ? t('admin.test_save') : t('admin.test_add')}
                </Button>
            </Dialog.Footer>
        </Dialog>
    );
}
