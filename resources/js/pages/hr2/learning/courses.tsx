import { t as translate } from '@/lib/i18n';
import { RowActionLink, FlashMessage, FormModal } from '@/components/erp';
import { PageTitle } from '@/components/shell/page-title';
import { Head, Link, useForm, router } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';

type Course = { course_id: string; title: string; description: string | null; category: string | null; is_mandatory: number; passing_score: number; status: string; lessons: number; questions: number; enrolled: number; completed: number; my_status: string | null };
type Props = { courses: Course[]; canManage: boolean; canEnroll: boolean; editing: Course | null; departments: Array<{ department_id: string; name: string }> };
const base = '/hr2/learning/courses';
const control = 'w-full rounded-md border bg-background px-3 py-2 text-sm';

function CourseForm({ course }: { course: Course | null }) {
    const form = useForm({ action: 'save', course_id: course?.course_id ?? '', title: course?.title ?? '', description: course?.description ?? '', category: course?.category ?? '', passing_score: String(course?.passing_score ?? 70), status: course?.status ?? 'Draft', is_mandatory: Boolean(course?.is_mandatory) });
    return <Card><CardHeader><CardTitle>{course ? translate("Edit course") : translate("Add course")}</CardTitle></CardHeader><CardContent>
        <form className="space-y-4" onSubmit={(event) => { event.preventDefault(); form.post(base); }}>
            <label className="block space-y-1 text-sm"><span>{translate("Title")}</span><Input required maxLength={200} value={form.data.title} onChange={(event) => form.setData('title', event.target.value)} /></label>
            <label className="block space-y-1 text-sm"><span>{translate("Description")}</span><textarea className={control} rows={3} value={form.data.description} onChange={(event) => form.setData('description', event.target.value)} /></label>
            <label className="block space-y-1 text-sm"><span>{translate("Category")}</span><Input maxLength={64} placeholder={translate("Food safety")} value={form.data.category} onChange={(event) => form.setData('category', event.target.value)} /></label>
            <div className="grid gap-3 sm:grid-cols-2"><label className="block space-y-1 text-sm"><span>{translate("Passing score %")}</span><Input type="number" min={1} max={100} value={form.data.passing_score} onChange={(event) => form.setData('passing_score', event.target.value)} /></label>
                <label className="block space-y-1 text-sm"><span>{translate("Status")}</span><select className={control} value={form.data.status} onChange={(event) => form.setData('status', event.target.value)}>{['Draft', 'Published', 'Archived'].map((status) => <option key={status}>{translate(status, undefined, 'status')}</option>)}</select></label></div>
            <label className="flex items-center gap-2 text-sm"><input type="checkbox" checked={form.data.is_mandatory} onChange={(event) => form.setData('is_mandatory', event.target.checked)} />  {translate("Required for new hires")}</label>
            {Object.values(form.errors).map((message, index) => <p role="alert" key={index} className="text-sm text-destructive">{message}</p>)}
            <div className="flex flex-wrap items-center gap-3"><Button disabled={form.processing}>{translate("Save course")}</Button>{course && <Link className="text-sm underline" href={base}>{translate("Cancel edit")}</Link>}</div>
        </form>
    </CardContent></Card>;
}

function Enroll({ courseId }: { courseId: string }) {
    const form = useForm({ action: 'enroll', course_id: courseId });
    return <form onSubmit={(event) => { event.preventDefault(); form.post(base); }}><Button size="sm" variant="outline" disabled={form.processing}>{translate("Enroll")}</Button></form>;
}

function Assign({ course, departments }: { course: Course; departments: Props['departments'] }) {
    const form = useForm({ action: 'assign', course_id: course.course_id, department_id: '' });
    return <form className="flex flex-wrap items-center gap-2" onSubmit={(event) => { event.preventDefault(); form.post(base); }}>
        <select aria-label={'Assign ' + course.title} className="hr-input" value={form.data.department_id} onChange={(event) => form.setData('department_id', event.target.value)}>
            <option value="">{translate("All departments")}</option>{departments.map((department) => <option key={department.department_id} value={department.department_id}>{department.name}</option>)}
        </select><Button size="sm" variant="outline" disabled={form.processing}>{translate("Assign")}</Button>
    </form>;
}

export default function Courses(props: Props) {
    return <><Head title={translate("Courses")} /><div className="space-y-6">
        <header className="flex flex-wrap items-end justify-between gap-3"><div><PageTitle title={translate("Course catalog")} fallback /><p className="text-sm text-muted-foreground">{translate("Learning courses, required training and quizzes")}</p></div><Link className="text-sm underline" href="/hr2/learning/my-learning">{translate("My learning")}</Link></header>
        <FlashMessage />
        <div className={'grid items-start gap-6 ' + (props.canManage ? 'xl:grid-cols-[minmax(0,1fr)_360px]' : '')}>
            <section className="grid items-start gap-4 md:grid-cols-2">{props.courses.map((course) => <Card key={course.course_id}><CardHeader><CardTitle className="flex flex-wrap items-center justify-between gap-2 text-lg"><Link className="underline" href={'/hr2/learning/course?id=' + encodeURIComponent(course.course_id)}>{course.title}</Link><span className="flex gap-2 text-xs font-normal">{Boolean(course.is_mandatory) && <span className="rounded border px-2 py-1">{translate("Required")}</span>}{course.status !== 'Published' && <span className="rounded border px-2 py-1">{course.status}</span>}</span></CardTitle></CardHeader>
                <CardContent className="space-y-3"><p className="text-sm text-muted-foreground">{course.description}</p><p className="text-xs text-muted-foreground">{course.category || translate("General")}  {translate("·")} {course.lessons}  {translate("lesson(s) ·")} {course.questions}{translate("-question quiz · pass")} {course.passing_score}%{props.canManage ? translate(" · :value1/:value2 completed", { value1: course.completed, value2: course.enrolled }) : ''}</p>
                    <div className="flex flex-wrap items-center gap-3">{course.my_status ? <><span className="rounded border px-2 py-1 text-xs">{course.my_status}</span><Link className="text-sm underline" href={'/hr2/learning/course?id=' + encodeURIComponent(course.course_id)}>{course.my_status === 'Completed' ? translate("Review") : translate("Continue")}</Link></> : course.status === 'Published' && props.canEnroll && <Enroll courseId={course.course_id} />}
                        {props.canManage && <RowActionLink kind="edit" href={base + '?edit=' + encodeURIComponent(course.course_id)} />}{props.canManage && course.status === 'Published' && <Assign course={course} departments={props.departments} />}</div>
                </CardContent></Card>)}
                {props.courses.length === 0 && <Card className="md:col-span-2"><CardContent className="py-6 text-sm text-muted-foreground">{translate("No courses yet.")}</CardContent></Card>}
            </section>
            {props.canManage && <CourseForm key="new" course={null} />}
            {props.canManage && props.editing && <FormModal onClose={() => router.visit(base, { preserveScroll: true })}><CourseForm key={props.editing.course_id} course={props.editing} /></FormModal>}
        </div>
    </div></>;
}
Courses.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
