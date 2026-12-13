import { h } from 'vue';
import { Check, AlertTriangle, X, CircleAlert, CircleCheck, CircleDashed, CircleMinus, CircleX, Clock, Info, Inbox, Zap, GitFork, Play, Hourglass, OctagonX } from 'lucide-vue-next';

const icons = {
    alert: CircleAlert,
    check: CircleCheck,
    processing: CircleDashed,
    inactive: CircleMinus,
    fail: CircleX,
    waiting: Clock,
    info: Info,
    off: CircleMinus,
    ok: CircleCheck,
    warn: CircleAlert,
};

export const emptyIcon = Inbox;
export const statusIcon = (role, fallback = 'info') => Object.hasOwn(icons, role) ? icons[role] : icons[fallback];

// Only shipped alternatives for the same semantic state are available.
// Both are decorative; the engine's scoped CSS shows exactly one.
const variants = {
    check: ['success', Check], ok: ['success', Check],
    alert: ['warning', AlertTriangle], warn: ['warning', AlertTriangle],
    fail: ['error', X],
};
export function StatusGlyph(props, { attrs }) {
    const role = Object.hasOwn(icons, props.role) ? props.role : props.fallback ?? 'info';
    const icon = statusIcon(role) ?? Info;
    const variant = Object.hasOwn(variants, role) ? variants[role] : null;
    const decorative = { ...attrs, 'aria-hidden': 'true' };
    if (!variant) return h(icon, decorative);
    const [semantic, alternative] = variant;
    return [
        h(icon, { ...decorative, 'data-theme-glyph': semantic, 'data-glyph-variant': 'circle' }),
        h(alternative, { ...decorative, 'data-theme-glyph': semantic, 'data-glyph-variant': 'plain' }),
    ];
}
StatusGlyph.props = ['role', 'fallback'];
StatusGlyph.inheritAttrs = false;

const kinds = { trigger: Zap, condition: GitFork, action: Play, flow: Clock };
const types = { 'flow.delay': Hourglass, 'flow.stop': OctagonX };
export const iconFor = (type, kind) => Object.hasOwn(types, type) ? types[type] : Object.hasOwn(kinds, kind) ? kinds[kind] : Play;

// The shipped icon set is statically linked. Never import modules named by a manifest.
export {
    Package, Mouse, PanelLeft, PanelRight, Redo2, Undo2, LifeBuoy, MessageSquarePlus, Gamepad2, Laptop, Smartphone, Tablet,
    Upload, BadgeCheck, Pencil, Lock, CheckCheck, CircleDashed, CircleMinus, LoaderCircle, Zap,
    FileSpreadsheet, Power, PowerOff, ScrollText,
    Store, Cpu, Pause, History, SlidersHorizontal, FileJson, HardDrive, Tag,
    AudioLines, Library, Repeat, Timer,
    ChartNoAxesColumn, SearchX, CalendarClock, Percent, UserCheck, UserMinus, UserRoundX, Ban, CalendarX, ThumbsDown, Hourglass, TrendingUp,

    Activity, AlertTriangle, ArrowDown, ArrowDownLeft, ArrowDownRight, ArrowLeft, ArrowRight, ArrowUp, ArrowUpRight,
    BarChart3, Bell, BellRing, BookOpen, CalendarDays, ChartColumn, ChartLine, Check,
    CheckCircle, CheckCircle2, ChevronDown, ChevronLeft, ChevronRight, ChevronsLeft, ChevronsRight, CircleAlert,
    CircleCheck, CircleHelp, CirclePlay, CircleX, Clapperboard, ClipboardList, Clock, Clock3, Compass,
    Copy, CornerDownLeft, Database, DatabaseBackup, Download, Eye, FileChartColumn, FileText, Film,
    FlaskConical, Gauge, Gift, Github, Globe, HeartPulse, House, Image,
    Inbox, Info, KeyRound, Languages, LayoutDashboard, LayoutGrid, Link2, List,
    ListChecks, ListTodo, LogIn, LogOut, Mail, Maximize, Megaphone, Menu, MessageSquare, MessagesSquare,
    Minus, MonitorPlay, MonitorSmartphone, Moon, Newspaper, OctagonAlert, Palette, PenLine, PanelsTopLeft, Play,
    Plug, Plus, QrCode, Radio, RefreshCw, RotateCcw, Save, Search,
    Send, Server, Settings, Settings2, Share2, ShieldAlert, ShieldCheck, Siren, Sparkles, Square,
    Star, Sun, Ticket, Trash2, TriangleAlert, Trophy, Tv, Unlink,
    UserPlus, UserRound, Users, Webhook, Workflow, Wrench, X,
} from 'lucide-vue-next';
