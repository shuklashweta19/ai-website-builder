<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreProjectRequest;
use App\Jobs\ReadSourceJob;
use App\Models\Project;
use App\Models\Source;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

class ProjectIntakeController extends Controller
{
    public function create(): View
    {
        return view('projects.create');
    }

    public function store(StoreProjectRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        $project = DB::transaction(function () use ($request, $validated): Project {
            $project = Project::create([
                'user_id' => Auth::check() ? Auth::id() : null,
                'business_name' => $validated['business_name'],
                'city' => $validated['city'] ?? null,
                'status' => 'reading',
            ]);

            $createdSources = [];

            foreach ($request->file('files', []) as $file) {
                $mime = strtolower((string) $file->getMimeType());
                $ext = strtolower((string) $file->getClientOriginalExtension());
                $isPdf = $mime === 'application/pdf' || $ext === 'pdf';

                $storedPath = Storage::disk('local')->putFile("projects/{$project->id}", $file);

                $createdSources[] = Source::create([
                    'project_id' => $project->id,
                    'type' => $isPdf ? 'pdf' : 'image',
                    'label' => $file->getClientOriginalName(),
                    'path' => $storedPath ?: null,
                    'status' => $storedPath ? 'pending' : 'failed',
                    'error' => $storedPath ? null : 'Could not store uploaded file on disk.',
                ]);
            }

            if (! empty($validated['website_url'])) {
                $host = parse_url($validated['website_url'], PHP_URL_HOST) ?: $validated['website_url'];
                $createdSources[] = Source::create([
                    'project_id' => $project->id,
                    'type' => 'website',
                    'label' => $host,
                    'url' => $validated['website_url'],
                    'status' => 'pending',
                ]);
            }

            if (! empty($validated['instagram_url'])) {
                $createdSources[] = Source::create([
                    'project_id' => $project->id,
                    'type' => 'social',
                    'label' => 'Instagram',
                    'url' => $validated['instagram_url'],
                    'status' => 'pending',
                ]);
            }

            if (! empty($validated['facebook_url'])) {
                $createdSources[] = Source::create([
                    'project_id' => $project->id,
                    'type' => 'social',
                    'label' => 'Facebook',
                    'url' => $validated['facebook_url'],
                    'status' => 'pending',
                ]);
            }

            if (! empty($validated['google_business_url'])) {
                $createdSources[] = Source::create([
                    'project_id' => $project->id,
                    'type' => 'search',
                    'label' => 'Google Business Profile',
                    'url' => $validated['google_business_url'],
                    'status' => 'pending',
                ]);
            } elseif ($request->boolean('run_web_search')) {
                $queryLabel = $validated['business_name'].(! empty($validated['city']) ? ', '.$validated['city'] : '');
                $createdSources[] = Source::create([
                    'project_id' => $project->id,
                    'type' => 'search',
                    'label' => "Web search: {$queryLabel}",
                    'status' => 'pending',
                ]);
            }

            if (! empty($validated['pasted_text'])) {
                $createdSources[] = Source::create([
                    'project_id' => $project->id,
                    'type' => 'pasted',
                    'label' => 'Owner notes',
                    'raw_text' => $validated['pasted_text'],
                    'status' => 'pending',
                ]);
            }

            if ($createdSources === []) {
                $project->update(['status' => 'review']);
            }

            $delaySeconds = 0;
            foreach ($createdSources as $source) {
                if ($source->status === 'pending') {
                    ReadSourceJob::dispatch($source->id)
                        ->delay(now()->addSeconds($delaySeconds))
                        ->afterCommit();
                    $delaySeconds += 2;
                }
            }

            return $project;
        });

        return redirect()->route('projects.sources', $project->token);
    }

    public function show(string $token): RedirectResponse
    {
        $project = Project::query()->where('token', $token)->firstOrFail();

        if ($project->status === 'published') {
            return redirect()->route('projects.published', $project->token);
        }

        if ($project->status === 'generated') {
            return redirect()->route('projects.editor', $project->token);
        }

        if (in_array($project->status, ['generating', 'generation_failed'], true)) {
            return redirect()->route('projects.generating', $project->token);
        }

        if (in_array($project->status, ['review', 'ready_to_generate'], true)) {
            return redirect()->route('projects.review', $project->token);
        }

        return redirect()->route('projects.sources', $project->token);
    }
}
