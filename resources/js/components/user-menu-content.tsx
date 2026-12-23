import { Link, router } from '@inertiajs/react';
import { LogOut, Settings } from 'lucide-react';
import {
    DropdownMenuGroup,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
} from '@/components/ui/dropdown-menu';
import { UserInfo } from '@/components/user-info';
import { useMobileNavigation } from '@/hooks/use-mobile-navigation';
import { clearOfflineGate, pendingCount } from '@/lib/offline-gate';
import { clearOfflineStaff, pendingMarksCount } from '@/lib/offline-staff';
import { logout } from '@/routes';
import { edit } from '@/routes/profile';
import type { User } from '@/types';

type Props = {
    user: User;
};

export function UserMenuContent({ user }: Props) {
    const cleanup = useMobileNavigation();

    // Z3: cerrar sesión borra lo que portería guardó en el teléfono. Si quedó algo sin enviar,
    // se avisa antes, porque se perdería.
    const handleLogout = async () => {
        const waiting =
            (await pendingCount().catch(() => 0)) +
            (await pendingMarksCount().catch(() => 0));

        if (
            waiting > 0 &&
            !window.confirm(
                `Hay ${waiting === 1 ? '1 registro' : `${waiting} registros`} de portería sin enviar. Si cerrás sesión se pierden. ¿Cerrar igual?`,
            )
        ) {
            return;
        }

        await clearOfflineGate();
        await clearOfflineStaff();
        cleanup();
        router.flushAll();
        router.visit(logout());
    };

    return (
        <>
            <DropdownMenuLabel className="p-0 font-normal">
                <div className="flex items-center gap-2 px-1 py-1.5 text-left text-sm">
                    <UserInfo user={user} showEmail={true} />
                </div>
            </DropdownMenuLabel>
            <DropdownMenuSeparator />
            <DropdownMenuGroup>
                <DropdownMenuItem asChild>
                    <Link
                        className="block w-full cursor-pointer"
                        href={edit()}
                        prefetch
                        onClick={cleanup}
                    >
                        <Settings className="mr-2" />
                        Mi cuenta
                    </Link>
                </DropdownMenuItem>
            </DropdownMenuGroup>
            <DropdownMenuSeparator />
            <DropdownMenuItem asChild>
                <Link
                    className="block w-full cursor-pointer"
                    href={logout()}
                    as="button"
                    onClick={(event) => {
                        // La visita la hace handleLogout, después de borrar.
                        event.preventDefault();
                        void handleLogout();
                    }}
                    data-test="logout-button"
                >
                    <LogOut className="mr-2" />
                    Cerrar sesión
                </Link>
            </DropdownMenuItem>
        </>
    );
}
