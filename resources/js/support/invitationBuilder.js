// Client-side guardrails only. The existing POST endpoint remains authoritative.
const blank = value => value === '' || value === null || value === undefined;
const integerIn = (value, min, max) => blank(value) || (Number.isInteger(Number(value)) && Number(value) >= min && Number(value) <= max);

export function accessError(draft, restricted, media) {
    if (draft.template && !String(draft.label ?? '').trim()) return 'Enter a template name.';
    if (!draft.servers.length || draft.servers.length > 25) return 'Choose between 1 and 25 media servers.';
    const ids = new Set();
    for (const choice of draft.servers) {
        const server = media.find(item => item.id === choice.id);
        if (!server || ids.has(choice.id)) return 'Choose available media servers once each.';
        ids.add(choice.id);
        const libraries = choice.libraries ?? [];
        if (restricted[choice.id] && !libraries.length) return 'Select at least one library on every server with limited access.';
        if (libraries.length > 150 || new Set(libraries).size !== libraries.length || libraries.some(id => !server.libraries.some(item => item.id === id))) return 'Review unavailable or duplicate library selections.';
    }
    return '';
}

export function rulesError(draft, kind, requestsEnabled) {
    if (kind !== 'template' && !blank(draft.expires_at) && !/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/.test(draft.expires_at)) return 'Choose a valid link expiry.';
    if (kind !== 'single' && !integerIn(draft.max_uses, 1, 10000)) return 'Maximum redemptions must be between 1 and 10000.';
    if (!integerIn(draft.access_days, 1, 36500)) return 'Member access duration must be between 1 and 36500 days.';
    if (!integerIn(draft.max_streams, 1, 50)) return 'Maximum simultaneous streams must be between 1 and 50.';
    if (requestsEnabled && draft.seerr_access && !integerIn(draft.request_limit, 0, 1000)) return 'Requests per week must be between 0 and 1000.';
    return '';
}

export function templateKind(defaults) {
    return defaults.max_uses === 1 ? 'single' : 'shared';
}

export function libraryDescription(choice, server, restricted) {
    if (!server) return 'Unavailable server';
    const ids = choice.libraries ?? [];
    if (!ids.length) return restricted ? 'No libraries selected' : 'All libraries';
    const names = server.libraries.filter(item => ids.includes(item.id)).map(item => item.name);
    return names.length !== ids.length ? 'Unavailable library selection' : names.join(', ');
}

export function builderPayload(draft, kind, requestsEnabled) {
    const template = kind === 'template';
    const requests = Boolean(requestsEnabled && draft.seerr_access);
    const optionalNumber = value => blank(value) ? null : Number(value);
    return {
        ...draft,
        template,
        expires_at: template || blank(draft.expires_at) ? null : draft.expires_at,
        max_uses: kind === 'single' ? 1 : optionalNumber(draft.max_uses),
        access_days: optionalNumber(draft.access_days),
        max_streams: optionalNumber(draft.max_streams),
        seerr_access: requests,
        request_limit: requests ? optionalNumber(draft.request_limit) : null,
        send_to: template ? null : draft.send_to,
        send_discord: template ? null : draft.send_discord,
    };
}

export function errorStep(errors) {
    const fields = Object.keys(errors);
    if (fields.some(field => field.startsWith('servers') || field === 'label' || field === 'template')) return 0;
    if (fields.some(field => ['expires', 'expires_at', 'max_uses', 'access_days', 'max_streams', 'seerr_access', 'request_limit', 'member_group_id', 'wizard_bundle_id'].includes(field))) return 1;
    if (fields.some(field => ['greeting', 'send_to', 'send_discord'].includes(field))) return 2;
    return 3;
}


// A duplicate is only an editable draft; the source is never changed.
export function copyTemplateDraft(template) {
    if (!template.ready || !template.defaults) return null;
    return {
        ...JSON.parse(JSON.stringify(template.defaults)),
        label: String(template.name).slice(0, 115) + ' copy',
        template: true,
        expires_at: null,
        send_to: '',
        send_discord: '',
    };
}
