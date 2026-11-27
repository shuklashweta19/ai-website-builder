<?php

namespace App\Jobs;

use App\Models\Project;
use App\Services\SiteGenerator;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class GenerateSiteJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(public readonly int $projectId) {}

    public function handle(SiteGenerator $generator): void
    {
        $project = Project::query()->find($this->projectId);
        if (! $project) {
            return;
        }

        $meta = is_array($project->chosen_candidate_json) ? $project->chosen_candidate_json : [];
        unset($meta['generation_error']);

        $project->update([
            'status' => 'generating',
            'chosen_candidate_json' => $meta,
        ]);

        try {
            $generator->generate($project);

            $project->update(['status' => 'generated']);
        } catch (Throwable $e) {
            $meta = is_array($project->chosen_candidate_json) ? $project->chosen_candidate_json : [];
            $meta['generation_error'] = $e->getMessage();

            $project->update([
                'status' => 'generation_failed',
                'chosen_candidate_json' => $meta,
            ]);
        }
    }
}
