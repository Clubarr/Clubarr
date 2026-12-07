import { mark } from './i18n.js';

// Labels shared by the Security Center pages. Status is always a word, never colour alone.
export const ACTION_LABEL = {
    record: mark('Record it'), warn_member: mark('Warn the member'), notify_admins: mark('Tell the admins'), stop_stream: mark('Stop the stream'),
    suspend: mark('Suspend the member'), revoke: mark('Revoke access'), require_approval: mark('Ask for approval'), reactivate: mark('Reactivate the member'),
};
export const ACTION_STATUS = {
    done: ['ok', mark('Done')], monitor: ['info', mark('Would have (monitor mode)')], dry_run: ['info', mark('Dry run')], skipped: ['off', mark('Skipped')],
    failed: ['fail', mark('Failed')], awaiting: ['warn', mark('Waiting for approval')], approved: ['ok', mark('Approved')], declined: ['off', mark('Declined')], reverted: ['off', mark('Reverted')],
};
export const EVENT_STATUS = { open: ['warn', mark('Open')], acknowledged: ['info', mark('Acknowledged')], resolved: ['ok', mark('Resolved')], dismissed: ['off', mark('Dismissed')] };
export const EVENT_TYPE = { violation: mark('Policy violation'), sharing: mark('Possible sharing'), device: mark('Device'), login: mark('Sign-in') };
export const SEVERITY = { critical: ['fail', mark('Critical')], warning: ['warn', mark('Warning')], info: ['info', mark('Information')] };
export const ENFORCEMENT = { server: ['ok', mark('Enforced by the server')], stop: ['info', mark('Stream stopped by Clubarr')], monitor: ['off', mark('Monitored only')] };
export const MODE = { monitor: ['info', mark('Monitor mode (only watching)')], enforce: ['warn', mark('Enforcing')] };
export const WEEKDAYS = [mark('Sunday'), mark('Monday'), mark('Tuesday'), mark('Wednesday'), mark('Thursday'), mark('Friday'), mark('Saturday')];
export const SIGNAL_NOTE = mark('One signal is never proof. A score is a suspicion for you to review, and sharing cases never sanction anyone automatically.');
