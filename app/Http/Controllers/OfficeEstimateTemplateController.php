<?php

namespace App\Http\Controllers;

use App\Services\AipRegisterScope;
use App\Services\EstimateDraftService;
use App\Services\EstimateOfficeAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class OfficeEstimateTemplateController extends Controller
{
    private function scope(Request $request): ?object
    {
        if ((bool) $request->user()->is_admin) {
            return null;
        }

        return app(AipRegisterScope::class)
            ->forUser($request->user());
    }

    private function authorizeOffice(
        Request $request,
        int $officeId
    ): void {
        if ((bool) $request->user()->is_admin) {
            return;
        }

        $scope = $this->scope($request);

        abort_unless($scope, 403);

        if ($scope->role === 'subject_director') {
            abort_unless(
                (int) $scope->office_id === $officeId,
                403
            );

            return;
        }

        abort_unless(
            app(EstimateOfficeAccess::class)->allows(
                $request->user(),
                $officeId
            ),
            403
        );
    }

    public function index(Request $request)
    {
        $scope = $this->scope($request);

        abort_unless(
            (bool) $request->user()->is_admin || $scope,
            403
        );

        $query = DB::table('offices')
            ->where('is_active', true);

        if (
            $scope
            && $scope->role === 'subject_director'
        ) {
            $query->where('id', $scope->office_id);
        } else {
            app(EstimateOfficeAccess::class)->apply(
                $query,
                $request->user(),
                'offices.id'
            );
        }

        $offices = $query
            ->orderBy('name')
            ->get(['id', 'code', 'name']);

        $officeId = (int) (
            $request->query('office')
            ?: ($offices->count() === 1 ? $offices[0]->id : 0)
        );

        if ($officeId) {
            $this->authorizeOffice($request, $officeId);
        }

        if (
            $officeId
            && ! $offices->contains('id', $officeId)
        ) {
            abort(404);
        }

        $stored = $officeId
            ? DB::table('office_estimate_templates')
                ->where('office_id', $officeId)
                ->first()
            : null;

        return Inertia::render('estimate-templates/index', [
            'offices' => $offices,
            'officeId' => $officeId ?: null,
            'template' => $stored
                ? json_decode(
                    $stored->template_data,
                    true,
                    512,
                    JSON_THROW_ON_ERROR
                )
                : null,
            'revision' => $stored
                ? (int) $stored->revision
                : 0,
        ]);
    }

    public function update(
        Request $request,
        int $officeId,
        EstimateDraftService $drafts
    ) {
        $this->authorizeOffice($request, $officeId);

        $data = $request->validate([
            'revision' => [
                'required',
                'integer',
                'min:0',
            ],
            'template' => [
                'required',
                'array',
            ],
            'template.circular_number' => [
                'nullable',
                'string',
                'max:255',
            ],
            'template.circular_paragraph' => [
                'nullable',
                'string',
                'max:10000',
            ],
            'template.prepared_text' => [
                'nullable',
                'string',
                'max:1000',
            ],
            'template.recommended_text' => [
                'nullable',
                'string',
                'max:1000',
            ],
            'template.approved_text' => [
                'nullable',
                'string',
                'max:1000',
            ],
            'template.sections' => [
                'required',
                'array',
            ],
        ]);

        $input = $data['template'];

        $clean = $drafts->prepare([
            'title' => 'Template',
            'circular_paragraph' =>
                $input['circular_paragraph'] ?? '',
            'sections' => $input['sections'],
        ]);

        $sections = [];

        foreach ($clean['sections'] as $section) {
            $rows = [];

            foreach ($section['rows'] as $row) {
                foreach (['rate', 'manual'] as $field) {
                    if (
                        $row[$field] !== ''
                        && (
                            ! preg_match(
                                '/^\d{1,9}(?:\.\d{1,2})?$/',
                                $row[$field]
                            )
                            || (float) $row[$field] > 1000000000
                        )
                    ) {
                        throw ValidationException::withMessages([
                            'template' =>
                                'Enter valid non-negative example amounts with at most two decimal places.',
                        ]);
                    }
                }

                $rows[] = [
                    'description' => $row['description'],
                    'mode' => $row['mode'],
                    'rate' => $row['rate'],
                    'quantity' => '',
                    'people' => '',
                    'manual' => $row['manual'],
                ];
            }

            $sections[] = [
                'title' => $section['title'],
                'rows' => $rows,
            ];
        }

        $template = [
            'circular_number' =>
                $input['circular_number'] ?? '',
            'circular_paragraph' =>
                $input['circular_paragraph'] ?? '',
            'sections' => $sections,
        ];

        foreach (
            ['prepared_text', 'recommended_text', 'approved_text']
            as $key
        ) {
            if (array_key_exists($key, $input)) {
                $template[$key] = $input[$key] ?? '';
            }
        }

        DB::transaction(function () use (
            $request,
            $officeId,
            $data,
            $template
        ) {
            $office = DB::table('offices')
                ->where('id', $officeId)
                ->lockForUpdate()
                ->first();

            abort_unless(
                $office && $office->is_active,
                404
            );

            $this->authorizeOffice($request, $officeId);

            $current = DB::table('office_estimate_templates')
                ->where('office_id', $officeId)
                ->lockForUpdate()
                ->first();

            $revision = $current
                ? (int) $current->revision
                : 0;

            if ($revision !== (int) $data['revision']) {
                throw ValidationException::withMessages([
                    'revision' =>
                        'This template was changed by someone else. Reload it before saving.',
                ]);
            }

            $encoded = json_encode(
                $template,
                JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR
            );

            DB::table('office_estimate_templates')
                ->updateOrInsert(
                    ['office_id' => $officeId],
                    [
                        'template_data' => $encoded,
                        'revision' => $revision + 1,
                        'updated_at' => now(),
                        'created_at' => $current->created_at ?? now(),
                    ]
                );

            DB::table('office_estimate_template_events')->insert([
                'office_id' => $officeId,
                'actor_id' => $request->user()->id,
                'revision' => $revision + 1,
                'old_values' => $current->template_data ?? null,
                'new_values' => $encoded,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        return redirect()->route(
            'estimate-templates.index',
            ['office' => $officeId]
        );
    }
}