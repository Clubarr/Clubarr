import { currentPicture, liveTotals } from './liveActivity.js';

export function dashboardLiveSummary(picture, now, interval, failed = false) {
    const current = currentPicture(picture, now, interval, failed);
    const totals = liveTotals(current.servers, current.sessions);
    const measured = current.servers.filter(server => server.state === 'ok' && Number.isInteger(server.streams) && server.streams >= 0);
    const rows = measured.flatMap(server => {
        const sessions = current.sessions.filter(session => session.serverId === server.id && !session.stale);
        return sessions.length <= server.streams ? sessions : [];
    });
    return { servers: current.servers, totals, preview: rows.slice(0, 8), remaining: Math.max(0, rows.length - 8), historical: current.sessions.filter(session => session.stale).length };
}
