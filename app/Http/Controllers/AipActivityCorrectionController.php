<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class AipActivityCorrectionController extends Controller
{
    public function edit(int $id)
    {
        $activity = DB::table('aip_activities as a')->join('financial_years as y', 'y.id', '=', 'a.financial_year_id')
            ->where('a.id', $id)->first(['a.id', 'a.activity_number', 'a.description', 'a.level', 'a.location', 'y.year', 'y.is_closed']);
        abort_if(! $activity, 404);
        return Inertia::render('aip-activities/edit', ['activity' => $activity]);
    }

    public function update(Request $request, int $id)
    {
        $data = $request->validate([
            'description' => ['required', 'string'], 'level' => ['nullable', 'string', 'max:255'], 'location' => ['nullable', 'string', 'max:255'],
            'original_description' => ['required', 'string'], 'original_level' => ['nullable', 'string'], 'original_location' => ['nullable', 'string'],
        ]);
        $nullable = fn ($value) => trim($value ?? '') === '' ? null : trim($value);
        $new = ['description' => trim($data['description']), 'level' => $nullable($data['level'] ?? null), 'location' => $nullable($data['location'] ?? null)];
        if ($new['description'] === '') throw ValidationException::withMessages(['description' => 'Enter an activity description.']);
        DB::transaction(function () use ($id, $request, $data, $new) {
            $yearId = DB::table('aip_activities')->where('id', $id)->value('financial_year_id');
            abort_if($yearId === null, 404);
            $year = DB::table('financial_years')->where('id', $yearId)->lockForUpdate()->first();
            $activity = DB::table('aip_activities')->where('id', $id)->lockForUpdate()->first();
            abort_if(! $activity || ! $year, 404);
            if ($year->is_closed) throw ValidationException::withMessages(['description' => 'A closed financial year cannot be changed.']);
            $old = ['description' => $activity->description, 'level' => $activity->level, 'location' => $activity->location];
            $original = ['description' => $data['original_description'], 'level' => $data['original_level'] ?? null, 'location' => $data['original_location'] ?? null];
            if ($old !== $original) throw ValidationException::withMessages(['description' => 'This activity changed since you opened it. Reload and review the latest values.']);
            if ($old === $new) return;
            DB::table('aip_activities')->where('id', $id)->update([...$new, 'updated_at' => now()]);
            DB::table('aip_activity_audit_events')->insert(['aip_activity_id' => $id, 'actor_id' => $request->user()->id, 'action' => 'updated',
                'old_values' => json_encode($old, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                'new_values' => json_encode($new, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), 'created_at' => now(), 'updated_at' => now()]);
        });
        return redirect()->route('aip-activities.index');
    }
}
