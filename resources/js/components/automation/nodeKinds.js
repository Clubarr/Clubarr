import { Clock, GitFork, Hourglass, OctagonX, Play, Zap } from 'lucide-vue-next';
import { mark } from '../../support/i18n.js';

export const KIND_LABELS = { trigger: mark('Triggers'), condition: mark('Conditions'), action: mark('Actions'), flow: mark('Flow') };
export const CATEGORY_LABELS = {
    trigger: mark('Triggers'), member: mark('Member'), server: mark('Server'), logic: mark('Logic'), user: mark('Member'), membership: mark('Membership'),
    media: mark('Media servers'), notify: mark('Messages'), requests: mark('Requests'), flow: mark('Flow'),
};
const KIND_ICONS = { trigger: Zap, condition: GitFork, action: Play, flow: Clock };
const TYPE_ICONS = { 'flow.delay': Hourglass, 'flow.stop': OctagonX };
export const iconFor = (type, kind) => TYPE_ICONS[type] ?? KIND_ICONS[kind] ?? Play;
