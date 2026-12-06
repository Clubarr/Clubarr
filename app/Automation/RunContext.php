<?php

namespace App\Automation;

use App\Models\MediaRequest;
use App\Models\MediaServer;
use App\Models\ServerAccount;
use App\Models\User;
use App\Models\WorkflowRun;
use Illuminate\Database\Eloquent\Model;

/** What a node can see while a run goes: the run, its subject and the event. */
final class RunContext
{
    public function __construct(public readonly WorkflowRun $run, public readonly ?Model $subject) {}

    public function dryRun(): bool
    {
        return $this->run->dry_run;
    }

    /** The member the run is about: the subject, or the member of a server account or request. */
    public function member(): ?User
    {
        return match (true) {
            $this->subject instanceof User => $this->subject,
            $this->subject instanceof ServerAccount, $this->subject instanceof MediaRequest => $this->subject->user,
            default => null,
        };
    }

    /** The server the run is about: the subject, or a server account's server. */
    public function server(): ?MediaServer
    {
        return match (true) {
            $this->subject instanceof MediaServer => $this->subject,
            $this->subject instanceof ServerAccount => $this->subject->mediaServer,
            default => null,
        };
    }

    /** @return array<string, mixed> the audit entry's details that started the run */
    public function event(): array
    {
        return (array) ($this->run->context['event'] ?? []);
    }

    public function memberOrFail(): User
    {
        return $this->member() ?? throw ActionFailed::permanent(__('This step needs a member, and the run has none.'));
    }
}
