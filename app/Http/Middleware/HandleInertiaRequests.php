<?php

namespace App\Http\Middleware;

use App\Services\AipRegisterScope;
use Illuminate\Foundation\Inspiring;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    public function share(Request $request): array
    {
        [$message, $author] = str(
            Inspiring::quotes()->random()
        )->explode('-');

        $user = $request->user();

        $actualScope = $user
            ? app(AipRegisterScope::class)->forUser($user)
            : null;

        $canViewProgrammeActuals = $user
            && (
                (bool) $user->is_admin
                || (
                    $actualScope
                    && in_array(
                        $actualScope->role,
                        [
                            'provincial_admin',
                            'zonal_admin',
                            'subject_director',
                        ],
                        true
                    )
                )
            );

        return array_merge(parent::share($request), [
            'name' => config('app.name'),

            'quote' => [
                'message' => trim($message),
                'author' => trim($author),
            ],

            'auth' => [
                'user' => $user,
            ],

            'permissions' => [
                'manage_estimate_approvals' =>
                    $user?->can('manage-estimate-approvals') ?? false,

                'manage_estimate_templates' =>
                    $user?->can('manage-estimate-templates') ?? false,

                'correct_estimate_references' =>
                    $user?->can('correct-estimate-references') ?? false,

                'access_estimate_drafts' =>
                    $user?->can('access-estimate-drafts') ?? false,

                'manage_organisational_data' =>
                    $user?->can('manage-organisational-data') ?? false,

                'manage_user_accounts' =>
                    $user?->can('manage-user-accounts') ?? false,

                'manage_master_data' =>
                    $user?->can('manage-master-data') ?? false,

                'view_aip_register' =>
                    $user?->can('view-aip-register') ?? false,

                'manage_financial_years' =>
                    $user?->can('manage-financial-years') ?? false,

                'view_programme_actuals' =>
                    (bool) $canViewProgrammeActuals,
            ],
        ]);
    }
}