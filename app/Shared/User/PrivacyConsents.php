<?php

namespace App\Shared\User;

use App\Exceptions\RuleViolation;
use App\Hr3\TimeCheck\Hr3Files;
use App\Support\Audit\AuditTrail;
use App\Support\Db;
use Illuminate\Support\Facades\Schema;

/**
 * Data privacy answers of staff accounts (privacy_consents). Two separate things:
 *   hr_data  the notice about employment records. People confirm they read it; the records themselves are kept because
 *            of the employment contract and the law, so this is not a consent.
 *   face     face recognition at the time clock. A free yes or no that can be changed at any time. Without a yes the
 *            face service never gets the person's photo, HR cannot upload one, and a photo already kept is deleted.
 * Raise a version when its text changes in a way people must read again: everyone is then asked once more.
 */
final class PrivacyConsents
{
    public const HR_DATA = 'hr_data';

    public const FACE = 'face';

    /** @var array<string, string> notice => the version people answer today */
    public const VERSIONS = [self::HR_DATA => '2026-12-22', self::FACE => '2026-12-22'];

    /** Session key that remembers "nothing left to ask", so not every page reads the table. */
    private const SESSION_KEY = 'privacy_answered';

    public function __construct(private AuditTrail $audit) {}

    /** False until database/migrations/20270111_privacy_consents.sql is imported. */
    public function ready(): bool
    {
        return Schema::hasTable('privacy_consents');
    }

    /**
     * What the person still has to answer, for the window in the app frame. Null when there is nothing to ask.
     *
     * @return array{notice: bool, face: bool}|null
     */
    public function pending(string $userId): ?array
    {
        $answered = $userId.'|'.implode('|', self::VERSIONS);
        if (session(self::SESSION_KEY) === $answered || ! $this->ready()) {
            return null;
        }
        $pending = [
            'notice' => $this->latest($userId, self::HR_DATA) === null,
            'face' => $this->latest($userId, self::FACE) === null,
        ];
        if (! $pending['notice'] && ! $pending['face']) {
            session([self::SESSION_KEY => $answered]);

            return null;
        }

        return $pending;
    }

    /**
     * The person's last answer to today's version of a notice.
     *
     * @return array{decision: string, decided_at: string}|null
     */
    public function latest(string $userId, string $notice): ?array
    {
        /** @var array{decision: string, decided_at: string}|null */
        return Db::one('SELECT decision, decided_at FROM privacy_consents WHERE user_id = ? AND notice = ? AND version = ? ORDER BY consent_id DESC LIMIT 1',
            [$userId, $notice, self::VERSIONS[$notice]]);
    }

    /** @return list<array{consent_id: int, notice: string, version: string, decision: string, decided_at: string}> newest first */
    public function history(string $userId): array
    {
        /** @var list<array{consent_id: int, notice: string, version: string, decision: string, decided_at: string}> */
        return Db::all('SELECT consent_id, notice, version, decision, decided_at FROM privacy_consents WHERE user_id = ? ORDER BY consent_id DESC LIMIT 50', [$userId]);
    }

    public function acknowledge(string $userId, ?string $ip): void
    {
        if ($this->latest($userId, self::HR_DATA) !== null) {
            return;
        }
        $this->add($userId, self::HR_DATA, 'acknowledged', $ip);
        $this->audit->log('user.privacy.acknowledge', ['version' => self::VERSIONS[self::HR_DATA]],
            ['description' => 'Read the HR data privacy notice', 'target_user_id' => $userId]);
    }

    /** Yes or no to face recognition. A no also deletes the face photo kept for the time clock. */
    public function answerFace(string $userId, bool $agree, ?string $ip): void
    {
        $before = $this->latest($userId, self::FACE)['decision'] ?? null;
        $decision = $agree ? 'given' : ($before === 'given' ? 'withdrawn' : 'declined');
        if ($before === $decision || (! $agree && $before === 'withdrawn')) {
            return;
        }
        $photo = null;
        Db::tx(function () use ($userId, $agree, $decision, $ip, &$photo): void {
            $this->add($userId, self::FACE, $decision, $ip);
            if ($agree) {
                return;
            }
            $photo = (string) Db::val('SELECT reference_image FROM users WHERE user_id = ?', [$userId]);
            Db::exec('UPDATE users SET reference_image = NULL WHERE user_id = ?', [$userId]);
        });
        $removed = $photo !== null && $this->deletePhoto($photo);
        $this->audit->log('user.privacy.face', ['decision' => $decision, 'version' => self::VERSIONS[self::FACE], 'photo_deleted' => $removed],
            ['description' => 'Face recognition consent: '.$decision, 'target_user_id' => $userId]);
    }

    public function agreedToFace(string $userId): bool
    {
        return $this->ready() && ($this->latest($userId, self::FACE)['decision'] ?? null) === 'given';
    }

    /** Stops an upload of a clock-in face photo for someone who has not agreed to it. */
    public function requireFace(string $userId): void
    {
        if (! $this->agreedToFace($userId)) {
            throw new RuleViolation(__('This person has not agreed to face recognition, so a clock-in face photo cannot be saved. They can agree in their account menu, under Data privacy.'));
        }
    }

    /** @return array<string, string> user_id => last answer about face recognition, for the User accounts page */
    public function faceAnswers(): array
    {
        if (! $this->ready()) {
            return [];
        }
        $answers = [];
        foreach (Db::all('SELECT user_id, decision FROM privacy_consents WHERE notice = ? AND version = ? ORDER BY consent_id', [self::FACE, self::VERSIONS[self::FACE]]) as $row) {
            $answers[(string) $row['user_id']] = (string) $row['decision'];
        }

        return $answers;
    }

    private function add(string $userId, string $notice, string $decision, ?string $ip): void
    {
        Db::exec('INSERT INTO privacy_consents (user_id, notice, version, decision, ip_address, decided_at) VALUES (?, ?, ?, ?, ?, ?)',
            [$userId, $notice, self::VERSIONS[$notice], $decision, $ip, now()->format('Y-m-d H:i:s')]);
    }

    /** Deletes the file unless another account still points at it (old demo photos can be shared). */
    private function deletePhoto(string $stored): bool
    {
        $file = Hr3Files::abs($stored, 'faces');

        return $file !== null
            && Db::val('SELECT 1 FROM users WHERE reference_image = ? LIMIT 1', [$stored]) === null
            && @unlink($file);
    }
}
