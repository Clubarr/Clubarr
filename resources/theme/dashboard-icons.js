import { Activity, ArrowUpRight, BarChart3, CalendarClock, CircleHelp, ClipboardList, Compass, Database, DatabaseBackup, Gift, ListTodo, Megaphone, Play, Plug, Search, Server, Sparkles, Ticket, TrendingUp, UserPlus, Users, UserX, Wrench } from 'lucide-vue-next';

// Core selects a semantic role. The engine owns its shipped icon mapping.
export const adminDashboardIcons = Object.freeze({
    members: Users, expiring: CalendarClock, expired: UserX, invitation: Ticket, waitlist: ClipboardList,
    requests: Sparkles, backups: Database, system: Activity, growth: TrendingUp, jobs: ListTodo,
    server: Server, plugin: Plug,
});
const actions = { ticket: Ticket, 'user-plus': UserPlus, megaphone: Megaphone, database: DatabaseBackup, server: Server, activity: Activity };
export const dashboardActionIcon = role => Object.hasOwn(actions, role) ? actions[role] : ArrowUpRight;
export const memberHomeIcons = Object.freeze({ request: Compass, find: Search, stats: BarChart3, invite: Gift, help: CircleHelp, watch: Play, maintenance: Wrench, news: Megaphone });
