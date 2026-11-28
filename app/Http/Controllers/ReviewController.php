<?php

namespace App\Http\Controllers;

use App\Models\Candidate;
use App\Models\Fact;
use App\Models\FactAudit;
use App\Models\MenuItem;
use App\Models\Project;
use App\Models\Source;
use App\Services\ConflictDetector;
use App\Services\FactExtractor;
use App\Services\GeminiClient;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

class ReviewController extends Controller
{
    public function index(string $token, ConflictDetector $detector): View
    {
        $project = Project::query()
            ->where('token', $token)
            ->with([
                'sources' => fn ($q) => $q->orderBy('id'),
                'candidates' => fn ($q) => $q->orderByDesc('selected')->orderBy('id'),
                'menuItems.source',
                'facts.source',
            ])
            ->firstOrFail();

        $conflicts = $detector->detectConflicts($project);
        $missingFields = $detector->missingFields($project);
        $readiness = $detector->readiness($project);

        $activeFacts = $project->facts
            ->where('status', '!=', 'rejected')
            ->sortBy([['field', 'asc'], ['id', 'asc']])
            ->values();

        $menuGroups = $project->menuItems
            ->groupBy('source_id')
            ->map(function ($items) {
                return [
                    'source' => $items->first()?->source,
                    'items' => $items->sortBy('id')->values(),
                ];
            })
            ->values();

        $audits = FactAudit::query()
            ->whereIn('fact_id', $project->facts->pluck('id'))
            ->with('fact.source')
            ->orderByDesc('id')
            ->limit(50)
            ->get();

        $unextractedCount = $project->sources
            ->filter(fn (Source $s) => $s->status === 'ok' && filled($s->raw_text) && empty($s->ai_response_json))
            ->count();

        return view('projects.review', [
            'project' => $project,
            'candidates' => $project->candidates,
            'menuGroups' => $menuGroups,
            'conflicts' => $conflicts,
            'activeFacts' => $activeFacts,
            'missingFields' => $missingFields,
            'readiness' => $readiness,
            'audits' => $audits,
            'unextractedCount' => $unextractedCount,
        ]);
    }

    public function extractPending(string $token, FactExtractor $extractor, GeminiClient $gemini): RedirectResponse
    {
        $project = Project::query()->where('token', $token)->with('sources')->firstOrFail();

        if (! $gemini->isConfigured()) {
            return back()->withErrors(['extract' => 'GEMINI_API_KEY is not configured in .env.']);
        }

        $count = 0;
        foreach ($project->sources as $source) {
            if ($source->status === 'ok' && filled($source->raw_text) && empty($source->ai_response_json)) {
                try {
                    $extractor->extractFromText((string) $source->raw_text, $source);
                    $count++;
                } catch (Throwable $e) {
                    return back()->withErrors(['extract' => "Failed extracting {$source->label}: {$e->getMessage()}"]);
                }
            }
        }

        return back()->with('status', $count > 0 ? "Extracted facts from {$count} source(s)." : 'All processed sources are already extracted.');
    }

    public function selectCandidate(Request $request, string $token): RedirectResponse
    {
        $project = Project::query()->where('token', $token)->firstOrFail();

        $data = $request->validate([
            'candidate_id' => ['required', 'integer'],
        ]);

        $candidate = Candidate::query()
            ->where('project_id', $project->id)
            ->where('id', $data['candidate_id'])
            ->firstOrFail();

        DB::transaction(function () use ($project, $candidate): void {
            Candidate::query()
                ->where('project_id', $project->id)
                ->update(['selected' => false]);

            $candidate->update(['selected' => true]);

            $meta = is_array($project->chosen_candidate_json) ? $project->chosen_candidate_json : [];
            $meta['candidate'] = [
                'id' => $candidate->id,
                'name' => $candidate->name,
                'address' => $candidate->address,
                'phone' => $candidate->phone,
                'url' => $candidate->url,
            ];
            $project->update(['chosen_candidate_json' => $meta]);
        });

        return back()->with('status', "Selected business listing: {$candidate->name}.");
    }

