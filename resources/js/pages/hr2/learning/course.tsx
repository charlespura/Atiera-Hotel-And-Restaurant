import { t as translate } from '@/lib/i18n';
import { RowAction, FlashMessage } from '@/components/erp';
import { Head, Link, useForm } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';

type Lesson = { lesson_id: string; title: string; content: string };
type Question = { question_id: string; question: string; choices: string[]; correct_index?: number };
type Props = { course: { course_id: string; title: string; description: string | null; passing_score: number }; courseId: string;
    enrollment: { enrollment_id: string; status: string; attempts: number; score: number | null; completed_at: string | null } | null;
    lessons: Lesson[]; questions: Question[]; canManage: boolean; canEnroll: boolean; canTakeQuiz: boolean };
const base = '/hr2/learning/course?id=';
const control = 'w-full rounded-md border bg-background px-3 py-2 text-sm';

function DeleteItem({ id, action, title, courseId }: { id: string; action: 'delete_lesson' | 'delete_question'; title: string; courseId: string }) {
    const form = useForm({ action, item_id: id });
    return <form onSubmit={(event) => { event.preventDefault(); if (window.confirm('Delete this ' + title + '?')) form.post(base + encodeURIComponent(courseId)); }}>
        <RowAction kind="delete" disabled={form.processing} />
    </form>;
}

export default function CoursePage(props: Props) {
    const quiz = useForm<{ action: string; answer: Record<string, string> }>({ action: 'submit_quiz', answer: {} });
    return <><Head title={props.course.title} /><div className="space-y-6">
        <header className="flex flex-wrap items-end justify-between gap-3"><div><Link className="text-sm underline" href="/hr2/learning/courses">{translate("← Courses")}</Link><h2 className="hr-card-title" style={{ margin: 0 }}>{props.course.title}</h2></div><Link className="text-sm underline" href="/hr2/learning/my-learning">{translate("My learning")}</Link></header>
        <FlashMessage />
        <div className={'grid items-start gap-6 ' + (props.canManage ? 'xl:grid-cols-[minmax(0,1fr)_360px]' : '')}>
            <div className="space-y-4">
                <Card><CardContent className="space-y-3 pt-6"><div className="flex flex-wrap items-center justify-between gap-2"><p className="text-sm text-muted-foreground">{props.course.description}</p>{props.enrollment && <span className="rounded border px-2 py-1 text-xs">{props.enrollment.status}</span>}</div>
                    {!props.enrollment && props.canEnroll && <EnrollFromCourse courseId={props.courseId} />}
                    {props.enrollment?.status === 'Completed' && <p className="rounded border border-green-700 p-3 text-sm">{translate("Completed on")} {props.enrollment.completed_at ? new Date(props.enrollment.completed_at.replace(' ', 'T')).toLocaleDateString() : ''}  {translate("with")} {props.enrollment.score}%. <Link className="underline" href={'/hr2/learning/my-learning?cert=' + encodeURIComponent(props.enrollment.enrollment_id ?? '')}>{translate("View certificate")}</Link></p>}
                </CardContent></Card>
                {props.lessons.map((lesson, index) => <Card key={lesson.lesson_id}><CardHeader><CardTitle className="flex items-center justify-between gap-3 text-base">{translate("Lesson")} {index + 1}: {lesson.title}{props.canManage && <DeleteItem id={lesson.lesson_id} action="delete_lesson" title={translate("lesson")} courseId={props.courseId} />}</CardTitle></CardHeader><CardContent><p className="whitespace-pre-wrap text-sm leading-6">{lesson.content}</p></CardContent></Card>)}
                {props.lessons.length === 0 && <Card><CardContent className="py-5 text-sm text-muted-foreground">{translate("No lessons yet.")}</CardContent></Card>}
                {props.questions.length > 0 && <Card><CardHeader><CardTitle>{translate("Quiz")} <span className="text-sm font-normal text-muted-foreground">{translate("Pass mark")} {props.course.passing_score}%{props.enrollment?.attempts ? translate(" · attempts so far: :value1", { value1: props.enrollment.attempts }) : ''}</span></CardTitle></CardHeader><CardContent className="space-y-5">
                    <form className="space-y-5" onSubmit={(event) => { event.preventDefault(); quiz.post(base + encodeURIComponent(props.courseId), { preserveScroll: true }); }}>
                        {props.questions.map((question, index) => <fieldset key={question.question_id} className="space-y-2 border-b pb-4"><legend className="mb-2 text-sm font-medium">{index + 1}. {question.question}{props.canManage && question.correct_index !== undefined && <small className="text-muted-foreground">  {translate("(answer:")} {question.correct_index + 1})</small>}</legend>
                            {question.choices.map((choice, choiceIndex) => <label key={choiceIndex} className="flex items-center gap-2 text-sm"><input type="radio" name={'answer-' + question.question_id} required={props.canTakeQuiz} disabled={!props.canTakeQuiz} checked={quiz.data.answer[question.question_id] === String(choiceIndex)} onChange={() => quiz.setData('answer', { ...quiz.data.answer, [question.question_id]: String(choiceIndex) })} />{choice}</label>)}
                        </fieldset>)}
                        {props.canTakeQuiz && <Button disabled={quiz.processing}>{translate("Submit answers")}</Button>}
                    </form>
                    {props.canManage && <div className="flex flex-wrap gap-2">{props.questions.map((question, index) => <DeleteItem key={question.question_id} id={question.question_id} action="delete_question" title={'question ' + (index + 1)} courseId={props.courseId} />)}</div>}
                </CardContent></Card>}
            </div>
            {props.canManage && <aside className="space-y-4"><AddLesson courseId={props.courseId} lessonCount={props.lessons.length} /><AddQuestion courseId={props.courseId} questionCount={props.questions.length} /></aside>}
        </div>
    </div></>;
}

