import { Label, Select, type FormExtension } from '@pterodactyl/sdk';
import { useWords } from '../words';

const kinds = { minecraft: 'Minecraft Java', bedrock: 'Minecraft Bedrock', teamspeak: 'TeamSpeak 3', mumble: 'Mumble', fivem: 'FiveM, RedM', factorio: 'Factorio', vintagestory: 'Vintage Story', rust: 'Rust' };

/** On the page of an egg: how people join its servers. */
export const EggKind: FormExtension<{ kind: string | null }, 'admin.egg'> = ({ field }) => {
    const { t, ready, dir } = useWords();
    const kind = field('kind');
    if (!ready) return null;
    return (
        <div dir={dir} className='subs-egg subs:min-w-0'>
            <Label htmlFor={kind.id}>{t('egg')}</Label>
            <Select
                id={kind.id}
                value={kind.value ?? ''}
                options={[{ value: '', label: t('egg_auto') }, ...Object.entries(kinds).map(([value, label]) => ({ value, label })), { value: 'other', label: t('egg_other') }]}
                hasError={!!kind.error}
                aria-describedby={`${kind.id}-help`}
                onChange={(value) => kind.setValue(String(value) || null)}
            />
            <p id={`${kind.id}-help`} className={kind.error ? 'input-help error' : 'input-help'}>
                {kind.error ?? t('egg_help')}
            </p>
        </div>
    );
};