    public function resolveConflict(Request $request, string $token, ConflictDetector $detector): RedirectResponse
    {
        $project = Project::query()->where('token', $token)->firstOrFail();

        $data = $request->validate([
            'field' => ['required', 'string', 'max:64'],
            'resolution' => ['required', 'in:choose,both,custom'],
            'normalized_value' => ['required_if:resolution,choose', 'nullable', 'string', 'max:512'],
            'primary_normalized' => ['nullable', 'string', 'max:512'],
            'custom_value' => ['required_if:resolution,custom', 'nullable', 'string', 'max:2000'],
        ]);

        $field = strtolower(trim($data['field']));
        $resolution = $data['resolution'];

        if ($resolution === 'both' && ! in_array($field, ConflictDetector::MULTI_ALLOWED_FIELDS, true)) {
            throw ValidationException::withMessages([
                'resolution' => "Keeping multiple values is not supported for {$field}.",
            ]);
        }

        $fieldFacts = $project->facts()
            ->where('field', $field)
            ->where('status', '!=', 'rejected')
            ->get();

        if ($fieldFacts->isEmpty()) {
            throw ValidationException::withMessages([
                'field' => 'No active facts found for this field.',
            ]);
        }

        DB::transaction(function () use ($project, $field, $resolution, $data, $fieldFacts): void {
            if ($resolution === 'choose') {
                $chosenNorm = (string) $data['normalized_value'];
                $matchedAny = false;

                foreach ($fieldFacts as $fact) {
                    $norm = $fact->normalized_value ?: ConflictDetector::normalize($field, $fact->value);
                    if ($norm === $chosenNorm) {
                        $matchedAny = true;
                        $meta = is_array($fact->metadata_json) ? $fact->metadata_json : [];
                        $meta['conflict_resolved'] = true;
                        $fact->update([
                            'status' => $fact->status === 'user_provided' ? 'user_provided' : 'confirmed',
                            'metadata_json' => $meta,
                        ]);

                        FactAudit::create([
                            'fact_id' => $fact->id,
                            'action' => 'confirmed',
                            'old_value' => $fact->value,
                            'new_value' => $fact->value,
                            'by' => 'user',
                        ]);
                    } else {
                        $fact->update(['status' => 'rejected']);

                        FactAudit::create([
                            'fact_id' => $fact->id,
                            'action' => 'rejected',
                            'old_value' => $fact->value,
                            'new_value' => null,
                            'by' => 'user',
                        ]);
                    }
                }

                if (! $matchedAny) {
                    throw ValidationException::withMessages([
                        'normalized_value' => 'Selected candidate value no longer matches any active fact.',
                    ]);
                }

                return;
            }

            if ($resolution === 'both') {
                $primaryNorm = $data['primary_normalized'] ?? null;
                $assignedPrimary = false;

                foreach ($fieldFacts as $fact) {
                    $norm = $fact->normalized_value ?: ConflictDetector::normalize($field, $fact->value);
                    $role = 'secondary';
                    if ($primaryNorm !== null && $norm === $primaryNorm) {
                        $role = 'primary';
                        $assignedPrimary = true;
                    } elseif ($primaryNorm === null && ! $assignedPrimary) {
                        $role = 'primary';
                        $assignedPrimary = true;
                    }

                    $meta = is_array($fact->metadata_json) ? $fact->metadata_json : [];
                    $meta['conflict_resolved'] = true;
                    $meta['role'] = $role;

                    $fact->update([
                        'status' => $fact->status === 'user_provided' ? 'user_provided' : 'confirmed',
                        'metadata_json' => $meta,
                    ]);

                    FactAudit::create([
                        'fact_id' => $fact->id,
                        'action' => 'confirmed_both',
                        'old_value' => $fact->value,
                        'new_value' => "{$fact->value} ({$role})",
                        'by' => 'user',
                    ]);
                }

                return;
            }

            // resolution === 'custom'
            $customValue = trim((string) $data['custom_value']);
            if ($customValue === '') {
                throw ValidationException::withMessages([
                    'custom_value' => 'Please enter a custom value.',
                ]);
            }

            foreach ($fieldFacts as $fact) {
                $fact->update(['status' => 'rejected']);

                FactAudit::create([
                    'fact_id' => $fact->id,
                    'action' => 'rejected',
                    'old_value' => $fact->value,
                    'new_value' => null,
                    'by' => 'user',
                ]);
            }

            $newFact = Fact::create([
                'project_id' => $project->id,
                'source_id' => null,
                'field' => $field,
                'value' => $customValue,
                'normalized_value' => ConflictDetector::normalize($field, $customValue),
                'evidence' => 'Custom value entered by business owner during conflict review.',
                'metadata_json' => ['conflict_resolved' => true],
                'source_updated_at' => now(),
                'confidence' => 1.0,
                'status' => 'user_provided',
            ]);

            FactAudit::create([
                'fact_id' => $newFact->id,
                'action' => 'custom_value',
                'old_value' => null,
                'new_value' => $customValue,
                'by' => 'user',
            ]);
        });

        $label = ucfirst(str_replace('_', ' ', $field));

        return back()->with('status', "Resolved conflict for {$label}.");
    }

