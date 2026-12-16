/** The shapes ATIERAbot's answers and settings take (see app/Http/Controllers/Shared/ChatbotController.php). */
export type ChatLink = { url: string; title: string; number?: number };
export type PendingAction = { token: string; expires_at: number };
export type ChatReport = { csv: string; filename: string };
export type ChatAnswer = {
    reply?: string;
    answer?: string;
    message?: string;
    error?: string | { message?: string };
    provider?: string;
    checked_at?: string;
    intent?: string;
    response_id?: string;
    success?: boolean;
    data_available?: boolean;
    limit_source?: string;
    retry_after?: number;
    retryable?: boolean;
    feedback?: {
        available: boolean;
        rating?: 'helpful' | 'incorrect' | null;
        detail_submitted: boolean;
    };
    links?: ChatLink[];
    sources?: ChatLink[];
    report?: ChatReport;
    pending_action?: PendingAction;
    action_preview?: boolean;
    card?: {
        title: string;
        date?: string;
        scope?: string;
        summary?: string;
        note?: string;
        items: {
            heading?: string;
            fields: { label: string; value: string }[];
        }[];
    };
};
export type StreamFinal = { status: number; body: ChatAnswer };

export type ChatbotConfig = {
    userId: string;
    basePath: string;
    links: Record<string, { url: string }>;
    csrfToken: string;
};
