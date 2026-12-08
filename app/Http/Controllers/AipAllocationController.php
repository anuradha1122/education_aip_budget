<?php

namespace App\Http\Controllers;

use App\Services\AipAllocationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class AipAllocationController extends Controller
{
    public function edit(int $id)
    {
        $link = DB::table('aip_activity_offices as ao')->join('aip_activities as a', 'a.id', '=', 'ao.aip_activity_id')
            ->join('financial_years as y', 'y.id', '=', 'a.financial_year_id')->join('offices as o', 'o.id', '=', 'ao.office_id')
            ->leftJoin('aip_allocations as al', 'al.aip_activity_office_id', '=', 'ao.id')->where('ao.id', $id)
            ->first(['ao.id', 'a.activity_number', 'a.description', 'y.year', 'y.is_closed', 'o.name as office_name', 'al.amount', 'al.revision']);
        abort_if(! $link, 404);
        $events = DB::table('aip_allocation_events as e')->leftJoin('users as u', 'u.id', '=', 'e.actor_id')
            ->where('e.aip_activity_office_id', $id)->orderByDesc('e.id')->get(['e.old_amount', 'e.new_amount', 'e.reason', 'e.created_at', 'u.name as actor']);
        return Inertia::render('aip-activity-offices/allocation', ['link' => $link, 'events' => $events]);
    }

    public function update(Request $request, int $id, AipAllocationService $service)
    {
        $data = $request->validate(['amount' => ['nullable', 'string', 'max:20'], 'revision' => ['required', 'integer', 'min:0'], 'reason' => ['nullable', 'string', 'max:2000']]);
        $service->save($id, $data['amount'] ?? null, $request->user(), (int) $data['revision'], $data['reason'] ?? null);
        return redirect()->route('aip-allocations.edit', $id);
    }
}
