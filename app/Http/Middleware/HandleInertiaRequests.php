<?php

namespace App\Http\Middleware;

use Illuminate\Foundation\Inspiring;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        [$message, $author] = str(Inspiring::quotes()->random())->explode('-');

        return array_merge(parent::share($request), [
            ...parent::share($request),
            'name' => config('app.name'),
            'quote' => ['message' => trim($message), 'author' => trim($author)],
            'auth' => [
                'user' => $request->user(),
            ],

            'permissions' => [
                'manage_estimate_approvals' => $request->user()?->can('manage-estimate-approvals') ?? false,
                'manage_estimate_templates' => $request->user()?->can('manage-estimate-templates') ?? false,
                'correct_estimate_references' => $request->user()?->can('correct-estimate-references') ?? false,
                'access_estimate_drafts' => $request->user()?->can('access-estimate-drafts') ?? false,
                'manage_organisational_data' => $request->user()?->can('manage-organisational-data') ?? false,
                'manage_user_accounts' => $request->user()?->can('manage-user-accounts') ?? false,
                'manage_master_data' => $request->user()?->can('manage-master-data') ?? false,
                'view_aip_register' => $request->user()?->can('view-aip-register') ?? false,
                'manage_financial_years' => $request->user()?->can('manage-financial-years') ?? false,
            ],
        ]);
    }
}
