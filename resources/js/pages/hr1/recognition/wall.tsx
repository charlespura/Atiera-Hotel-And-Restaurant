import { Head, Link, useForm, usePage } from '@inertiajs/react';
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

function PostForm({ employees, badges }: { employees: EmployeeOption[]; badges: string[] }) {
    const form = useForm({ action: 'post', to_employee_id: '', badge: badges[0] ?? '', message: '' });

    return <form className="space-y-4" onSubmit={(event) => {
        event.preventDefault();
        form.post(base, { preserveScroll: true, onSuccess: () => form.reset('to_employee_id', 'message') });
    }}>
        <label className="block space-y-1 text-sm">
            <span>Co-worker</span>
            <select required className="h-9 w-full rounded-md border bg-background px-3" value={form.data.to_employee_id} onChange={(event) => form.setData('to_employee_id', event.target.value)}>
                <option value="">Select employee</option>
                {employees.map((employee) => <option key={employee.value} value={employee.value}>{employee.label}</option>)}
            </select>
        </label>
        <label className="block space-y-1 text-sm">
            <span>Badge {badges.length === 0 && <span className="text-destructive">No active badges are configured.</span>}</span>
            <select required disabled={badges.length === 0} className="h-9 w-full rounded-md border bg-background px-3" value={form.data.badge} onChange={(event) => form.setData('badge', event.target.value)}>
                {badges.map((badge) => <option key={badge} value={badge}>{badge}</option>)}
            </select>
        </label>
        <label className="block space-y-1 text-sm">
            <span>Message</span>
            <textarea required minLength={10} maxLength={500} rows={4} className="w-full rounded-md border bg-background px-3 py-2" placeholder="Thanks for helping the team during a busy shift!" value={form.data.message} onChange={(event) => form.setData('message', event.target.value)} />
            <span className="block text-xs text-muted-foreground">Write at least 10 characters. Keep it under 500.</span>
        </label>
        <Button disabled={form.processing || badges.length === 0 || employees.length === 0}><Heart className="mr-2 size-4" />Post recognition</Button>
    </form>;
}

function ModerationButton({ post }: { post: Recognition }) {
    const action = post.is_hidden ? 'show' : 'hide';
    const form = useForm({ action, id: post.recognition_id });

    return <form onSubmit={(event) => {
        event.preventDefault();
        form.post(base, { preserveScroll: true });
    }}>
        <Button size="sm" variant="outline" disabled={form.processing}>{post.is_hidden ? 'Show' : 'Hide'}</Button>
    </form>;
}

export default function RecognitionWall(props: Props) {
    const flash = usePage<{ flash?: { success?: string; info?: string; danger?: string; warning?: string } }>().props.flash;
    const highestCount = Math.max(1, props.leaders[0]?.count ?? 0);

    return <>
        <Head title="Recognition wall" />
        <main className="mx-auto w-full max-w-7xl space-y-4 p-4 md:p-6">
            <header>
                <p className="text-sm text-muted-foreground">HR1 / Recognition</p>
                <h1 className="text-2xl font-semibold">Recognition wall</h1>
                <p className="mt-1 text-sm text-muted-foreground">Thank a co-worker for the care and effort they bring to the team.</p>
            </header>
            {(flash?.success || flash?.info || flash?.warning) && <div role="status" className="rounded-md border p-3 text-sm">{flash.success ?? flash.info ?? flash.warning}</div>}
            {flash?.danger && <div role="alert" className="rounded-md border border-destructive/30 bg-destructive/10 p-3 text-sm">{flash.danger}</div>}

            <div className="grid items-start gap-4 xl:grid-cols-[minmax(0,1.6fr)_minmax(300px,0.8fr)]">
                <section className="space-y-3" aria-label="Recent recognitions">
                    {props.posts.map((post) => {
                        const timestamp = post.created_at.includes('T') ? post.created_at : post.created_at.replace(' ', 'T') + '+08:00';
                        return <Card key={post.recognition_id} className={post.is_hidden ? 'opacity-60' : undefined}>
                            <CardContent className="space-y-2 p-4">
                                <div className="flex items-center gap-2"><Award className="size-5 text-primary" /><Badge variant="secondary">{post.badge}</Badge>{post.is_hidden && <Badge variant="outline">Hidden</Badge>}</div>
                                <p className="font-medium">{post.to_name} <span className="font-normal text-muted-foreground">· {post.to_department ?? 'No department'}</span></p>
                                <p className="whitespace-pre-wrap text-sm">{post.message}</p>
                                <div className="flex flex-wrap items-center justify-between gap-2 border-t pt-2 text-xs text-muted-foreground">
                                    <span>From {post.from_name} · {dateTime.format(new Date(timestamp))}</span>
                                    {props.canModerate && <ModerationButton post={post} />}
                                </div>
                            </CardContent>
                        </Card>;
                    })}
                    {props.posts.length === 0 && <Card><CardContent className="p-6 text-center text-sm text-muted-foreground">No recognitions yet. Be the first to thank a co-worker!</CardContent></Card>}
                </section>

                <aside className="space-y-4">
                    <Card>
                        <CardHeader><CardTitle className="flex items-center gap-2"><Heart className="size-5" />Recognize a co-worker</CardTitle></CardHeader>
                        <CardContent>
                            <PostForm employees={props.employees} badges={props.badges} />
                            {props.canManageBadges && <p className="mt-3 text-xs"><Link className="underline underline-offset-4" href="/shared/settings/configurable-types.php?group=recognition_badge">Manage recognition badges</Link></p>}
                        </CardContent>
                    </Card>
                    <Card>
                        <CardHeader><CardTitle className="flex items-center gap-2"><Trophy className="size-5" />Most recognized <span className="text-sm font-normal text-muted-foreground">last 90 days</span></CardTitle></CardHeader>
                        <CardContent className="space-y-3">
                            {props.leaders.map((leader, index) => <div key={leader.name} className="space-y-1">
                                <div className="flex justify-between gap-3 text-sm"><span>{index + 1}. {leader.name}</span><span className="text-muted-foreground">{leader.count}</span></div>
                                <div className="h-2 overflow-hidden rounded-full bg-muted"><div className="h-full rounded-full bg-primary" style={{ width: `${leader.count / highestCount * 100}%` }} /></div>
                            </div>)}
                            {props.leaders.length === 0 && <p className="text-sm text-muted-foreground">No data yet.</p>}
                        </CardContent>
                    </Card>
                </aside>
            </div>
        </main>
    </>;
}

RecognitionWall.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;