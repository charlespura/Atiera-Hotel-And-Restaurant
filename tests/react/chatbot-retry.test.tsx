import { afterEach, describe, expect, it, vi } from 'vitest';
import { ChatbotRetry } from '@/lib/chatbot-retry';

function setup() {
    vi.useFakeTimers();
    const retry = vi.fn();
    const policy = new ChatbotRetry(
        (callback, delay) => Number(setTimeout(() => callback(), delay)),
        (timer) => clearTimeout(timer),
    );
    return { retry, policy };
}

afterEach(() => vi.useRealTimers());

describe('automatic chatbot retry', () => {
    it('waits for the cooldown and retries only once per question', () => {
        const { retry, policy } = setup();
        expect(policy.schedule(429, 5, true, retry)).toBe(true);
        vi.advanceTimersByTime(4999);
        expect(retry).not.toHaveBeenCalled();
        vi.advanceTimersByTime(1001);
        expect(retry).toHaveBeenCalledTimes(1);
        expect(policy.schedule(429, 5, true, retry)).toBe(false);
        policy.reset();
        expect(policy.schedule(429, 5, true, retry)).toBe(true);
    });

    it('cancels pending retries when cancelled or a new question starts', () => {
        const { retry, policy } = setup();
        policy.schedule(429, 5, true, retry);
        policy.cancel();
        vi.advanceTimersByTime(6000);
        expect(retry).not.toHaveBeenCalled();
        policy.reset();
        policy.schedule(429, 5, true, retry);
        policy.reset();
        vi.advanceTimersByTime(6000);
        expect(retry).not.toHaveBeenCalled();
    });

    it('does not retry daily limits, long waits, network failures or invalid delays', () => {
        const { retry, policy } = setup();
        for (const [status, delay, allowed] of [
            [429, 5, false],
            [429, 3600, true],
            [502, 5, true],
            [429, NaN, true],
            [429, -1, true],
        ] as const) {
            expect(policy.schedule(status, delay, allowed, retry)).toBe(false);
        }
        vi.runAllTimers();
        expect(retry).not.toHaveBeenCalled();
    });
});
