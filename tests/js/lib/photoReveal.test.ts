import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';
import { createPhotoReveal } from '@/lib/photoReveal';

describe('createPhotoReveal', () => {
    beforeEach(() => vi.useFakeTimers());
    afterEach(() => vi.useRealTimers());

    it('reveals only the tapped photo', () => {
        const onChange = vi.fn();
        const reveal = createPhotoReveal(onChange);

        reveal.reveal(1);

        expect(reveal.isRevealed(1)).toBe(true);
        expect(reveal.isRevealed(2)).toBe(false);
        expect(onChange).toHaveBeenCalledTimes(1);
        expect([...onChange.mock.calls[0][0]]).toEqual([1]);
        reveal.dispose();
    });

    it('hides everything after a minute without activity', () => {
        const onChange = vi.fn();
        const reveal = createPhotoReveal(onChange);

        reveal.reveal(1);
        vi.advanceTimersByTime(59_999);
        expect(reveal.isRevealed(1)).toBe(true);

        vi.advanceTimersByTime(1);
        expect(reveal.isRevealed(1)).toBe(false);
        expect(onChange.mock.lastCall?.[0].size).toBe(0);
    });

    it('activity restarts the idle clock', () => {
        const reveal = createPhotoReveal(vi.fn());

        reveal.reveal(1);
        vi.advanceTimersByTime(50_000);
        reveal.activity();
        vi.advanceTimersByTime(50_000);
        expect(reveal.isRevealed(1)).toBe(true);

        vi.advanceTimersByTime(10_000);
        expect(reveal.isRevealed(1)).toBe(false);
    });

    it('hideAll hides at once', () => {
        const onChange = vi.fn();
        const reveal = createPhotoReveal(onChange);

        reveal.reveal(1);
        reveal.reveal(2);
        reveal.hideAll();

        expect(reveal.isRevealed(1)).toBe(false);
        expect(reveal.isRevealed(2)).toBe(false);
        expect(onChange.mock.lastCall?.[0].size).toBe(0);

        const calls = onChange.mock.calls.length;
        vi.advanceTimersByTime(60_000);
        expect(onChange).toHaveBeenCalledTimes(calls);
    });

    it('dispose stops the timer', () => {
        const onChange = vi.fn();
        const reveal = createPhotoReveal(onChange);

        reveal.reveal(1);
        reveal.dispose();
        const calls = onChange.mock.calls.length;
        vi.advanceTimersByTime(60_000);

        expect(onChange).toHaveBeenCalledTimes(calls);
    });
});
