<?php

namespace App\Services;

use Illuminate\Console\Events\CommandFinished;
use Illuminate\Console\Events\CommandStarting;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Contracts\Queue\Job;
use Illuminate\Queue\Events\JobExceptionOccurred;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\Schema;

final class WorkerLifecycleSubscriber
{
    /** @var array<string, list<int>> */
    private array $commands = [];

    /** @var array<int, int> */
    private array $jobs = [];

    public function __construct(private BackgroundWorkerMonitor $monitor) {}

    public function subscribe(Dispatcher $events): void
    {
        $events->listen(CommandStarting::class, [$this, 'commandStart']);
        $events->listen(CommandFinished::class, [$this, 'commandEnd']);
        $events->listen(JobProcessing::class, [$this, 'jobStart']);
        $events->listen(JobProcessed::class, [$this, 'jobEnd']);
        $events->listen(JobExceptionOccurred::class, [$this, 'jobFailure']);
        $events->listen(JobFailed::class, [$this, 'jobFailure']);
    }

    private function safe(callable $fn): void
    {
        try {
            if (Schema::hasTable('background_worker_runs')) {
                $fn();
            }
        } catch (\Throwable $e) {
            // Monitoring must not interrupt business operations.
        }
    }

    public function commandStart(CommandStarting $event): void
    {
        $name = (string) $event->command;
        if (! str_starts_with($name, 'chipaxia:')) {
            return;
        }
        $this->safe(function () use ($name) {
            $this->commands[$name][] = $this->monitor->start($name);
        });
    }

    public function commandEnd(CommandFinished $event): void
    {
        $name = (string) $event->command;
        if (empty($this->commands[$name])) {
            return;
        }
        $id = array_pop($this->commands[$name]);
        $this->safe(fn () => $this->monitor->finish($id, $event->exitCode === 0, ['exit_code' => (int) $event->exitCode]));
    }

    public function jobStart(JobProcessing $event): void
    {
        $name = $event->job->resolveName();
        if (! str_starts_with($name, 'App\\Jobs\\')) {
            return;
        }
        $key = spl_object_id($event->job);
        $this->safe(function () use ($name, $key) {
            $this->jobs[$key] = $this->monitor->start($name);
        });
    }

    public function jobEnd(JobProcessed $event): void
    {
        $this->finishJob($event->job, true);
    }

    public function jobFailure(JobExceptionOccurred|JobFailed $event): void
    {
        $this->finishJob($event->job, false);
    }

    private function finishJob(Job $job, bool $success): void
    {
        $key = spl_object_id($job);
        if (! isset($this->jobs[$key])) {
            return;
        }
        $id = $this->jobs[$key];
        unset($this->jobs[$key]);
        $this->safe(fn () => $this->monitor->finish($id, $success));
    }
}
