<?php

namespace App\Domain\Reminders;

use App\Models\InternalActivity;
use App\Models\Project;
use App\Models\User;
use App\Notifications\ActivityDeadlineReminder;
use App\Notifications\DeadlineReminder;
use App\Notifications\MaterialOverdueReminder;
use App\Notifications\ProjectReadyReminder;
use App\Notifications\ProjectReminder;
use App\Notifications\ReminderDigest;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Throwable;

class ReminderService
{
    private const TIMEZONE = 'Europe/Rome';

    /** Internal activities are reminded from this many days before their due date. */
    public const ACTIVITY_DAYS_BEFORE = 2;

    /**
     * Reminders sent during this run, grouped by user, for the daily email.
     *
     * @var array<int, array{user: User, items: array<int, array{title: string, message: string, url: string}>}>
     */
    private array $digest = [];

    /**
     * Sends the daily reminders to project owners; returns how many were sent.
     */
    public function run(CarbonImmutable $today): int
    {
        $sent = 0;
        $this->digest = [];

        Project::query()
            ->whereNotNull('owner_id')
            ->with(['owner', 'materials'])
            ->each(function (Project $project) use ($today, &$sent) {
                $workflow = $project->workflow();

                if (! $project->owner || $workflow->isFinal($project->status)) {
                    return;
                }

                if ($project->status === $workflow->ready()) {
                    $sent += $this->send($project, new ProjectReadyReminder($project), $today);
                }

                if ($workflow->deadlineDays($project->status) !== null
                    && $project->due_date !== null
                    && $today->format('Y-m-d') >= $project->due_date->format('Y-m-d')) {
                    $sent += $this->send($project, new DeadlineReminder($project), $today);
                }

                $kinds = $project->lateMaterials($today)
                    ->map(fn ($m) => mb_strtolower($m->kind->label()))
                    ->all();

                if ($kinds !== []) {
                    $sent += $this->send($project, new MaterialOverdueReminder($project, $kinds), $today);
                }
            });

        $sent += $this->remindActivities($today);

        $this->sendDigests();

        return $sent;
    }

    /**
     * One email per person with everything they were reminded of today. A mail failure
     * (SMTP down, wrong credentials) is logged and never stops the in-app reminders.
     */
    private function sendDigests(): void
    {
        foreach ($this->digest as ['user' => $user, 'items' => $items]) {
            if (! $user->is_active || blank($user->email)) {
                continue;
            }

            try {
                $user->notify(new ReminderDigest($items));
            } catch (Throwable $e) {
                report($e);
            }
        }
    }

    private function collect(User $user, string $title, string $message, string $url): void
    {
        $this->digest[$user->id]['user'] = $user;
        $this->digest[$user->id]['items'][] = ['title' => $title, 'message' => $message, 'url' => $url];
    }

    /**
     * Open internal activities with an owner, due within ACTIVITY_DAYS_BEFORE days or already overdue:
     * one reminder a day until they are completed.
     */
    private function remindActivities(CarbonImmutable $today): int
    {
        $sent = 0;
        $limit = $today->addDays(self::ACTIVITY_DAYS_BEFORE)->format('Y-m-d');

        InternalActivity::query()
            ->open()
            ->whereNotNull('owner_id')
            ->whereNotNull('due_date')
            ->whereDate('due_date', '<=', $limit)
            ->with('owner')
            ->each(function (InternalActivity $activity) use ($today, &$sent) {
                if (! $activity->owner || $this->sentToday(ActivityDeadlineReminder::class, 'internal_activity_id', $activity->id, $today)) {
                    return;
                }

                $notification = new ActivityDeadlineReminder($activity, $today);
                $activity->owner->notify($notification);
                $this->collect($activity->owner, $activity->name, $notification->message(), $activity->detailUrl());
                $sent++;
            });

        return $sent;
    }

    private function send(Project $project, ProjectReminder $notification, CarbonImmutable $today): int
    {
        if ($this->alreadySent($project, $notification, $today)) {
            return 0;
        }

        $project->owner->notify($notification);
        $this->collect($project->owner, $project->name, $notification->message(), $project->detailUrl());

        return 1;
    }

    private function alreadySent(Project $project, ProjectReminder $notification, CarbonImmutable $today): bool
    {
        return $this->sentToday($notification::class, 'project_id', $project->id, $today);
    }

    private function sentToday(string $type, string $key, int $id, CarbonImmutable $today): bool
    {
        // The day is the calendar date in Rome, converted to the storage timezone.
        $start = CarbonImmutable::parse($today->format('Y-m-d'), self::TIMEZONE)->startOfDay();
        $appTz = config('app.timezone');

        return DB::table('notifications')
            ->where('type', $type)
            ->where('data->'.$key, $id)
            ->where('created_at', '>=', $start->setTimezone($appTz)->format('Y-m-d H:i:s'))
            ->where('created_at', '<=', $start->endOfDay()->setTimezone($appTz)->format('Y-m-d H:i:s'))
            ->exists();
    }
}
