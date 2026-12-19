import { Link, usePage } from '@inertiajs/react';
import AppLogo from '@/components/app-logo';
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
import { navIcon } from '@/lib/nav-icons';
import { dashboard } from '@/routes';

/**
 * D1: menú lateral. Las secciones e ítems los arma el servidor según lo que el usuario puede abrir
 * en el condominio activo; acá solo se dibujan.
 */
export function AppSidebar() {
    const { navigation } = usePage().props;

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
                {navigation.map((section) => (
                    <NavMain
                        key={section.key}
                        label={section.label}
                        items={section.items.map((item) => ({
                            title: item.title,
                            href: item.href,
                            icon: navIcon(item.icon),
                        }))}
                    />
                ))}
            </SidebarContent>

            <SidebarFooter>
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
