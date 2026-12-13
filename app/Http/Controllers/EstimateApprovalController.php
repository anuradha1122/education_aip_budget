<?php

namespace App\Http\Controllers;

use App\Services\ActivityBalanceService;
use App\Services\AipRegisterScope;
use App\Services\EstimateDraftService;
use App\Services\EstimateOfficeAccess;
use App\Services\ReturnedEstimateAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class EstimateApprovalController extends Controller
{
    private function adminScope(Request $request): ?object
    {
        if ($request->user()->is_admin) {
            return null;
        }

        $scope = app(AipRegisterScope::class)
            ->forUser($request->user());

        abort_unless(
            $scope
            && in_array(
                $scope->role,
                ['provincial_admin', 'zonal_admin'],
                true
            ),
            403
        );

        return $scope;
    }

    private function authorizeOffice(
        Request $request,
        int $officeId
    ): void {
        $this->adminScope($request);

        abort_unless(
            app(EstimateOfficeAccess::class)->allows(
                $request->user(),
                $officeId
            ),
            403
        );
    }

    public static function events(int $id)
    {
        return DB::table('estimate_workflow_events as w')
            ->join('users as u', 'u.id', '=', 'w.actor_id')
            ->where('w.estimate_id', $id)
            ->orderBy('w.id')
            ->get([
                'w.id',
                'w.action',
                'w.reason',
                'w.created_at',
                'u.name as actor',
            ]);
    }

    public function index(Request $request)
    {
        $this->adminScope($request);

        $query = DB::table('estimates as e')
            ->join(
                'aip_activity_offices as ao',
                'ao.id',
                '=',
                'e.aip_activity_office_id'
            )
            ->join(
                'offices as o',
                'o.id',
                '=',
                'ao.office_id'
            )
            ->whereNotNull('e.form_data')
            ->whereIn(
                'e.draft_status',
                ['submitted', 'approved']
            )
            ->orderByDesc('e.id');

        app(EstimateOfficeAccess::class)->apply(
            $query,
            $request->user(),
            'ao.office_id'
        );

        return Inertia::render('estimate-approvals/index', [
            'estimates' => $query->paginate(20, [
                'e.id',
                'e.reference',
                'e.title',
                'e.draft_status',
                'o.name as office_name',
            ]),
        ]);
    }

    public function show(Request $request, int $id)
    {
        $estimate = DB::table('estimates as e')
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
            ->join(
                'financial_years as y',
                'y.id',
                '=',
                'a.financial_year_id'
            )
            ->where('e.id', $id)
            ->whereNotNull('e.form_data')
            ->whereIn(
                'e.draft_status',
                ['submitted', 'approved']
            )
            ->first([
                'e.*',
                'ao.office_id',
                'y.is_closed',
            ]);

        abort_if(! $estimate, 404);

        $this->authorizeOffice(
            $request,
            (int) $estimate->office_id
        );

        $form = json_decode(
            $estimate->form_data,
            true,
            512,
            JSON_THROW_ON_ERROR
        );

        unset($estimate->form_data);

        return Inertia::render('estimates/draft-show', [
            'estimate' => $estimate,
            'form' => $form,
            'canEdit' => false,
            'adminReview' => true,
            'canDecide' => $estimate->draft_status === 'submitted'
                && ! $estimate->is_closed,
            'workflowEvents' => self::events($id),
        ]);
    }

    public function submit(Request $request, int $id)
    {
        $scope = app(AipRegisterScope::class)
            ->forUser($request->user());

        abort_unless(
            ! $request->user()->is_admin
            && $scope
            && $scope->role === 'subject_director',
            403
        );

        $this->transition(
            $request,
            $id,
            'submitted',
            null
        );

        return redirect()->route('estimates.show', $id);
    }

    public function decision(Request $request, int $id)
    {
        $this->adminScope($request);

        $data = $request->validate([
            'decision' => ['required', 'in:approve,return'],
            'reason' => [
                'nullable',
                'string',
                'max:1000',
                'required_if:decision,return',
            ],
        ]);

        $reason = trim($data['reason'] ?? '');

        if ($data['decision'] === 'return' && $reason === '') {
            throw ValidationException::withMessages([
                'reason' => 'Enter a reason for returning this estimate.',
            ]);
        }

        $this->transition(
            $request,
            $id,
            $data['decision'] === 'approve'
                ? 'approved'
                : 'returned',
            $reason !== '' ? $reason : null
        );

        return redirect()->route('estimate-approvals.index');
    }

    private function transition(
        Request $request,
        int $id,
        string $action,
        ?string $reason
    ): void {
        DB::transaction(function () use (
            $request,
            $id,
            $action,
            $reason
        ) {
            $details = DB::table('estimates as e')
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
                ->first([
                    'ao.office_id',
                    'a.financial_year_id',
                ]);

            abort_if(! $details, 404);

            $year = DB::table('financial_years')
                ->where('id', $details->financial_year_id)
                ->lockForUpdate()
                ->first();

            $office = DB::table('offices')
                ->where('id', $details->office_id)
                ->lockForUpdate()
                ->first();

            $estimate = DB::table('estimates')
                ->where('id', $id)
                ->lockForUpdate()
                ->first();

            abort_unless(
                $office
                && $office->is_active
                && $estimate
                && $estimate->form_data !== null,
                403
            );

            if ($action === 'submitted') {
                $scope = app(AipRegisterScope::class)
                    ->forUser($request->user());

                $canUseAssignment = app(EstimateDraftService::class)
                    ->canUseAssignment(
                        $request->user(),
                        (int) $estimate->aip_activity_office_id
                    );

                $canCorrectReturned = app(ReturnedEstimateAccess::class)
                    ->canCorrect(
                        $request->user(),
                        $estimate
                    );

                abort_unless(
                    $scope
                    && $scope->role === 'subject_director'
                    && (int) $estimate->created_by
                        === (int) $request->user()->id
                    && ($canUseAssignment || $canCorrectReturned),
                    403
                );
            } else {
                $this->authorizeOffice(
                    $request,
                    (int) $details->office_id
                );
            }

            if (! $year || $year->is_closed) {
                throw ValidationException::withMessages([
                    'decision' => 'The financial year is closed.',
                ]);
            }

            $expected = $action === 'submitted'
                ? 'draft'
                : 'submitted';

            if ($estimate->draft_status !== $expected) {
                throw ValidationException::withMessages([
                    'decision' => 'The estimate status has changed. Reload the page.',
                ]);
            }

            if (in_array($action, ['submitted', 'approved'], true)) {
                $savedForm = json_decode(
                    $estimate->form_data,
                    true,
                    512,
                    JSON_THROW_ON_ERROR
                );

                if (
                    ! is_array($savedForm)
                    || ! is_string($savedForm['fund'] ?? null)
                    || trim($savedForm['fund']) === ''
                    || ! is_string($savedForm['vote'] ?? null)
                    || trim($savedForm['vote']) === ''
                ) {
                    throw ValidationException::withMessages([
                        'decision' =>
                            'The estimate fund or vote is missing. Return to the draft and review the AIP funding.',
                    ]);
                }

                try {
                    app(\App\Services\EstimateActivityFundingService::class)
                        ->applyToForm(
                            (int) $estimate->aip_activity_office_id,
                            $savedForm
                        );
                } catch (ValidationException $exception) {
                    throw ValidationException::withMessages([
                        'decision' =>
                            'The estimate fund or vote no longer matches the AIP activity. Review the AIP funding and estimate before continuing.',
                    ]);
                }
            }

            if ($action === 'approved') {
                $form = json_decode(
                    $estimate->form_data,
                    true,
                    512,
                    JSON_THROW_ON_ERROR
                );

                $total = $form['total_in_cents'] ?? null;

                if (
                    (! is_string($total) && ! is_int($total))
                    || ! preg_match('/\A[0-9]+\z/', (string) $total)
                ) {
                    throw ValidationException::withMessages([
                        'decision' => 'The saved estimate total is invalid.',
                    ]);
                }

                $digits = ltrim((string) $total, '0');
                $digits = $digits === '' ? '0' : $digits;
                $maximum = (string) PHP_INT_MAX;

                if (
                    strlen($digits) > strlen($maximum)
                    || (
                        strlen($digits) === strlen($maximum)
                        && strcmp($digits, $maximum) > 0
                    )
                ) {
                    throw ValidationException::withMessages([
                        'decision' => 'The saved estimate total is too large.',
                    ]);
                }

                app(ActivityBalanceService::class)
                    ->ensureWithinAvailable(
                        (int) $estimate->aip_activity_office_id,
                        (int) $digits,
                        'decision',
                        true
                    );
            }

            $next = $action === 'returned'
                ? 'draft'
                : $action;

            DB::table('estimates')
                ->where('id', $id)
                ->update([
                    'draft_status' => $next,
                    'updated_at' => now(),
                ]);

            DB::table('estimate_workflow_events')->insert([
                'estimate_id' => $id,
                'actor_id' => $request->user()->id,
                'action' => $action,
                'from_status' => $expected,
                'to_status' => $next,
                'reason' => $reason,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });
    }
}