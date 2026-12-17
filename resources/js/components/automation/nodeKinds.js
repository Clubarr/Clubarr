import { mark } from '../../support/i18n.js';

export const KIND_LABELS = { trigger: mark('Triggers'), condition: mark('Conditions'), action: mark('Actions'), flow: mark('Flow') };
export const CATEGORY_LABELS = {
    trigger: mark('Triggers'), member: mark('Member'), server: mark('Server'), logic: mark('Logic'), user: mark('Member'), membership: mark('Membership'),
    media: mark('Media servers'), notify: mark('Messages'), requests: mark('Requests'), flow: mark('Flow'),
};
export { iconFor } from '../../../theme/icons.js';
