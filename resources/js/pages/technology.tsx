import { t as translate } from '@/lib/i18n';
import { Head } from "@inertiajs/react";

type Props = { stack: { title: string; items: string[] }[] };

/** Skills and technologies (legacy skill-and-technology.php): public, no sign-in. */
export default function Technology({ stack }: Props) {
    return (
        <div className="min-h-screen bg-gradient-to-br from-slate-50 to-blue-100 px-4 py-10 text-slate-900 dark:from-slate-950 dark:to-blue-950 dark:text-slate-100">
            <Head title={translate("Skills and Technologies")} />
            <main className="mx-auto max-w-5xl space-y-6">
                <header className="text-center">
                    <h1 className="text-3xl font-bold">
                        {translate("Skills and Technologies")}</h1>
                    <p className="mt-2 text-slate-600 dark:text-slate-400">
                        {translate("What the ATIERA Hotel & Restaurant system is built with.")}</p>
                </header>
                <div className="grid gap-4 md:grid-cols-2">
                    {stack.map((group) => (
                        <section
                            key={group.title}
                            className="rounded-2xl border border-slate-200 bg-white/85 p-5 dark:border-slate-800 dark:bg-slate-900/80"
                        >
                            <h2 className="mb-3 font-semibold">
                                {group.title}
                            </h2>
                            <ul className="flex flex-wrap gap-2">
                                {group.items.map((item) => (
                                    <li
                                        key={item}
                                        className="rounded-full border border-sky-200 bg-sky-50 px-3 py-1 text-sm text-sky-900 dark:border-sky-900 dark:bg-sky-950 dark:text-sky-200"
                                    >
                                        {item}
                                    </li>
                                ))}
                            </ul>
                        </section>
                    ))}
                </div>
            </main>
        </div>
    );
}
