<?php

namespace App\Http\Controllers;

use App\Models\Candidate;
use App\Models\Fact;
use App\Models\FactAudit;
use App\Models\MenuItem;
use App\Models\Project;
use App\Models\Source;
use App\Services\BusinessCategoryDetector;
use App\Services\ConflictDetector;
use App\Services\FactExtractor;
use App\Services\GeminiClient;
use App\Support\FriendlyError;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

class ReviewController extends Controller
{
    public function index(string $token, ConflictDetector $detector, BusinessCategoryDetector $categoryDetector): View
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

        $confirmedCategoryFact = $project->facts
            ->where('field', 'business_category')
            ->whereIn('status', ['confirmed', 'user_provided'])
            ->sortByDesc('id')
            ->first();
        $suggestedCategory = $confirmedCategoryFact?->value ?? $categoryDetector->detect($project, false);

        $activeFacts = $project->facts
            ->where('status', '!=', 'rejected')
            ->where('field', '!=', 'business_category')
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

        $serializedMenuGroups = $menuGroups->map(function (array $group) use ($project): array {
            /** @var Source|null $source */
            $source = $group['source'];

            return [
                'source_id' => $source?->id,
                'source_label' => $source?->label ?? 'Uploaded file',
                'source_type' => $source?->type ?? 'document',
                'preview_url' => ($source && $source->type === 'image' && $source->path)
                    ? route('projects.sources.preview', [$project->token, $source->id])
                    : null,
                'items' => $group['items']->map(fn (MenuItem $item) => $this->serializeMenuItem($item))->values()->all(),
            ];
        })->values()->all();

        $audits = FactAudit::query()
            ->whereIn('fact_id', $project->facts->pluck('id'))
            ->with('fact.source')
            ->orderByDesc('id')
            ->limit(50)
            ->get();

        $unextractedCount = $project->sources
            ->filter(fn (Source $s) => $s->status === 'ok' && filled($s->raw_text) && empty($s->ai_response_json))
            ->count();

