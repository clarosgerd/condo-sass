import { router, usePage } from '@inertiajs/react';
import { Building2, Check, ChevronsUpDown } from 'lucide-react';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import {
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { switchMethod } from '@/routes/condominium';

/**
 * B4: selector del condominio activo. Con un solo condominio muestra su nombre; con varios, un
 * menú para cambiar sin cerrar sesión.
 */
export function CondominiumSwitcher() {
    const { tenant, condominiums } = usePage().props;

    if (condominiums.length === 0) {
        return null;
    }

    const current = condominiums.find(
        (condominium) => condominium.id === tenant?.id,
    );

    const trigger = (
        <SidebarMenuButton
            size="lg"
            className="data-[state=open]:bg-sidebar-accent"
        >
            <Building2 />
            <div className="grid flex-1 text-left text-sm leading-tight">
                <span className="truncate font-medium">
                    {current?.name ?? 'Elegí un condominio'}
                </span>
                {current && (
                    <span className="truncate text-xs text-muted-foreground">
                        {current.organization}
                    </span>
                )}
            </div>
            {condominiums.length > 1 && (
                <ChevronsUpDown className="ml-auto size-4" />
            )}
        </SidebarMenuButton>
    );

    if (condominiums.length === 1 && current) {
        return (
            <SidebarMenu>
                <SidebarMenuItem>{trigger}</SidebarMenuItem>
            </SidebarMenu>
        );
    }

    return (
        <SidebarMenu>
            <SidebarMenuItem>
                <DropdownMenu>
                    <DropdownMenuTrigger asChild>{trigger}</DropdownMenuTrigger>
                    <DropdownMenuContent
                        className="w-(--radix-dropdown-menu-trigger-width) min-w-56"
                        align="start"
                    >
                        <DropdownMenuLabel className="text-xs text-muted-foreground">
                            Condominios
                        </DropdownMenuLabel>
                        {condominiums.map((condominium) => (
                            <DropdownMenuItem
                                key={condominium.id}
                                onSelect={() => {
                                    if (condominium.id !== tenant?.id) {
                                        router.post(
                                            switchMethod(condominium.id).url,
                                        );
                                    }
                                }}
                            >
                                <div className="grid flex-1 leading-tight">
                                    <span className="truncate">
                                        {condominium.name}
                                    </span>
                                    <span className="truncate text-xs text-muted-foreground">
                                        {condominium.organization}
                                    </span>
                                </div>
                                {condominium.id === tenant?.id && (
                                    <Check className="size-4" />
                                )}
                            </DropdownMenuItem>
                        ))}
                    </DropdownMenuContent>
                </DropdownMenu>
            </SidebarMenuItem>
        </SidebarMenu>
    );
}
