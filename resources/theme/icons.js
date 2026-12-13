import { CircleAlert, CircleCheck, CircleDashed, CircleMinus, CircleX, Clock, Info, Inbox } from 'lucide-vue-next';

const icons = {
    alert: CircleAlert,
    check: CircleCheck,
    processing: CircleDashed,
    inactive: CircleMinus,
    fail: CircleX,
    waiting: Clock,
    info: Info,
    ok: CircleCheck,
    warn: CircleAlert,
};

export const emptyIcon = Inbox;
export const statusIcon = role => Object.hasOwn(icons, role) ? icons[role] : Info;
