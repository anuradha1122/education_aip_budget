<?php

namespace App\Http\Controllers;

use App\Services\AipAllocationTransferService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class AipAllocationTransferController extends Controller
{
    public function index(Request $request)
    {
        $search = trim($request->string('search')->toString());
        $links = DB::table('aip_activity_offices as ao')
            ->join('aip_activities as a', 'a.id', '=', 'ao.aip_activity_id')
            ->join('financial_years as y', 'y.id', '=', 'a.financial_year_id')
            ->join('offices as o', 'o.id', '=', 'ao.office_id')
            ->join('aip_activity_funding_entries as f', 'f.aip_activity_id', '=', 'a.id')
            ->join('votes as v', 'v.id', '=', 'f.vote_id')
            ->join('funds as fund', 'fund.id', '=', 'f.fund_id')
            ->leftJoin('aip_allocations as al', 'al.aip_activity_office_id', '=', 'ao.id')
            ->where('y.is_closed', false)->where('o.is_active', true)
            ->orderByDesc('y.year')->orderBy('o.name')->orderBy('a.activity_number')
            ->get(['ao.id', 'a.activity_number', 'a.description', 'o.name as office', 'y.year', 'a.financial_year_id', 'f.vote_id', 'f.fund_id', 'v.code as vote', 'fund.code as fund', 'al.amount', 'al.revision']);
        $transfers = $this->transferQuery($search)->paginate(20)->withQueryString();
        return Inertia::render('aip-allocation-transfers/index', compact('links', 'transfers', 'search'));
    }

    private function transferQuery(string $search)
    {
        return DB::table('aip_allocation_transfers as t')
            ->join('aip_activity_offices as src', 'src.id', '=', 't.source_link_id')
            ->join('aip_activities as sa', 'sa.id', '=', 'src.aip_activity_id')
            ->join('offices as so', 'so.id', '=', 'src.office_id')
            ->join('aip_activity_offices as dst', 'dst.id', '=', 't.destination_link_id')
            ->join('aip_activities as da', 'da.id', '=', 'dst.aip_activity_id')
            ->join('offices as doff', 'doff.id', '=', 'dst.office_id')
            ->leftJoin('users as u', 'u.id', '=', 't.actor_id')
            ->when($search !== '', function ($query) use ($search) {
                $pattern = '%'.$search.'%';
                $query->where(function ($q) use ($pattern) {
                    $q->where('sa.activity_number', 'like', $pattern)
                      ->orWhere('da.activity_number', 'like', $pattern)
                      ->orWhere('so.name', 'like', $pattern)
                      ->orWhere('doff.name', 'like', $pattern)
                      ->orWhere('t.reason', 'like', $pattern);
                });
            })
            ->orderByDesc('t.id')->select(['t.id', 't.amount', 't.reason', 't.created_at', 'u.name as actor', 'sa.activity_number as source_activity', 'so.name as source_office', 'da.activity_number as destination_activity', 'doff.name as destination_office']);
    }

    public function excel(Request $request)
    {
        $validated = $request->validate(['search' => ['nullable', 'string', 'max:100']]);
        $search = trim($validated['search'] ?? '');
        return response()->streamDownload(function () use ($search) {
            $book = new Spreadsheet();
            try {
                $sheet = $book->getActiveSheet();
                $sheet->setTitle('Transfers');
                $headers = ['Date', 'Source office', 'Source activity', 'Destination office', 'Destination activity', 'Amount (Rs.)', 'Reason', 'Administrator'];
                foreach ($headers as $i => $value) $sheet->setCellValueExplicit(chr(65 + $i).'1', $value, DataType::TYPE_STRING);
                foreach ($this->transferQuery($search)->cursor() as $row) {
                    $values = [$row->created_at, $row->source_office, $row->source_activity, $row->destination_office, $row->destination_activity, $row->amount, $row->reason, $row->actor ?? ''];
                    $line = $sheet->getHighestRow() + 1;
                    foreach ($values as $i => $value) $sheet->setCellValueExplicit(chr(65 + $i).$line, (string) $value, DataType::TYPE_STRING);
                }
                (new Xlsx($book))->save('php://output');
            } finally {
                $book->disconnectWorksheets();
            }
        }, 'allocation-transfers.xlsx', ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'Cache-Control' => 'private, no-store']);
    }

    public function store(Request $request, AipAllocationTransferService $service)
    {
        $data = $request->validate([
            'source_id' => ['required', 'integer', 'min:1'], 'destination_id' => ['required', 'integer', 'min:1'],
            'amount' => ['required', 'string', 'max:20'], 'reason' => ['required', 'string', 'max:2000'],
            'source_revision' => ['required', 'integer', 'min:0'], 'destination_revision' => ['required', 'integer', 'min:0'],
        ]);
        $service->transfer((int) $data['source_id'], (int) $data['destination_id'], $data['amount'], $data['reason'], (int) $data['source_revision'], (int) $data['destination_revision'], $request->user());
        return redirect()->route('aip-allocation-transfers.index');
    }
}
