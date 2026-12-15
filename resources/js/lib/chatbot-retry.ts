/** One automatic retry per question, only for a short, explicitly retryable cooldown. */
export class ChatbotRetry {
    private timer: number | null = null;
    private attempts = 0;

    constructor(
        private later: (callback: () => void, milliseconds: number) => number,
        private clear: (timer: number) => void,
    ) {}

    reset() {
        this.cancel();
        this.attempts = 0;
    }

    cancel() {
        if (this.timer !== null) this.clear(this.timer);
        this.timer = null;
    }

    schedule(
        status: number,
        seconds: number,
        retryable: boolean,
        retry: () => void,
    ) {
        this.cancel();
        if (
            status !== 429 ||
            !retryable ||
            !Number.isFinite(seconds) ||
            seconds <= 0 ||
            seconds > 60 ||
            this.attempts >= 1
        )
            return false;
        this.attempts++;
        // Small random spread prevents simultaneous clients from all retrying together.
        this.timer = this.later(
            () => {
                this.timer = null;
                retry();
            },
            seconds * 1000 + Math.floor(Math.random() * 1000),
        );
        return true;
    }
}
