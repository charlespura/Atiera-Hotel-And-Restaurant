<?php

namespace App\Support\Mail;

use App\Support\Notifications\Notifier;

/** The bell notification staff get when an email to a guest or applicant could not be sent: who is told, about what. */
final readonly class StaffNote
{
    public function __construct(
        public string $permission,
        public ?string $departmentId,
        public string $source,
        public string $sourceId,
        public string $title,
        public string $message,
    ) {}

    public function send(): void
    {
        app(Notifier::class)->permission($this->permission, $this->departmentId, $this->source, $this->sourceId, $this->title, $this->message);
    }
}
