// Client-side wizard guidance only. The existing save action validates and probes
// the submitted connection again; a successful preview is not an authorization.
export const providerDetails = {
    plex: { credential: 'Plex owner token', help: 'Sign in with the server owner or paste its token. Discover available addresses or enter one manually.', access: 'Invite by Plex share', placeholder: 'http://192.168.1.10:32400' },
    jellyfin: { credential: 'API key', help: 'Create a key in the Jellyfin admin Dashboard → API Keys.', access: 'Create member accounts', placeholder: 'http://192.168.1.10:8096' },
    emby: { credential: 'API key', help: 'Create an API key in the Emby server dashboard.', access: 'Create member accounts', placeholder: 'http://192.168.1.10:8096' },
    silo: { credential: 'Admin API key', help: 'Use a key belonging to a Silo admin account with the access required by Clubarr.', access: 'Invite by claim link', placeholder: 'https://silo.example.test' },
};

export function initialProvider(server, plexName, plexPending) {
    return server?.type ?? (plexName || plexPending ? 'plex' : 'jellyfin');
}

export function validAddress(value) {
    if (typeof value !== 'string' || value.length > 255 || !/^https?:\/\//i.test(value) || /[?#]/.test(value)) return false;
    try {
        const url = new URL(value);
        return !!url.hostname && !url.username && !url.password && !url.search && !url.hash && !/\s|\\/.test(value);
    } catch { return false; }
}

export function connectionError(draft, types, plexSignedIn = false) {
    if (!Object.hasOwn(types, draft.type)) return 'Choose a supported provider.';
    if (!draft.name?.trim() || draft.name.length > 60) return 'Enter a display name of up to 60 characters.';
    if (!validAddress(draft.url)) return 'Enter a valid HTTP or HTTPS address without credentials, query or fragment.';
    if (typeof draft.api_key !== 'string' || draft.api_key.length > 500) return 'The credential must be at most 500 characters.';
    if (!draft.api_key.trim() && !(draft.type === 'plex' && plexSignedIn)) return 'Enter the server credential or sign in with Plex.';
    return null;
}

export function policyError(draft) {
    if (draft.type !== 'plex' && draft.public_url && !validAddress(draft.public_url)) return 'Enter a valid member address without credentials, query or fragment.';
    if (draft.capacity !== null && draft.capacity !== undefined && draft.capacity !== '') {
        const capacity = Number(draft.capacity);
        if (!Number.isInteger(capacity) || capacity < 1 || capacity > 100000) return 'Capacity must be a whole number between 1 and 100000, or empty for unlimited.';
    }
    return null;
}

export function probeCurrent(result, revision) {
    return result !== null && result !== undefined && result.revision === revision;
}