function EnrollFromCourse({ courseId }: { courseId: string }) {
    const form = useForm({ action: 'enroll', course_id: courseId });
    return <form onSubmit={(event) => { event.preventDefault(); form.post('/hr2/learning/courses'); }}><Button disabled={form.processing}>{translate("Enroll to start")}</Button></form>;
}

function AddLesson({ courseId, lessonCount }: { courseId: string; lessonCount: number }) {
    const form = useForm({ action: 'add_lesson', title: '', content: '', sort_order: String(lessonCount + 1) });
    return <Card><CardHeader><CardTitle>{translate("Add a lesson")}</CardTitle></CardHeader><CardContent><form className="space-y-3" onSubmit={(event) => { event.preventDefault(); form.post(base + encodeURIComponent(courseId), { preserveScroll: true, onSuccess: () => form.reset('title', 'content') }); }}>
        <label className="block space-y-1 text-sm"><span>{translate("Title")}</span><Input required maxLength={200} value={form.data.title} onChange={(event) => form.setData('title', event.target.value)} /></label>
        <label className="block space-y-1 text-sm"><span>{translate("Content")}</span><textarea required className={control} rows={6} value={form.data.content} onChange={(event) => form.setData('content', event.target.value)} /></label>
        <label className="block space-y-1 text-sm"><span>{translate("Order")}</span><Input type="number" value={form.data.sort_order} onChange={(event) => form.setData('sort_order', event.target.value)} /></label>
        <Button disabled={form.processing}>{translate("Add lesson")}</Button>
    </form></CardContent></Card>;
}

function AddQuestion({ courseId, questionCount }: { courseId: string; questionCount: number }) {
    const form = useForm({ action: 'add_question', question: '', choices: '', correct: '1', sort_order: String(questionCount + 1) });
    return <Card><CardHeader><CardTitle>{translate("Add a quiz question")}</CardTitle></CardHeader><CardContent><form className="space-y-3" onSubmit={(event) => { event.preventDefault(); form.post(base + encodeURIComponent(courseId), { preserveScroll: true, onSuccess: () => form.reset('question', 'choices') }); }}>
        <label className="block space-y-1 text-sm"><span>{translate("Question")}</span><Input required maxLength={500} value={form.data.question} onChange={(event) => form.setData('question', event.target.value)} /></label>
        <label className="block space-y-1 text-sm"><span>{translate("Choices (one per line)")}</span><textarea required className={control} rows={4} value={form.data.choices} onChange={(event) => form.setData('choices', event.target.value)} /></label>
        <label className="block space-y-1 text-sm"><span>{translate("Correct choice number")}</span><Input required type="number" min={1} max={10} value={form.data.correct} onChange={(event) => form.setData('correct', event.target.value)} /></label>
        <Button disabled={form.processing}>{translate("Add question")}</Button>
    </form></CardContent></Card>;
}
CoursePage.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
