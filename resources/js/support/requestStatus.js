// A request's status for the member pages: the MxStatus look and the words,
// translated. (requestStates.js keeps the older English labels for admin pages.)
import { mark, t } from './i18n.js';

const STATUS = {
    available: ['ready', mark('On the server')],
    partial: ['processing', mark('Partly available')],
    partial_ready: ['ready', mark('Partly ready to watch')],
    imported: ['processing', mark('Imported')],
    processing: ['processing', mark('Coming')],
    approved: ['processing', mark('Coming')],
    requested: ['waiting', mark('Requested')],
    queued: ['waiting', mark('Queued')],
    pending: ['waiting', mark('Awaiting approval')],
    unknown: ['off', mark('Status unavailable')],
    declined: ['declined', mark('Declined')],
    expired: ['inactive', mark('Deadline reached')],
    cancelled: ['inactive', mark('Cancelled')],
};

/** @returns {{ status: string, label: string }} */
export function requestStatus(status) {
    const [look, label] = STATUS[status] ?? ['info', status ?? ''];
    return { status: look, label: STATUS[status] ? t(label) : label };
}
