import './styles.css';
import { definePterodactylExtension } from '@pterodactyl/sdk';
import { EggKind } from './admin/EggKind';
import Network from './Network';
import { useOpen } from './plans';

export default definePterodactylExtension({
    setup({ slots, screens, forms }) {
        slots.register('server.network.before', Network);
        screens.register('main', () => import('./Page'), { visible: ({ server }) => useOpen('subdomains', server) });
        screens.register('admin', () => import('./admin/Page'));
        forms.extend('admin.egg', EggKind);
    },
});
