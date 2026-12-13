import {
    FullscreenButton,
    HeaderClock,
    HelpLink,
    NotificationBell,
    TableExportMenu,
} from '@/components/header-tools';
import { AccountMenu } from './account-menu';
import type { ShellData } from './types';

/** The heading row of main's hr_shell_open(): "Module | Tab" on the left, the account header on the right. */
export function PageHeader({
    title,
    account,
}: {
    title: string;
    account: ShellData['account'];
}) {
    return (
        <div className="hr-shell-header flex items-center justify-between border-b">
            <h2 className="mt-4 text-xl font-semibold" id="main-content-title">
                {title}
            </h2>
            <div
                className="account-toolbar relative flex items-center gap-2 sm:gap-4"
                id="headerContainer"
            >
                <div className="hidden items-center gap-2 sm:flex sm:gap-3">
                    <FullscreenButton />
                    <HelpLink />
                </div>
                <div className="flex-1" />
                <div className="flex items-center gap-1 sm:gap-2">
                    <TableExportMenu />
                    <HeaderClock />
                    <NotificationBell />
                    <AccountMenu account={account} />
                </div>
            </div>
        </div>
    );
}
