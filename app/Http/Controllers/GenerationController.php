<?php

namespace App\Http\Controllers;

use App\Jobs\GenerateSiteJob;
use App\Models\FactAudit;
use App\Models\Project;
use App\Services\ConflictDetector;
use App\Services\FactChecker;
use App\Support\FriendlyError;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class GenerationController extends Controller
{
    public function start(string $token, ConflictDetector $detector): RedirectResponse
    {
        $project = Project::query()->where('token', $token)->firstOrFail();

        $readiness = $detector->readiness($project);
        if (! $readiness['can_generate']) {
            return redirect()
                ->route('projects.review', $project->token)
                ->withErrors(['readiness' => implode(' ', $readiness['blockers'])]);
        }

        DB::transaction(function () use ($project): void {
            $unverified = $project->facts()->where('status', 'unverified')->get();
            foreach ($unverified as $fact) {
                // Never auto-use facts flagged with "evidence not found in source".
                if (($fact->metadata_json['flag'] ?? null) === 'evidence not found in source') {
                    continue;
                }
                $fact->update(['status' => 'confirmed']);
                FactAudit::create([
                    'fact_id' => $fact->id,
                    'action' => 'confirmed',
                    'old_value' => $fact->value,
                    'new_value' => $fact->value,
                    'by' => 'user',
                ]);
            }

            $meta = is_array($project->chosen_candidate_json) ? $project->chosen_candidate_json : [];
            unset($meta['generation_error']);

            $project->update([
                'status' => 'generating',
                'chosen_candidate_json' => $meta,
            ]);

            GenerateSiteJob::dispatch($project->id)->afterCommit();
        });

        return redirect()->route('projects.generating', $project->token);
    }

    public function show(string $token, FactChecker $factChecker): View
    {
        $project = Project::query()
            ->where('token', $token)
            ->with(['site.sections'])
            ->firstOrFail();

        return view('projects.generating', [
            'project' => $project,
            'initialPayload' => $this->formatPayload($project, $factChecker),
        ]);
    }

    public function status(string $token, FactChecker $factChecker): JsonResponse
    {
        $project = Project::query()
            ->where('token', $token)
            ->with(['site.sections'])
            ->firstOrFail();

        return response()->json($this->formatPayload($project, $factChecker));
    }

    /**
     * @return array<string, mixed>
     */
    private function formatPayload(Project $project, FactChecker $factChecker): array
    {
        $site = $project->site;
        $summary = $site ? $factChecker->summarizeSite($site) : null;

        return [
            'project' => [
                'token' => $project->token,
                'business_name' => $project->business_name,
                'status' => $project->status,
                'generation_error' => FriendlyError::forGeneration($project->chosen_candidate_json['generation_error'] ?? null),
            ],
            'done' => in_array($project->status, ['generated', 'generation_failed', 'published'], true),
            'site' => $site ? [
                'id' => $site->id,
                'slug' => $site->slug,
                'theme' => $site->theme,
                'trust_score' => $summary['trust_score'],
                'verified_count' => $summary['verified_count'],
                'wording_count' => $summary['wording_count'],
                'unsupported_count' => $summary['unsupported_count'],
                'sections' => $site->sections->map(fn ($sec): array => [
                    'id' => $sec->id,
                    'type' => $sec->type,
                    'label' => ucfirst(str_replace('_', ' & ', $sec->type)),
                    'position' => $sec->position,
                    'visible' => $sec->visible,
                    'sentences_count' => count($sec->content_json['sentences'] ?? []),
                ])->values()->all(),
            ] : null,
        ];
    }
}
