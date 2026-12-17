export const fieldRows = 4;
export const workflowViewport = () => window.matchMedia('(max-width: 899px)');
export const jobsChartHeight = 140;
export const policyMemberRows = 6;
export const registrationAnswerRows = 2;
export const registrationMessageRows = 3;
export const livePosterSize = 'lg';
export const newsletterRows = 10;
export const sitePageRows = 12;
export const maintenanceRows = 3;
export const memberNoteRows = 3;
export const announcementRows = 6;
export const adminNoteRows = 3;
export const stylesheetRows = 8;
export const invitationShortRows = 2;
export const ticketReplyRows = 5;
export const serverHealthChartHeight = 200;
export const clubPosterWidth = 52;
export const wishNoteRows = 2;
export const wishPosterWidth = 72;
export const wishChoiceWidth = 40;
export const wishSelectedWidth = 56;
export const memberStatsHeatmapHeight = 220;
export const brandMark = { width: 34, height: 34 };
export const poster = {
    analyticsSize: 'md',
    defaultWidth: 160, summary: 64, result: 96, detail: 120,
    height: width => Math.round(width * 1.5),
};
export const adminDrawer = '(max-width: 900px)';
export const chartHeight = { latency: 230, bars: 160, donut: 200, heatmap: 240, series: 260 };

export const workflow = {
    position: (index, level) => ({ x: 80 + index * 300, y: 80 + level * 200 }),
    below: (point, branch) => ({ x: point.x + (branch === 'false' ? 240 : 0), y: point.y + 170 }),
    fit: { padding: 0.2, maxZoom: 1 },
    edge: { type: 'smoothstep', markerEnd: 'arrowclosed' },
    zoom: { minZoom: 0.3, maxZoom: 1.6 },
    center: point => ({ x: point.x - 110, y: point.y - 24 }),
};

export const defaults = Object.freeze({
    widgetSize: 'wide',
    discoverLayout: 'grid',
    previewMode: 'dark',
    ticketTone: 'accent',
});
