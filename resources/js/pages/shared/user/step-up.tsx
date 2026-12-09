import { Head, useForm } from '@inertiajs/react';
import AppLayout from '@/layouts/app-layout';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';

export default function StepUp({ purpose, intended }: { purpose: string; intended: string }) {
    const form = useForm({ password: '', purpose, intended });
    return <>
        <Head title="Confirm your identity" />
        <main className="mx-auto max-w-xl p-6"><Card><CardHeader><CardTitle>Confirm your identity</CardTitle><p className="text-sm text-muted-foreground">Enter your ATIERA password to {purpose}. This confirmation lasts five minutes.</p></CardHeader><CardContent><form className="space-y-4" onSubmit={(event) => { event.preventDefault(); form.post('/shared/user/step-up'); }}><label className="block space-y-1 text-sm">Password<Input type="password" autoComplete="current-password" autoFocus value={form.data.password} onChange={(event) => form.setData('password', event.target.value)} /></label>{form.errors.password && <p className="text-sm text-destructive">{form.errors.password}</p>}<Button disabled={form.processing}>Confirm</Button></form></CardContent></Card></main>
    </>;
}

StepUp.layout = (page: React.ReactNode) => <AppLayout>{page}</AppLayout>;
