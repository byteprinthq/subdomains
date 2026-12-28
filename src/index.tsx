import './styles.css';
import { definePterodactylExtension } from '@pterodactyl/sdk';
import { EggKind } from './admin/EggKind';
import Network from './Network';
import { useOpen } from './plans';
import { named } from './named';

export default definePterodactylExtension({
    setup({ slots, screens, forms }) {
        slots.register('server.network.before', Network);
        screens.register('main', named(() => import('./Page')), { visible: ({ server }) => useOpen('subdomains', server) });
        screens.register('admin', named(() => import('./admin/Page')));
        forms.extend('admin.egg', EggKind);
    },
});
