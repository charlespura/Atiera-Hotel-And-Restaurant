import { t as translate } from '@/lib/i18n';
import { Head, useForm } from '@inertiajs/react';
import AppLayout from '@/layouts/app-layout';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';

export default function StepUp({ purpose, intended }: { purpose: string; intended: string }) {
    const form = useForm({ password: '', purpose, intended });
    return <>
        <Head title={translate("Confirm your identity")} />
        <div className="space-y-6 max-w-xl"><Card><CardHeader><CardTitle>{translate("Confirm your identity")}</CardTitle><p className="text-sm text-muted-foreground">{translate("Enter your ATIERA password to")} {purpose}{translate(". This confirmation lasts five minutes.")}</p></CardHeader><CardContent><form className="space-y-4" onSubmit={(event) => { event.preventDefault(); form.post('/shared/user/step-up'); }}><label className="block space-y-1 text-sm">{translate("Password")}<Input type="password" autoComplete="current-password" autoFocus value={form.data.password} onChange={(event) => form.setData('password', event.target.value)} /></label>{form.errors.password && <p className="text-sm text-destructive">{form.errors.password}</p>}<Button disabled={form.processing}>{translate("Confirm")}</Button></form></CardContent></Card></div>
    </>;
}

StepUp.layout = (page: React.ReactNode) => <AppLayout>{page}</AppLayout>;
