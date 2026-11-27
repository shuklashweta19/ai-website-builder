<?php

namespace App\Http\Controllers;

use App\Jobs\ReadSourceJob;
use App\Models\Project;
use App\Models\Source;
use App\Services\SourceReader\SourcePayloadFormatter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SourceController extends Controller
{
    public function index(string $token): View
    {
        $project = Project::query()
            ->where('token', $token)
            ->with(['sources' => fn ($query) => $query->withCount(['facts', 'menuItems', 'candidates'])->orderBy('id')])
            ->firstOrFail();

        return view('projects.sources', [
            'project' => $project,
            'initialPayload' => SourcePayloadFormatter::format($project),
        ]);
    }

    public function status(string $token): JsonResponse
    {
        $project = Project::query()
            ->where('token', $token)
            ->with(['sources' => fn ($query) => $query->withCount(['facts', 'menuItems', 'candidates'])->orderBy('id')])
            ->firstOrFail();

        return response()->json(SourcePayloadFormatter::format($project));
    }

    public function retry(Request $request, string $token, Source $source): JsonResponse|RedirectResponse
    {
        $project = $this->resolveProjectAndSource($token, $source);

        $source->update([
            'status' => 'pending',
            'error' => null,
        ]);
        $project->update(['status' => 'reading']);

        ReadSourceJob::dispatch($source->id);

        if ($request->expectsJson()) {
            $project->load(['sources' => fn ($query) => $query->withCount(['facts', 'menuItems', 'candidates'])->orderBy('id')]);

            return response()->json(SourcePayloadFormatter::format($project));
        }

        return back()->with('status', 'Source queued for retry.');
    }

    public function paste(Request $request, string $token, Source $source): JsonResponse|RedirectResponse
    {
        $project = $this->resolveProjectAndSource($token, $source);

        $data = $request->validate([
            'raw_text' => ['required', 'string', 'min:5', 'max:20000'],
        ]);

        $source->update([
            'raw_text' => trim($data['raw_text']),
            'status' => 'pending',
            'error' => null,
            'ai_response_json' => null,
        ]);
        $project->update(['status' => 'reading']);

        ReadSourceJob::dispatch($source->id);

        if ($request->expectsJson()) {
            $project->load(['sources' => fn ($query) => $query->withCount(['facts', 'menuItems', 'candidates'])->orderBy('id')]);

            return response()->json(SourcePayloadFormatter::format($project));
        }

        return back()->with('status', 'Pasted details queued for extraction.');
    }

    private function resolveProjectAndSource(string $token, Source $source): Project
    {
        $project = Project::query()->where('token', $token)->firstOrFail();

        if ($source->project_id !== $project->id) {
            abort(404);
        }

        return $project;
    }
}
