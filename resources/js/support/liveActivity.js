// Projection of the existing collector picture. A failed poll or an expired
// snapshot must never continue to count as current playback.
export function currentPicture(picture, now, interval, failed = false) {
    const at = picture?.at ? Date.parse(picture.at) : NaN;
    const valid = Number.isFinite(at);
    const fresh = valid && at <= now && now - at <= (2 * interval + 30) * 1000 && !failed;
    const servers = (picture?.servers ?? []).map(server => {
        if (server.state !== 'ok' || fresh) return server;
        return { ...server, state: valid ? 'stale' : 'unknown', streams: null };
    });
    const measured = new Set(servers.filter(server => server.state === 'ok').map(server => server.id));
    const sessions = (picture?.sessions ?? []).map(session => ({ ...session, stale: !!session.stale || !measured.has(session.serverId) }));
    return { servers, sessions };
}

const DECISIONS = ['direct_play', 'direct_stream', 'transcode'];
export const knownDecision = session => DECISIONS.includes(session.decision) ? session.decision : 'unknown';

export function viewerKey(session) {
    if (session.memberId !== null && session.memberId !== undefined) return 'member:' + session.memberId;
    if (typeof session.username === 'string' && session.username.trim()) return 'remote:' + session.serverId + ':' + session.username;
    return null;
}

function measuredValue(value) {
    return typeof value === 'number' && Number.isFinite(value) && value >= 0;
}

export function liveTotals(servers, sessions) {
    const measured = servers.filter(server => server.state === 'ok' && Number.isInteger(server.streams) && server.streams >= 0);
    const ids = new Set(measured.map(server => server.id));
    const streams = measured.length ? measured.reduce((sum, server) => sum + server.streams, 0) : null;
    // Do not infer metrics from a contradictory server count.
    const current = measured.flatMap(server => {
        const rows = sessions.filter(session => session.serverId === server.id && !session.stale);
        return rows.length <= server.streams ? rows : [];
    });
    let bandwidthKnown = 0, estimated = 0, kbps = 0;
    for (const row of current) {
        if (measuredValue(row.bandwidthKbps)) {
            kbps += row.bandwidthKbps;
            bandwidthKnown++;
        } else if (measuredValue(row.bitrateKbps)) {
            kbps += row.bitrateKbps;
            bandwidthKnown++;
            estimated++;
        }
    }
    const count = fn => streams === null ? null : current.filter(fn).length;
    const directPlay = count(row => row.decision === 'direct_play');
    const directStream = count(row => row.decision === 'direct_stream');
    const transcode = count(row => row.decision === 'transcode');
    return {
        streams, measured: ids.size, servers: servers.length, detailed: current.length,
        viewers: streams === null ? null : new Set(current.map(viewerKey).filter(Boolean)).size,
        paused: count(row => row.state === 'paused'), playing: count(row => row.state === 'playing'),
        buffering: count(row => row.state === 'buffering'),
        directPlay, directStream, transcode,
        unknown: streams === null ? null : streams - directPlay - directStream - transcode,
        bandwidthKbps: streams === 0 ? 0 : bandwidthKnown ? kbps : null,
        bandwidthKnown, estimated,
    };
}

export function matchesStream(session, filters) {
    if (filters.currentOnly && session.stale) return false;
    if (filters.user && viewerKey(session) !== filters.user) return false;
    if (filters.decision && knownDecision(session) !== filters.decision) return false;
    if (filters.client && (session.client ?? session.device) !== filters.client) return false;
    if (filters.state && (session.state ?? 'unknown') !== filters.state) return false;
    const query = (filters.search ?? '').trim().toLowerCase();
    return !query || [session.title, session.episode, session.member, session.username, session.server, session.client, session.device, session.platform, session.library].some(value => String(value ?? '').toLowerCase().includes(query));
}
