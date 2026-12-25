<?php

namespace App\Shared\User;

use App\Support\Audit\AuditTrail;
use App\Support\Db;
use Carbon\CarbonImmutable;
use Throwable;

/**
 * My settings (legacy app/Shared/User/AccountSettingsService.php and the ChatbotReviewStore calls of
 * shared/user/setting.php): two-factor status, the linked Discord account, and the ATIERAbot answers this person
 * shared for review (deleted 90 days after sharing).
 */
final class AccountSettingsService
{
    /** ChatbotReview::RETENTION_DAYS. */
    public const REVIEW_RETENTION_DAYS = 90;

    public function __construct(private AuditTrail $audit) {}

    public function twoFactorEnabled(string $userId): bool
    {
        return (int) (Db::val('SELECT two_factor_enabled FROM users WHERE user_id = ?', [$userId]) ?? 0) === 1;
    }

    /**
     * The linked Discord account (discord_id, username), or null.
     *
     * @return array<string, mixed>|null
     */
    public function discordAccount(string $employeeId): ?array
    {
        return $employeeId === '' ? null : Db::one('SELECT discord_id, username FROM employee_discord WHERE employee_id = ?', [$employeeId]);
    }

    public function disconnectDiscord(string $employeeId): void
    {
        Db::exec('DELETE FROM employee_discord WHERE employee_id = ?', [$employeeId]);
    }

    /** Whether the chatbot review table is imported (ChatbotReviewStore::ready()). */
    public function reviewReady(): bool
    {
        try {
            Db::all('SELECT 1 FROM chatbot_review_items LIMIT 1');

            return true;
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * What this person shared, newest first, after removing what is past its 90 days (legacy purge() on every page).
     *
     * @return list<array<string, mixed>>
     */
    public function sharedAnswers(string $userId): array
    {
        Db::exec('DELETE FROM chatbot_review_items WHERE expires_at < ?', [CarbonImmutable::now()->format('Y-m-d H:i:s')]);

        return Db::all('SELECT review_id, reason, question, status, created_at, expires_at FROM chatbot_review_items WHERE user_id = ? ORDER BY created_at DESC LIMIT 100', [$userId]);
    }

    /** Deletes everything this person shared; audited chatbot.review_shared_deleted. Returns how many. */
    public function deleteSharedAnswers(string $userId): int
    {
        $deleted = Db::exec('DELETE FROM chatbot_review_items WHERE user_id = ?', [$userId]);
        $this->audit->log('chatbot.review_shared_deleted', ['deleted' => $deleted], ['description' => 'Deleted the ATIERAbot answers they had shared for review']);

        return $deleted;
    }
}
