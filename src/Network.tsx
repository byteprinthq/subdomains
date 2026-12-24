import { Card, PanelLink, useCurrentServerRequired, useServerPermission } from '@pterodactyl/sdk';
import { useOverview } from './api';
import { NameHead, NameStatus } from './Names';
import { useOpen } from './plans';
import { useWords } from './words';

/** On the Network page of the panel: the names of the server, or the way to the first one. Nothing when there is nothing to offer. */
export default function Network() {
    return useServerPermission('ext.subdomains.view') ? <IfOpen /> : null;
}

function IfOpen() {
    return useOpen('subdomains', useCurrentServerRequired()) ? <Shown /> : null;
}

function Shown() {
    const { uuid, identifier } = useCurrentServerRequired().attributes;
    const { t, ready, dir } = useWords();
    const { data } = useOverview(uuid);
    if (!ready || !data || (data.names.length === 0 && !(data.can.create && data.reachable && data.domains.length > 0))) return null;

    const link = (
        <PanelLink destination={{ extension: 'subdomains', screen: 'main', params: { id: identifier } }} className='subs-link'>
            {data.names.length ? t('manage') : t('choose')}
        </PanelLink>
    );
    return (
        <div dir={dir} className='subs-outer'>
            <Card className='subs-network' title={t('title')} actions={data.names.length ? link : undefined}>
                {data.names.length ? (
                    <ul className='subs-names'>
                        {data.names.map((name) => (
                            <li key={name.id} className='subs-name'>
                                <div className='subs:grid subs:min-w-0 subs:gap-1'>
                                    <NameHead name={name} game={data.kind.name} />
                                </div>
                                <NameStatus uuid={uuid} name={name} />
                            </li>
                        ))}
                    </ul>
                ) : (
                    <div className='subs:flex subs:flex-wrap subs:items-center subs:justify-between subs:gap-3'>
                        <p className='subs:min-w-0 subs:flex-1 subs:basis-64'>{t('offer', { name: `${t('example')}.${data.domains[0]?.shown}` })}</p>
                        {link}
                    </div>
                )}
            </Card>
        </div>
    );
}