    public function confirmMenuItems(Request $request, string $token): RedirectResponse
    {
        $project = Project::query()->where('token', $token)->firstOrFail();

        $data = $request->validate([
            'items' => ['nullable', 'array'],
            'items.*.name' => ['required_with:items.*', 'string', 'max:255'],
            'items.*.price' => ['nullable', 'string', 'max:64'],
            'items.*.description' => ['nullable', 'string', 'max:1000'],
            'items.*.confirmed' => ['nullable', 'boolean'],
            'items.*.delete' => ['nullable', 'boolean'],
        ]);

        DB::transaction(function () use ($project, $data): void {
            foreach (($data['items'] ?? []) as $itemId => $row) {
                $menuItem = MenuItem::query()
                    ->where('project_id', $project->id)
                    ->where('id', (int) $itemId)
                    ->first();

                if (! $menuItem) {
                    continue;
                }

                if (! empty($row['delete'])) {
                    $menuItem->delete();
                    continue;
                }

                $menuItem->update([
                    'name' => trim((string) $row['name']),
                    'price' => isset($row['price']) && trim((string) $row['price']) !== '' ? trim((string) $row['price']) : null,
                    'description' => isset($row['description']) && trim((string) $row['description']) !== '' ? trim((string) $row['description']) : null,
                    'confirmed' => ! empty($row['confirmed']),
                ]);
            }
        });

        $confirmedCount = $project->menuItems()->where('confirmed', true)->count();

        return back()->with('status', "Saved menu confirmations ({$confirmedCount} confirmed item(s)).");
    }

    public function storeFact(Request $request, string $token): RedirectResponse
    {
        $project = Project::query()->where('token', $token)->firstOrFail();

        $data = $request->validate([
            'field' => ['required', 'string', 'max:64'],
            'value' => ['required', 'string', 'max:2000'],
        ]);

        $field = mb_substr(strtolower(trim($data['field'])), 0, 64);
        $value = trim($data['value']);

        DB::transaction(function () use ($project, $field, $value): void {
            $fact = Fact::create([
                'project_id' => $project->id,
                'source_id' => null,
                'field' => $field,
                'value' => $value,
                'normalized_value' => ConflictDetector::normalize($field, $value),
                'evidence' => 'Provided directly by business owner on Review screen.',
                'metadata_json' => ['source_type' => 'user_provided'],
                'source_updated_at' => now(),
                'confidence' => 1.0,
                'status' => 'user_provided',
            ]);

            FactAudit::create([
                'fact_id' => $fact->id,
                'action' => 'user_provided',
                'old_value' => null,
                'new_value' => $value,
                'by' => 'user',
            ]);

            $meta = is_array($project->chosen_candidate_json) ? $project->chosen_candidate_json : [];
            if (! empty($meta['skipped_fields']) && is_array($meta['skipped_fields'])) {
                $meta['skipped_fields'] = array_values(array_diff($meta['skipped_fields'], [$field]));
                $project->update(['chosen_candidate_json' => $meta]);
            }
        });

        return back()->with('status', 'Added fact for '.ucfirst(str_replace('_', ' ', $field)).'.');
    }

