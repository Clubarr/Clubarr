import { CircleAlert, CircleCheck, CircleDashed, CircleMinus, CircleX, Clock, Info, Inbox, Zap, GitFork, Play, Hourglass, OctagonX } from 'lucide-vue-next';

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

const kinds = { trigger: Zap, condition: GitFork, action: Play, flow: Clock };
const types = { 'flow.delay': Hourglass, 'flow.stop': OctagonX };
export const iconFor = (type, kind) => Object.hasOwn(types, type) ? types[type] : Object.hasOwn(kinds, kind) ? kinds[kind] : Play;

// The shipped icon set is statically linked. Never import modules named by a manifest.
export {

    Activity, AlertTriangle, ArrowDown, ArrowDownLeft, ArrowDownRight, ArrowRight, ArrowUp, ArrowUpRight,
    BarChart3, Bell, BellRing, BookOpen, CalendarDays, ChartColumn, ChartLine, Check,
    CheckCircle, CheckCircle2, ChevronDown, ChevronLeft, ChevronRight, ChevronsLeft, ChevronsRight, CircleAlert,
    CircleCheck, CircleHelp, CirclePlay, Clapperboard, ClipboardList, Clock, Clock3, Compass,
    Copy, CornerDownLeft, Database, DatabaseBackup, Eye, FileChartColumn, FileText, Film,
    FlaskConical, Gauge, Gift, Github, Globe, HeartPulse, House, Image,
    Inbox, Info, KeyRound, Languages, LayoutDashboard, LayoutGrid, Link2, List,
    ListChecks, ListTodo, LogOut, Mail, Maximize, Megaphone, Menu, MessagesSquare,
    Minus, MonitorSmartphone, Moon, Newspaper, OctagonAlert, Palette, PanelsTopLeft, Play,
    Plug, Plus, QrCode, Radio, RefreshCw, RotateCcw, Save, Search,
    Send, Server, Settings, Settings2, Share2, ShieldAlert, ShieldCheck, Siren, Sparkles,
    Star, Sun, Ticket, Trash2, TriangleAlert, Trophy, Tv, Unlink,
    UserRound, Users, Webhook, Workflow, Wrench, X,
} from 'lucide-vue-next';
