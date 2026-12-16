import { Link, usePage } from '@inertiajs/react';
import {
    BookOpen,
    Building2,
    DoorOpen,
    FolderGit2,
    History,
    MailPlus,
    LayoutGrid,
    Settings2,
    Users,
} from 'lucide-react';
import AppLogo from '@/components/app-logo';
import { NavFooter } from '@/components/nav-footer';
import { NavMain } from '@/components/nav-main';
import { NavUser } from '@/components/nav-user';
import { CondominiumSwitcher } from '@/components/tenancy/condominium-switcher';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { dashboard } from '@/routes';
import { index as audit } from '@/routes/condominium/audit';
import { index as invitations } from '@/routes/condominium/invitations';
import { index as residents } from '@/routes/condominium/residents';
import { edit as condominiumSettings } from '@/routes/condominium/settings';
import { index as units } from '@/routes/condominium/units';
import { index as organizations } from '@/routes/platform/organizations';
import type { NavItem } from '@/types';

const mainNavItems: NavItem[] = [
    {
        title: 'Dashboard',
        href: dashboard(),
        icon: LayoutGrid,
    },
];

const footerNavItems: NavItem[] = [
    {
        title: 'Repository',
        href: 'https://github.com/laravel/react-starter-kit',
        icon: FolderGit2,
    },
    {
        title: 'Documentation',
        href: 'https://laravel.com/docs/starter-kits#react',
        icon: BookOpen,
    },
];

export function AppSidebar() {
    const { auth, tenant } = usePage().props;

    const can = (permission: string) =>
        tenant?.permissions.includes(permission) ?? false;
    const unitsTitle = tenant
        ? tenant.unitLabelPlural.charAt(0).toUpperCase() +
          tenant.unitLabelPlural.slice(1)
        : '';

    const condominiumNavItems: NavItem[] = [
        ...(can('units.view')
            ? [{ title: unitsTitle, href: units(), icon: DoorOpen }]
            : []),
        ...(can('residents.view')
            ? [{ title: 'Residentes', href: residents(), icon: Users }]
            : []),
        ...(can('members.manage')
            ? [{ title: 'Invitaciones', href: invitations(), icon: MailPlus }]
            : []),
        ...(can('audit.view')
            ? [{ title: 'Auditoría', href: audit(), icon: History }]
            : []),
        ...(can('condominium.update')
            ? [
                  {
                      title: 'Ajustes',
                      href: condominiumSettings(),
                      icon: Settings2,
                  },
              ]
            : []),
    ];

    const platformNavItems: NavItem[] = auth.isSuperadmin
        ? [{ title: 'Administradoras', href: organizations(), icon: Building2 }]
        : [];

    return (
        <Sidebar collapsible="icon" variant="inset">
            <SidebarHeader>
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton size="lg" asChild>
                            <Link href={dashboard()} prefetch>
                                <AppLogo />
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
                <CondominiumSwitcher />
            </SidebarHeader>

            <SidebarContent>
                <NavMain items={mainNavItems} />
                {condominiumNavItems.length > 0 && (
                    <NavMain
                        items={condominiumNavItems}
                        label={tenant?.name ?? 'Condominio'}
                    />
                )}
                {platformNavItems.length > 0 && (
                    <NavMain items={platformNavItems} label="Plataforma" />
                )}
            </SidebarContent>

            <SidebarFooter>
                <NavFooter items={footerNavItems} className="mt-auto" />
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