        $reviewSummary = $this->buildReviewSummary($project, $detector);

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
            'categories' => config('themes.categories', []),
            'suggestedCategory' => $suggestedCategory,
            'confirmedCategoryFact' => $confirmedCategoryFact,
            'initialReviewState' => [
                'token' => $project->token,
                'summary' => $reviewSummary,
                'categories' => config('themes.categories', []),
                'selected_category' => $suggestedCategory,
                'category_confirmed' => $confirmedCategoryFact !== null,
                'candidates' => $project->candidates->map(fn (Candidate $c) => [
                    'id' => $c->id,
                    'name' => $c->name,
                    'address' => $c->address,
                    'phone' => $c->phone,
                    'url' => $c->url,
                    'selected' => (bool) $c->selected,
                ])->values()->all(),
                'menu_groups' => $serializedMenuGroups,
                'conflicts' => $conflicts,
                'facts' => $activeFacts->map(fn (Fact $f) => $this->serializeFact($f))->values()->all(),
                'missing_fields' => collect($missingFields)->map(fn (array $meta, string $field) => array_merge($meta, ['field' => $field]))->values()->all(),
                'audits' => $audits->map(fn (FactAudit $a) => [
                    'id' => $a->id,
                    'action' => str_replace('_', ' ', $a->action),
                    'field' => str_replace('_', ' ', (string) $a->fact?->field),
                    'old_value' => $a->old_value,
                    'new_value' => $a->new_value,
                    'when' => $a->created_at?->diffForHumans(),
                ])->values()->all(),
            ],
        ]);
    }

    public function extractPending(string $token, FactExtractor $extractor, GeminiClient $gemini): RedirectResponse
    {
        $project = Project::query()->where('token', $token)->with('sources')->firstOrFail();

        if (! $gemini->isConfigured()) {
            return back()->withErrors(['extract' => 'We need an active AI setup before reading waiting items.']);
        }

        $count = 0;
        foreach ($project->sources as $source) {
            if ($source->status === 'ok' && filled($source->raw_text) && empty($source->ai_response_json)) {
                try {
                    $extractor->extractFromText((string) $source->raw_text, $source);
                    $count++;
                } catch (Throwable $e) {
                    $friendly = FriendlyError::forSource($e->getMessage(), $source->type, $source->label);

                    return back()->withErrors(['extract' => $friendly['message']]);
                }
            }
        }

        return back()->with('status', $count > 0 ? "Extracted facts from {$count} source(s)." : 'All processed sources are already extracted.');
    }

    public function selectCandidate(Request $request, string $token, ConflictDetector $detector): JsonResponse|RedirectResponse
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

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'message' => "Chosen business listing: {$candidate->name}.",
                'chosen_candidate_id' => $candidate->id,
                'chosen_candidate_name' => $candidate->name,
                'summary' => $this->buildReviewSummary($project, $detector),
            ]);
        }

        return redirect()
            ->to(route('projects.review', $project->token).'#candidates')
            ->with('status', "Chosen business listing: {$candidate->name}.");
    }

    public function confirmCategory(Request $request, string $token, BusinessCategoryDetector $categoryDetector, ConflictDetector $detector): JsonResponse|RedirectResponse
    {
        $project = Project::query()->where('token', $token)->with('site')->firstOrFail();

        $data = $request->validate([
            'category' => ['required', 'string', Rule::in(config('themes.categories', []))],
        ]);

        $category = $data['category'];

        DB::transaction(function () use ($project, $category, $categoryDetector): void {
            Fact::query()
                ->where('project_id', $project->id)
                ->where('field', 'business_category')
                ->where('status', '!=', 'rejected')
                ->update(['status' => 'rejected']);

            $fact = Fact::create([
                'project_id' => $project->id,
                'source_id' => null,
                'field' => 'business_category',
                'value' => $category,
                'normalized_value' => strtolower($category),
                'evidence' => 'Confirmed by owner on review',
                'metadata_json' => ['source_type' => 'user_provided', 'source_label' => 'Owner input'],
                'confidence' => 1.0,
                'status' => 'user_provided',
            ]);

            FactAudit::create([
                'fact_id' => $fact->id,
                'action' => 'user_provided',
                'old_value' => null,
                'new_value' => $category,
                'by' => 'user',
            ]);

            if ($project->site) {
                $project->site->update(['theme' => $categoryDetector->presetForCategory($category)]);
            }
        });

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'message' => "Saved business category: {$category}.",
                'category' => $category,
                'summary' => $this->buildReviewSummary($project, $detector),
            ]);
        }

        return redirect()
            ->to(route('projects.review', $project->token).'#category')
            ->with('status', "Saved business category: {$category}.");
    }

    public function resolveConflict(Request $request, string $token, ConflictDetector $detector): JsonResponse|RedirectResponse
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

        if ($request->expectsJson()) {
            $activeFieldFacts = $project->facts()
                ->with('source')
                ->where('field', $field)
                ->orderBy('id')
                ->get()
                ->map(fn (Fact $f) => $this->serializeFact($f))
                ->values()
                ->all();

            return response()->json([
                'ok' => true,
                'message' => "Resolved {$label}.",
                'field' => $field,
                'field_facts' => $activeFieldFacts,
                'conflicts' => $detector->detectConflicts($project->fresh(['facts.source', 'sources'])),
                'summary' => $this->buildReviewSummary($project, $detector),
            ]);
        }

        return redirect()
            ->to(route('projects.review', $project->token).'#conflicts')
            ->with('status', "Resolved conflict for {$label}.");
    }

    public function confirmMenuItems(Request $request, string $token, ConflictDetector $detector): JsonResponse|RedirectResponse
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

        $updated = [];
        $deletedIds = [];

        DB::transaction(function () use ($project, $data, &$updated, &$deletedIds): void {
            foreach (($data['items'] ?? []) as $itemId => $row) {
                $menuItem = MenuItem::query()
                    ->where('project_id', $project->id)
                    ->where('id', (int) $itemId)
                    ->first();

                if (! $menuItem) {
                    continue;
                }

                if (! empty($row['delete'])) {
                    $deletedIds[] = $menuItem->id;
                    $menuItem->delete();
                    continue;
                }

                $menuItem->update([
                    'name' => trim((string) $row['name']),
                    'price' => isset($row['price']) && trim((string) $row['price']) !== '' ? trim((string) $row['price']) : null,
                    'description' => isset($row['description']) && trim((string) $row['description']) !== '' ? trim((string) $row['description']) : null,
                    'confirmed' => ! empty($row['confirmed']),
                ]);

                $updated[] = $this->serializeMenuItem($menuItem->fresh());
            }
        });

        $confirmedCount = $project->menuItems()->where('confirmed', true)->count();

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'message' => "Saved ({$confirmedCount} confirmed).",
                'items' => $updated,
                'deleted_ids' => $deletedIds,
                'summary' => $this->buildReviewSummary($project, $detector),
            ]);
        }

        return redirect()
            ->to(route('projects.review', $project->token).'#menu')
            ->with('status', "Saved menu confirmations ({$confirmedCount} confirmed item(s)).");
    }

    public function storeFact(Request $request, string $token, ConflictDetector $detector): JsonResponse|RedirectResponse
    {
        $project = Project::query()->where('token', $token)->firstOrFail();

        $data = $request->validate([
            'field' => ['required', 'string', 'max:64'],
            'value' => ['required', 'string', 'max:2000'],
        ]);

        $field = mb_substr(strtolower(trim($data['field'])), 0, 64);
        $value = trim($data['value']);

        $createdFact = DB::transaction(function () use ($project, $field, $value): Fact {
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

            return $fact;
        });

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'message' => 'Saved.',
                'fact' => $this->serializeFact($createdFact->load('source')),
                'missing_fields' => collect($detector->missingFields($project->fresh()))->map(fn (array $meta, string $f) => array_merge($meta, ['field' => $f]))->values()->all(),
                'summary' => $this->buildReviewSummary($project, $detector),
            ]);
        }

        return redirect()
            ->to(route('projects.review', $project->token).'#facts')
            ->with('status', 'Added fact for '.ucfirst(str_replace('_', ' ', $field)).'.');
    }

    public function skipMissing(Request $request, string $token, ConflictDetector $detector): JsonResponse|RedirectResponse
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

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'message' => 'Skipped.',
                'field' => $field,
                'missing_fields' => collect($detector->missingFields($project->fresh()))->map(fn (array $m, string $f) => array_merge($m, ['field' => $f]))->values()->all(),
                'summary' => $this->buildReviewSummary($project, $detector),
            ]);
        }

        return redirect()
            ->to(route('projects.review', $project->token).'#gaps')
            ->with('status', 'Skipped '.ucfirst(str_replace('_', ' ', $field)).' prompt.');
    }

    public function updateFact(Request $request, string $token, Fact $fact, ConflictDetector $detector): JsonResponse|RedirectResponse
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

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'message' => 'Saved',
                'fact' => $this->serializeFact($fact->fresh('source')),
                'conflicts' => $detector->detectConflicts($project->fresh(['facts.source', 'sources'])),
                'summary' => $this->buildReviewSummary($project, $detector),
            ]);
        }

        return redirect()
            ->to(route('projects.review', $project->token).'#facts')
            ->with('status', $changed ? 'Fact updated and confirmed.' : 'Fact confirmed.');
    }

    public function destroyFact(Request $request, string $token, Fact $fact, ConflictDetector $detector): JsonResponse|RedirectResponse
    {
        $project = $this->resolveProjectAndFact($token, $fact);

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

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'message' => 'Rejected',
                'fact' => $this->serializeFact($fact->fresh('source')),
                'conflicts' => $detector->detectConflicts($project->fresh(['facts.source', 'sources'])),
                'summary' => $this->buildReviewSummary($project, $detector),
            ]);
        }

        return redirect()
            ->to(route('projects.review', $project->token).'#facts')
            ->with('status', 'Fact removed and preserved in audit history.');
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

    /**
     * @return array<string, mixed>
     */
    private function buildReviewSummary(Project $project, ConflictDetector $detector): array
    {
        $project = $project->fresh(['facts', 'menuItems', 'candidates']) ?? $project;
        $readiness = $detector->readiness($project);

        $confirmedCategory = $project->facts
            ->where('field', 'business_category')
            ->whereIn('status', ['confirmed', 'user_provided'])
            ->sortByDesc('id')
            ->first();

        $confirmedFactsCount = $project->facts
            ->where('field', '!=', 'business_category')
            ->whereIn('status', ['confirmed', 'user_provided'])
            ->count();

        $confirmedMenuCount = $project->menuItems->where('confirmed', true)->count();
        $totalMenuCount = $project->menuItems->count();
        $needsCategory = $confirmedCategory === null;
        $needsCandidates = $readiness['needs_candidate_selection'];
        $unresolvedConflicts = $readiness['unresolved_conflicts_count'];

        // Button enables as soon as no conflicts and no missing business choice remain.
        $canCreate = $readiness['can_generate'];
        $attentionCount = ($needsCandidates ? 1 : 0) + $unresolvedConflicts;

        $disabledHint = $unresolvedConflicts > 0
            ? 'Pick one answer for each mismatch to continue.'
            : ($needsCandidates
                ? 'Choose which business listing is yours to continue.'
                : 'Everything looks good — ready to create your website.');

        return [
            'confirmed_count' => $confirmedFactsCount + $confirmedMenuCount + ($confirmedCategory ? 1 : 0),
            'confirmed_facts_count' => $confirmedFactsCount,
            'confirmed_menu_count' => $confirmedMenuCount,
            'total_menu_count' => $totalMenuCount,
            'attention_count' => $attentionCount,
            'needs_category' => $needsCategory,
            'needs_candidate_selection' => $needsCandidates,
            'unresolved_conflicts_count' => $unresolvedConflicts,
            'unconfirmed_menu_items_count' => $readiness['unconfirmed_menu_items_count'],
            'can_create' => $canCreate,
            'disabled_hint' => $disabledHint,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeFact(Fact $fact): array
    {
        return [
            'id' => $fact->id,
            'field' => $fact->field,
            'field_label' => ucfirst(str_replace('_', ' ', $fact->field)),
            'value' => $fact->value,
            'status' => $fact->status,
            'evidence' => $fact->evidence,
            'source_label' => $fact->source?->label ?? ($fact->status === 'user_provided' ? 'Added by you' : 'Source'),
            'source_type' => $fact->source?->type ?? ($fact->status === 'user_provided' ? 'owner' : 'source'),
            'role' => $fact->metadata_json['role'] ?? null,
            'flag' => $fact->metadata_json['flag'] ?? null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeMenuItem(MenuItem $item): array
    {
        return [
            'id' => $item->id,
            'source_id' => $item->source_id,
            'name' => $item->name,
            'price' => $item->price ?? '',
            'description' => $item->description ?? '',
            'confirmed' => (bool) $item->confirmed,
            'confidence' => (float) ($item->confidence ?? 1.0),
            'confidence_pct' => (int) round(((float) ($item->confidence ?? 1.0)) * 100),
            'low_confidence' => ($item->confidence ?? 1.0) < 0.80,
        ];
    }
}
