<?php

namespace App\Http\Controllers;

use App\Services\ActivityBalanceService;
use App\Services\AipRegisterScope;
use App\Services\EstimateDraftService;
use App\Services\EstimateService;
use App\Services\ReturnedEstimateAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class EstimateDraftController extends Controller
{
    private function director(Request $request): ?object
    {
        if ((bool) $request->user()->is_admin) {
            return null;
        }

        $scope = app(AipRegisterScope::class)
            ->forUser($request->user());

        return $scope && $scope->role === 'subject_director'
            ? $scope
            : null;
    }

    private function mayRead(Request $request, object $estimate): bool
    {
        if ((bool) $request->user()->is_admin) {
            return true;
        }

        if (
            (int) $estimate->created_by !== (int) $request->user()->id
            || $estimate->aip_activity_office_id === null
        ) {
            return false;
        }

        if (
            app(EstimateDraftService::class)->canUseAssignment(
                $request->user(),
                (int) $estimate->aip_activity_office_id
            )
        ) {
            return true;
        }

        if (
            app(ReturnedEstimateAccess::class)
                ->canCorrect($request->user(), $estimate)
        ) {
            return true;
        }

        $scope = $this->director($request);

        return $scope
            && in_array(
                $estimate->draft_status,
                ['invalid', 'submitted', 'approved'],
                true
            )
            && DB::table('aip_activity_offices')
                ->where('id', $estimate->aip_activity_office_id)
                ->where('office_id', $scope->office_id)
                ->exists();
    }

    public function index(Request $request)
    {
        $scope = $this->director($request);

        abort_unless(
            (bool) $request->user()->is_admin || $scope,
            403
        );

        $query = DB::table('estimates')->orderByDesc('id');

        if ($scope) {
            $query
                ->where('created_by', $request->user()->id)
                ->whereExists(function ($query) use ($scope) {
                    $query
                        ->selectRaw('1')
                        ->from('aip_activity_offices as ao')
                        ->whereColumn(
                            'ao.id',
                            'estimates.aip_activity_office_id'
                        )
                        ->where('ao.office_id', $scope->office_id)
                        ->where(function ($query) use ($scope) {
                            $query
                                ->where('ao.officer_id', $scope->officer_id)
                                ->orWhereIn(
                                    'estimates.draft_status',
                                    ['invalid', 'submitted', 'approved']
                                )
                                ->orWhere(function ($returned) {
                                    $returned
                                        ->where(
                                            'estimates.draft_status',
                                            'draft'
                                        )
                                        ->whereRaw(
                                            '(select action from estimate_workflow_events where estimate_id = estimates.id order by id desc limit 1) = ?',
                                            ['returned']
                                        );
                                });
                        });
                });
        }

        return Inertia::render('estimates/index', [
            'estimates' => $query->paginate(20, [
                'id',
                'reference',
                'title',
                'draft_status',
            ]),
        ]);
    }

    private function headerOptions(): array
    {
        return [
            'fundOptions' => DB::table('funds')
                ->where('is_active', true)
                ->orderBy('code')
                ->get(['code', 'name']),

            'voteOptions' => DB::table('votes')
                ->where('is_active', true)
                ->orderBy('code')
                ->get(['code', 'description']),

            'programmeTypeOptions' => DB::table('programme_types')
                ->orderBy('name')
                ->get(['id', 'code', 'name', 'is_active']),
        ];
    }

    /**
     * Send money values as strings so JavaScript can use BigInt safely.
     */
    private function balanceForPage(int $assignmentId): array
    {
        $balance = app(ActivityBalanceService::class)
            ->forAssignment($assignmentId);

        return [
            'allocation_cents' => $balance['allocation_cents'] === null
                ? null
                : (string) $balance['allocation_cents'],

            'expenditure_cents' => (string) $balance['expenditure_cents'],

            'held_cents' => (string) $balance['held_cents'],

            'available_cents' => $balance['available_cents'] === null
                ? null
                : (string) $balance['available_cents'],
        ];
    }

    public function create(Request $request)
    {
        $scope = $this->director($request);

        abort_unless(
            (bool) $request->user()->is_admin || $scope,
            403
        );

        $assignments = DB::table('aip_activity_offices as ao')
            ->join(
                'aip_activities as a',
                'a.id',
                '=',
                'ao.aip_activity_id'
            )
            ->join(
                'financial_years as y',
                'y.id',
                '=',
                'a.financial_year_id'
            )
            ->join(
                'offices as o',
                'o.id',
                '=',
                'ao.office_id'
            )
            ->where('y.is_closed', false)
            ->where('o.is_active', true)
            ->when(
                $scope,
                fn ($query) => $query
                    ->where('ao.office_id', $scope->office_id)
                    ->where('ao.officer_id', $scope->officer_id)
            )
            ->orderByDesc('y.year')
            ->orderBy('a.activity_number')
            ->orderBy('o.name')
            ->get([
                'ao.id',
                'y.year',
                'a.activity_number',
                'a.description',
                'o.code as office_code',
                'o.name as office_name',
                'o.id as office_id',
            ]);

        $assignments->each(function ($assignment) {
            try {
                $assignment->funding = app(
                    \App\Services\EstimateActivityFundingService::class
                )->forAssignment((int) $assignment->id);
            } catch (\Illuminate\Validation\ValidationException $exception) {
                $assignment->funding = null;
            }

            $balance = $this->balanceForPage((int) $assignment->id);

            // Preserve the existing property used by the current page.
            $assignment->available_cents = $balance['available_cents'];

            // The new balance panel will use the complete breakdown.
            $assignment->balance = $balance;
        });

        $templates = DB::table('office_estimate_templates')
            ->whereIn(
                'office_id',
                $assignments->pluck('office_id')->unique()
            )
            ->get(['office_id', 'template_data']);

        $officeTemplates = $templates->mapWithKeys(
            fn ($item) => [
                (string) $item->office_id => json_decode(
                    $item->template_data,
                    true,
                    512,
                    JSON_THROW_ON_ERROR
                ),
            ]
        );

        $defaultOfficeName = $scope
            ? (
                DB::table('offices')
                    ->where('id', $scope->office_id)
                    ->value('name') ?? ''
            )
            : '';

        $defaultCircularParagraph = DB::table('estimate_circular_settings')
            ->where('id', 1)
            ->value('rule_paragraph') ?? '';

        return Inertia::render('estimates/create', [
            ...$this->headerOptions(),
            'defaultOfficeName' => $defaultOfficeName,
            'assignments' => $assignments,
            'officeTemplates' => $officeTemplates,
            'defaultCircularParagraph' => $defaultCircularParagraph,
        ]);
    }

    public function store(
        Request $request,
        EstimateDraftService $drafts,
        EstimateService $legacy
    ) {
        // The older prototype does not save the AIP fund and vote.
        // Use the current draft form for new estimates.
        if (! $request->has('form')) {
            abort_unless((bool) $request->user()->is_admin, 403);

            throw ValidationException::withMessages([
                'form' =>
                    'Use the current estimate form to create an estimate with the activity fund and vote.',
            ]);
        }

        $request->validate([
            'aip_activity_office_id' => [
                'required',
                'integer',
                'min:1',
            ],
            'form' => ['required', 'array'],
        ]);

        $assignmentId = (int) $request->input(
            'aip_activity_office_id'
        );

        abort_unless(
            $drafts->canUseAssignment($request->user(), $assignmentId),
            403
        );

        $form = $drafts->prepare($request->input('form'));

        $result = DB::transaction(function () use (
            $request,
            $drafts,
            $legacy,
            $assignmentId,
            $form
        ) {
            abort_unless(
                $drafts->canUseAssignment(
                    $request->user(),
                    $assignmentId
                ),
                403
            );

            $form = app(\App\Services\EstimateActivityFundingService::class)
                ->applyToForm($assignmentId, $form);

            $form = $drafts->checkProgrammeType($form);

            // The legacy service creates a temporary zero-value item.
            $created = $legacy->create([
                'aip_activity_office_id' => $assignmentId,
                'title' => $form['title'],
                'circular_paragraph' => $form['circular_paragraph'] ?? null,
                'items' => [[
                    'description' => 'Draft snapshot',
                    'rate_in_cents' => 0,
                    'units' => 1,
                    'people' => 1,
                ]],
            ]);

            app(ActivityBalanceService::class)->ensureWithinAvailable(
                $assignmentId,
                (int) $form['total_in_cents'],
                'form',
                true
            );

            DB::table('estimate_items')
                ->where('estimate_id', $created['id'])
                ->delete();

            $encoded = json_encode(
                $form,
                JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE
            );

            DB::table('estimates')
                ->where('id', $created['id'])
                ->update([
                    'created_by' => $request->user()->id,
                    'draft_status' => 'draft',
                    'form_data' => $encoded,
                    'updated_at' => now(),
                ]);

            DB::table('estimate_draft_events')->insert([
                'estimate_id' => $created['id'],
                'actor_id' => $request->user()->id,
                'action' => 'created',
                'old_values' => null,
                'new_values' => $encoded,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return $created;
        });

        return redirect()->route('estimates.show', $result['id']);
    }

    public function show(
        Request $request,
        int $id,
        \App\Services\EstimateCalculationService $calculator
    ) {
        $estimate = DB::table('estimates')
            ->where('id', $id)
            ->first();

        abort_if($estimate === null, 404);
        abort_unless($this->mayRead($request, $estimate), 403);

        if ($estimate->form_data !== null) {
            $scope = $this->director($request);

            $openYear = DB::table('aip_activity_offices as ao')
                ->join(
                    'aip_activities as a',
                    'a.id',
                    '=',
                    'ao.aip_activity_id'
                )
                ->join(
                    'financial_years as y',
                    'y.id',
                    '=',
                    'a.financial_year_id'
                )
                ->where('ao.id', $estimate->aip_activity_office_id)
                ->where('y.is_closed', false)
                ->exists();

            $form = json_decode(
                $estimate->form_data,
                true,
                512,
                JSON_THROW_ON_ERROR
            );

            unset($estimate->form_data);

            $canEdit = (bool) $scope
                && $openYear
                && (int) $estimate->created_by
                    === (int) $request->user()->id
                && $estimate->draft_status === 'draft';

            return Inertia::render('estimates/draft-show', [
                'estimate' => $estimate,
                'form' => $form,
                'canEdit' => $canEdit,
                'canSubmit' => $canEdit,
                'workflowEvents' => EstimateApprovalController::events($id),
            ]);
        }

        $items = DB::table('estimate_items')
            ->where('estimate_id', $id)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        $amounts = $items->map(
            fn ($item) => $calculator->lineAmount(
                (int) $item->rate_in_cents,
                (int) $item->units,
                (int) $item->people
            )
        );

        return Inertia::render('estimates/show', [
            'estimate' => $estimate,
            'items' => $items,
            'totalInCents' => (string) $calculator->total(
                $amounts->all()
            ),
        ]);
    }

    public function printDraft(Request $request, int $id)
    {
        $estimate = DB::table('estimates')
            ->where('id', $id)
            ->first();

        abort_if(! $estimate, 404);
        abort_unless($this->mayRead($request, $estimate), 403);
        abort_if($estimate->form_data === null, 404);
        abort_if($estimate->draft_status === 'invalid', 403);

        $form = json_decode(
            $estimate->form_data,
            true,
            512,
            JSON_THROW_ON_ERROR
        );

        $activityNumber = DB::table('aip_activity_offices as ao')
            ->join(
                'aip_activities as a',
                'a.id',
                '=',
                'ao.aip_activity_id'
            )
            ->where('ao.id', $estimate->aip_activity_office_id)
            ->value('a.activity_number');

        return Inertia::render('estimates/print', [
            'estimate' => [
                'id' => $estimate->id,
                'reference' => $estimate->reference,
                'activity_number' => $activityNumber,
            ],
            'form' => $form,
        ]);
    }

    public function edit(Request $request, int $id)
    {
        $estimate = DB::table('estimates')
            ->where('id', $id)
            ->first();

        abort_if(! $estimate, 404);

        abort_unless(
            $this->director($request)
            && $this->mayRead($request, $estimate),
            403
        );

        abort_unless(
            $estimate->draft_status === 'draft'
            && $estimate->form_data !== null,
            403
        );

        $openYear = DB::table('aip_activity_offices as ao')
            ->join(
                'aip_activities as a',
                'a.id',
                '=',
                'ao.aip_activity_id'
            )
            ->join(
                'financial_years as y',
                'y.id',
                '=',
                'a.financial_year_id'
            )
            ->where('ao.id', $estimate->aip_activity_office_id)
            ->where('y.is_closed', false)
            ->exists();

        abort_unless($openYear, 403);

        return Inertia::render('estimates/create', [
            ...$this->headerOptions(),
            'assignments' => [],
            'defaultCircularParagraph' => '',
            'editBalance' => $this->balanceForPage(
                (int) $estimate->aip_activity_office_id
            ),
            'editEstimate' => [
                'id' => $estimate->id,
                'reference' => $estimate->reference,
                'form' => json_decode(
                    $estimate->form_data,
                    true,
                    512,
                    JSON_THROW_ON_ERROR
                ),
            ],
        ]);
    }

    public function update(
        Request $request,
        int $id,
        EstimateDraftService $drafts
    ) {
        abort_unless($this->director($request), 403);

        $request->validate([
            'form' => ['required', 'array'],
        ]);

        $form = $drafts->prepare($request->input('form'));

        DB::transaction(function () use (
            $request,
            $id,
            $form
        ) {
            $reference = DB::table('estimates as e')
                ->join(
                    'aip_activity_offices as ao',
                    'ao.id',
                    '=',
                    'e.aip_activity_office_id'
                )
                ->join(
                    'aip_activities as a',
                    'a.id',
                    '=',
                    'ao.aip_activity_id'
                )
                ->where('e.id', $id)
                ->first(['a.financial_year_id']);

            abort_if(! $reference, 404);

            $year = DB::table('financial_years')
                ->where('id', $reference->financial_year_id)
                ->lockForUpdate()
                ->first();

            $estimate = DB::table('estimates')
                ->where('id', $id)
                ->lockForUpdate()
                ->first();

            abort_unless(
                $estimate
                && $this->mayRead($request, $estimate)
                && $estimate->draft_status === 'draft',
                403
            );

            if (! $year || (bool) $year->is_closed) {
                throw ValidationException::withMessages([
                    'form' => 'The financial year is closed.',
                ]);
            }

            $form = app(\App\Services\EstimateActivityFundingService::class)
                ->applyToForm(
                    (int) $estimate->aip_activity_office_id,
                    $form
                );

            $previousForm = json_decode(
                $estimate->form_data,
                true,
                512,
                JSON_THROW_ON_ERROR
            );

            $form = app(EstimateDraftService::class)
                ->checkProgrammeType($form, $previousForm);

            app(ActivityBalanceService::class)->ensureWithinAvailable(
                (int) $estimate->aip_activity_office_id,
                (int) $form['total_in_cents'],
                'form',
                true
            );

            $encoded = json_encode(
                $form,
                JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE
            );

            $old = json_decode(
                $estimate->form_data,
                true,
                512,
                JSON_THROW_ON_ERROR
            );

            if ($old === $form) {
                return;
            }

            DB::table('estimates')
                ->where('id', $id)
                ->update([
                    'title' => $form['title'],
                    'circular_paragraph' =>
                        $form['circular_paragraph'] ?? null,
                    'form_data' => $encoded,
                    'updated_at' => now(),
                ]);

            DB::table('estimate_draft_events')->insert([
                'estimate_id' => $id,
                'actor_id' => $request->user()->id,
                'action' => 'updated',
                'old_values' => json_encode(
                    $old,
                    JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE
                ),
                'new_values' => $encoded,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        return redirect()->route('estimates.show', $id);
    }
}