    public function skipMissing(Request $request, string $token): RedirectResponse
    {
        $project = Project::query()->where('token', $token)->firstOrFail();

        $data = $request->validate([
            'field' => ['required', 'string', 'max:64'],
        ]);

        $field = strtolower(trim($data['field']));
        $meta = is_array($project->chosen_candidate_json) ? $project->chosen_candidate_json : [];
        $skipped = is_array($meta['skipped_fields'] ?? null) ? $meta['skipped_fields'] : [];

        if (! in_array($field, $skipped, true)) {
            $skipped[] = $field;
            $meta['skipped_fields'] = $skipped;
            $project->update(['chosen_candidate_json' => $meta]);
        }

        return back()->with('status', 'Skipped '.ucfirst(str_replace('_', ' ', $field)).' prompt.');
    }

    public function updateFact(Request $request, string $token, Fact $fact): RedirectResponse
    {
        $project = $this->resolveProjectAndFact($token, $fact);

        $data = $request->validate([
            'value' => ['required', 'string', 'max:2000'],
            'action' => ['nullable', 'in:save,confirm'],
        ]);

        $newValue = trim($data['value']);
        $oldValue = $fact->value;
        $changed = $newValue !== $oldValue;

        DB::transaction(function () use ($fact, $newValue, $oldValue, $changed): void {
            $newStatus = $changed
                ? 'user_provided'
                : ($fact->status === 'user_provided' ? 'user_provided' : 'confirmed');

            $fact->update([
                'value' => $newValue,
                'normalized_value' => ConflictDetector::normalize($fact->field, $newValue),
                'status' => $newStatus,
                'metadata_json' => array_merge(
                    is_array($fact->metadata_json) ? $fact->metadata_json : [],
                    ['evidence_verified' => true, 'flag' => null]
                ),
            ]);

            FactAudit::create([
                'fact_id' => $fact->id,
                'action' => $changed ? 'edited' : 'confirmed',
                'old_value' => $oldValue,
                'new_value' => $newValue,
                'by' => 'user',
            ]);
        });

        return back()->with('status', $changed ? 'Fact updated and confirmed.' : 'Fact confirmed.');
    }

    public function destroyFact(string $token, Fact $fact): RedirectResponse
    {
        $this->resolveProjectAndFact($token, $fact);

        DB::transaction(function () use ($fact): void {
            $oldValue = $fact->value;
            $fact->update(['status' => 'rejected']);

            FactAudit::create([
                'fact_id' => $fact->id,
                'action' => 'rejected',
                'old_value' => $oldValue,
                'new_value' => null,
                'by' => 'user',
            ]);
        });

        return back()->with('status', 'Fact removed and preserved in audit history.');
    }

    public function previewSource(string $token, Source $source): BinaryFileResponse
    {
        $project = Project::query()->where('token', $token)->firstOrFail();

        if ($source->project_id !== $project->id || empty($source->path) || ! Storage::disk('local')->exists($source->path)) {
            abort(404);
        }

        $mime = strtolower((string) Storage::disk('local')->mimeType($source->path));
        if (! str_starts_with($mime, 'image/')) {
            abort(404);
        }

        return response()->file(Storage::disk('local')->path($source->path));
    }

    public function confirmReady(string $token, ConflictDetector $detector): RedirectResponse
    {
        $project = Project::query()->where('token', $token)->firstOrFail();
        $readiness = $detector->readiness($project);

        if (! $readiness['can_generate']) {
            return back()->withErrors(['readiness' => implode(' ', $readiness['blockers'])]);
        }

        DB::transaction(function () use ($project): void {
            $unverified = $project->facts()->where('status', 'unverified')->get();
            foreach ($unverified as $fact) {
                // Never auto-confirm facts whose evidence quote was not found in the source text.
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

            $project->update(['status' => 'ready_to_generate']);
        });

        return back()->with('status', 'All facts and selections are confirmed! Website generation is ready for the next module.');
    }

    private function resolveProjectAndFact(string $token, Fact $fact): Project
    {
        $project = Project::query()->where('token', $token)->firstOrFail();

        if ($fact->project_id !== $project->id) {
            abort(404);
        }

        return $project;
    }
}
