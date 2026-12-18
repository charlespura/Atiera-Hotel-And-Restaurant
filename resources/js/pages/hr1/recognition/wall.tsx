import { t as translate } from '@/lib/i18n';
import { EmployeePicker } from '@/components/erp/employee-picker';
import { FlashMessage } from '@/components/erp';
import { PageTitle } from '@/components/shell/page-title';
import { Head, Link, useForm } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { Award, Heart, Trophy } from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';

type EmployeeOption = { value: string; label: string };
type Recognition = {
    recognition_id: string; badge: string; message: string; is_hidden: boolean; created_at: string;
    from_name: string; to_name: string; to_department: string | null;
};
type Leader = { name: string; count: number };
type Props = {
    posts: Recognition[]; leaders: Leader[]; employees: EmployeeOption[]; badges: string[];
    canModerate: boolean; canManageBadges: boolean;
};

const base = '/hr1/recognition/wall';
const dateTime = new Intl.DateTimeFormat('en-PH', { timeZone: 'Asia/Manila', dateStyle: 'medium', timeStyle: 'short' });

function PostForm({ employees, badges, canManageBadges }: { canManageBadges: boolean; employees: EmployeeOption[]; badges: string[] }) {
    const form = useForm({ action: 'post', to_employee_id: '', badge: badges[0] ?? '', message: '' });

    return <form className="space-y-4" onSubmit={(event) => {
        event.preventDefault();
        form.post(base, { preserveScroll: true, onSuccess: () => form.reset('to_employee_id', 'message') });
    }}>
        <label className="block space-y-1 text-sm">
            <span>{translate("Co-worker")}</span>
            <EmployeePicker required options={employees} value={form.data.to_employee_id} onChange={(id) => form.setData('to_employee_id', id)} />
        </label>
        <label className="block space-y-1 text-sm">
            <span>{translate("Badge")}{canManageBadges && <>  {translate("·")} <Link className="hr-link" href="/hr1/recognition/badges">{translate("Manage badges")}</Link></>} {badges.length === 0 && <span className="text-destructive">{translate("No active badges are configured.")}</span>}</span>
            <select required disabled={badges.length === 0} className="hr-input h-9 w-full" value={form.data.badge} onChange={(event) => form.setData('badge', event.target.value)}>
                {badges.map((badge) => <option key={badge} value={badge}>{badge}</option>)}
            </select>
        </label>
        <label className="block space-y-1 text-sm">
            <span>{translate("Message")}</span>
            <textarea required minLength={10} maxLength={500} rows={4} className="hr-input w-full" placeholder={translate("Thanks for helping the team during a busy shift!")} value={form.data.message} onChange={(event) => form.setData('message', event.target.value)} />
            <span className="block text-xs text-muted-foreground">{translate("Write at least 10 characters. Keep it under 500.")}</span>
        </label>
        <Button disabled={form.processing || badges.length === 0 || employees.length === 0}><Heart className="mr-2 size-4" />{translate("Post recognition")}</Button>
    </form>;
}

function ModerationButton({ post }: { post: Recognition }) {
    const action = post.is_hidden ? 'show' : 'hide';
    const form = useForm({ action, id: post.recognition_id });

    return <form onSubmit={(event) => {
        event.preventDefault();
        form.post(base, { preserveScroll: true });
    }}>
        <Button size="sm" variant="outline" disabled={form.processing}>{post.is_hidden ? translate("Show") : translate("Hide")}</Button>
    </form>;
}

export default function RecognitionWall(props: Props) {
    const highestCount = Math.max(1, props.leaders[0]?.count ?? 0);

    return <>
        <Head title={translate("Recognition wall")} />
        <div className="space-y-4">
            <header>
                <PageTitle title={translate("Recognition wall")} fallback />
                <p className="mt-1 text-sm text-muted-foreground">{translate("Thank a co-worker for the care and effort they bring to the team.")}</p>
            </header>
            <FlashMessage />

            <div className="hr-split hr-split-form">
                <section className="space-y-3" aria-label={translate("Recent recognitions")}>
                    {props.posts.map((post) => {
                        const timestamp = post.created_at.includes('T') ? post.created_at : post.created_at.replace(' ', 'T') + '+08:00';
                        return <Card key={post.recognition_id} className={post.is_hidden ? 'opacity-60' : undefined}>
                            <CardContent className="space-y-2 p-4">
                                <div className="flex items-center gap-2"><Award className="size-5 text-primary" /><Badge variant="secondary">{post.badge}</Badge>{post.is_hidden && <Badge variant="outline">{translate("Hidden")}</Badge>}</div>
                                <p className="font-medium">{post.to_name} <span className="font-normal text-muted-foreground">{translate("·")} {post.to_department ?? translate("No department")}</span></p>
                                <p className="whitespace-pre-wrap text-sm">{post.message}</p>
                                <div className="flex flex-wrap items-center justify-between gap-2 border-t pt-2 text-xs text-muted-foreground">
                                    <span>{translate("From")} {post.from_name}  {translate("·")} {dateTime.format(new Date(timestamp))}</span>
                                    {props.canModerate && <ModerationButton post={post} />}
                                </div>
                            </CardContent>
                        </Card>;
                    })}
                    {props.posts.length === 0 && <Card><CardContent className="p-6 text-center text-sm text-muted-foreground">{translate("No recognitions yet. Be the first to thank a co-worker!")}</CardContent></Card>}
                </section>

                <aside className="space-y-4">
                    <Card>
                        <CardHeader><CardTitle className="flex items-center gap-2"><Heart className="size-5" />{translate("Recognize a co-worker")}</CardTitle></CardHeader>
                        <CardContent>
                            <PostForm employees={props.employees} badges={props.badges} canManageBadges={props.canManageBadges} />
                        </CardContent>
                    </Card>
                    <Card>
                        <CardHeader><CardTitle className="flex items-center gap-2"><Trophy className="size-5" />{translate("Most recognized")} <span className="text-sm font-normal text-muted-foreground">{translate("last 90 days")}</span></CardTitle></CardHeader>
                        <CardContent className="space-y-3">
                            {props.leaders.map((leader, index) => <div key={leader.name} className="space-y-1">
                                <div className="flex justify-between gap-3 text-sm"><span>{index + 1}. {leader.name}</span><span className="text-muted-foreground">{leader.count}</span></div>
                                <div className="h-2 overflow-hidden rounded-full bg-muted"><div className="h-full rounded-full bg-primary" style={{ width: `${leader.count / highestCount * 100}%` }} /></div>
                            </div>)}
                            {props.leaders.length === 0 && <p className="text-sm text-muted-foreground">{translate("No data yet.")}</p>}
                        </CardContent>
                    </Card>
                </aside>
            </div>
        </div>
    </>;
}

RecognitionWall.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;