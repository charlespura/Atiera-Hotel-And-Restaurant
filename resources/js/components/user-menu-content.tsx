import { KeyRound, LogOut, Settings, UserRound } from "lucide-react";
import {
    DropdownMenuGroup,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
} from "@/components/ui/dropdown-menu";
import { UserInfo } from "@/components/user-info";
import { useMobileNavigation } from "@/hooks/use-mobile-navigation";
import type { User } from "@/types";

type Props = {
    user: User;
};

export function UserMenuContent({ user }: Props) {
    const cleanup = useMobileNavigation();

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
                    <a
                        className="block w-full cursor-pointer"
                        href="/shared/user/profile.php"
                        onClick={cleanup}
                    >
                        <UserRound className="mr-2" />
                        My profile
                    </a>
                </DropdownMenuItem>
                <DropdownMenuItem asChild>
                    <a
                        className="block w-full cursor-pointer"
                        href="/shared/user/setting"
                        onClick={cleanup}
                    >
                        <Settings className="mr-2" />
                        Settings
                    </a>
                </DropdownMenuItem>
                <DropdownMenuItem asChild>
                    <a
                        className="block w-full cursor-pointer"
                        href="/shared/user/change-password"
                        onClick={cleanup}
                    >
                        <KeyRound className="mr-2" />
                        Change password
                    </a>
                </DropdownMenuItem>
            </DropdownMenuGroup>
            <DropdownMenuSeparator />
            <DropdownMenuItem asChild data-test="logout-button">
                <a
                    className="block w-full cursor-pointer"
                    href="/logout.php"
                    onClick={cleanup}
                >
                    <LogOut className="mr-2" />
                    Log out
                </a>
            </DropdownMenuItem>
        </>
    );
}
