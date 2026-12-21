import type { LucideIcon } from 'lucide-react';
import {
    BookOpen,
    CalendarDays,
    Building2,
    Calculator,
    Circle,
    CreditCard,
    DoorOpen,
    Download,
    FileText,
    HandCoins,
    History,
    Inbox,
    Layers,
    LayoutGrid,
    ListChecks,
    MessageSquareWarning,
    LogIn,
    MailPlus,
    MapPin,
    NotebookPen,
    Megaphone,
    MessageCircle,
    ReceiptText,
    Settings2,
    ShieldAlert,
    Tags,
    Ticket,
    UserCheck,
    Users,
    Wallet,
} from 'lucide-react';

/**
 * D1: íconos del menú por nombre. El servidor manda el nombre (App\Shared\Navigation); un módulo
 * nuevo suma acá el suyo.
 */
const icons: Record<string, LucideIcon> = {
    'book-open': BookOpen,
    'calendar-days': CalendarDays,
    building: Building2,
    calculator: Calculator,
    'credit-card': CreditCard,
    'door-open': DoorOpen,
    download: Download,
    'file-text': FileText,
    'hand-coins': HandCoins,
    history: History,
    inbox: Inbox,
    layers: Layers,
    'layout-grid': LayoutGrid,
    'list-checks': ListChecks,
    'message-square-warning': MessageSquareWarning,
    'log-in': LogIn,
    'mail-plus': MailPlus,
    'map-pin': MapPin,
    'notebook-pen': NotebookPen,
    megaphone: Megaphone,
    'message-circle': MessageCircle,
    receipt: ReceiptText,
    settings: Settings2,
    'shield-alert': ShieldAlert,
    tags: Tags,
    ticket: Ticket,
    'user-check': UserCheck,
    users: Users,
    wallet: Wallet,
};

export function navIcon(name: string): LucideIcon {
    return icons[name] ?? Circle;
}
