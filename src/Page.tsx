import { Card, Empty, EmptyDescription, EmptyHeader, EmptyTitle, PageHeading, ServerContentBlock, useCurrentServerRequired } from '@pterodactyl/sdk';
import { useOverview } from './api';
import Create from './Create';
import Names from './Names';
import { Loading, Problem } from './parts';
import { useWords } from './words';

export default function Page() {
    const { uuid } = useCurrentServerRequired().attributes;
    const { t, problem, ready, dir } = useWords();
    const { data, error, isFetching, refetch } = useOverview(uuid);

    return (
        <ServerContentBlock title={t('title')}>
            <div dir={dir}>
                <PageHeading title={t('title')} description={t('about')} />
                {!ready || (!data && !error) ? (
                    <Card>
                        <Loading />
                    </Card>
                ) : !data ? (
                    <Card>
                        <Problem text={problem(error)} busy={isFetching} onAgain={() => void refetch()} />
                    </Card>
                ) : data.names.length === 0 && data.domains.length === 0 ? (
                    <Card>
                        <Empty size='compact' className='subs-none'>
                            <EmptyHeader>
                                <EmptyTitle>{t('none')}</EmptyTitle>
                                <EmptyDescription>{t('none_text')}</EmptyDescription>
                            </EmptyHeader>
                        </Empty>
                    </Card>
                ) : (
                    <div className='subs-page subs:grid subs:gap-6'>
                        {data.names.length > 0 && (
                            <Card title={t('yours')}>
                                <Names uuid={uuid} data={data} />
                                {data.can.create && data.domains.length > 0 && data.domains.every((one) => one.left === 0) && <p className='subs-full subs:mt-4 subs:text-sm subs:text-muted-foreground'>{t('all_used')}</p>}
                            </Card>
                        )}
                        {data.can.create && data.domains.some((one) => one.left !== 0) && (
                            <Card title={data.names.length ? t('another') : t('first')}>{data.reachable ? <Create uuid={uuid} data={data} /> : <p>{t('why.no_address')}</p>}</Card>
                        )}
                        {!data.can.create && data.names.length === 0 && <Card>{t('nothing_yet')}</Card>}
                    </div>
                )}
            </div>
        </ServerContentBlock>
    );
}
