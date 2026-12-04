<?php

namespace App\Http\Controllers;

use App\Models\AuditEvent;
use App\Support\Audit;
use App\Support\Results\MedalRules;
use App\Support\Results\ResultsBoard;
use App\Support\Results\ResultsExport;
use App\Support\Results\ResultsPublication;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class ResultsController extends Controller
{
    public function index(Request $request)
    {
        $board = ResultsBoard::build($request->user(), $this->options($request));
        $events = $board['host'] ? AuditEvent::whereIn('action', [ResultsPublication::PUBLISH, ResultsPublication::UNPUBLISH])->latest('id')->limit(10)->get() : collect();
        $pending = $board['host'] && ! $board['published'] ? ResultsPublication::pending() : [];

        return view('results.index', ['board' => $board, 'events' => $events, 'pending' => $pending, 'query' => $request->only(['delegation', 'section', 'sort', 'dir'])]);
    }

    public function csv(Request $request)
    {
        $board = ResultsBoard::build($request->user(), $this->options($request, true));

        return response(ResultsExport::csv($board), 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="results.csv"',
        ]);
    }

    public function xlsx(Request $request)
    {
        $board = ResultsBoard::build($request->user(), $this->options($request, true));

        return response(ResultsExport::xlsx($board), 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="results.xlsx"',
        ]);
    }

    public function pdf(Request $request)
    {
        $board = ResultsBoard::build($request->user(), $this->options($request, true));

        return Pdf::loadView('results.pdf', ['board' => $board])->setPaper('a4', 'landscape')->download('results.pdf');
    }

    public function publish(Request $request)
    {
        $data = $request->validate(['reason' => 'nullable|string|max:250']);
        $error = ResultsPublication::publish($request->user(), $data['reason'] ?? null);

        return redirect()->route('results.index')->with($error ? 'error' : 'success', $error ?? __('results.published_ok'));
    }

    public function unpublish(Request $request)
    {
        $data = $request->validate(['reason' => 'required|string|min:3|max:250']);
        $error = ResultsPublication::unpublish($request->user(), $data['reason']);

        return redirect()->route('results.index')->with($error ? 'error' : 'success', $error ?? __('results.hidden_again'));
    }

    public function medals(Request $request)
    {
        $data = $request->validate([
            'enabled' => 'sometimes|boolean',
            'gold' => 'required|numeric|min:0|max:100',
            'silver' => 'required|numeric|min:0|max:100',
            'bronze' => 'required|numeric|min:0|max:100',
            'honourable_mention' => 'sometimes|boolean',
        ]);
        if ($data['gold'] + $data['silver'] + $data['bronze'] > 100) {
            return back()->withErrors(['gold' => __('results.shares_over_100')])->withInput();
        }
        $before = MedalRules::get();
        $after = [
            'enabled' => $request->boolean('enabled'), 'gold' => (float) $data['gold'], 'silver' => (float) $data['silver'],
            'bronze' => (float) $data['bronze'], 'honourable_mention' => $request->boolean('honourable_mention'),
        ];
        DB::transaction(function () use ($before, $after) {
            MedalRules::save($after);
            Audit::record('results.medals', 'results', null, null, $before, $after);
        });

        return redirect()->route('results.index')->with('success', __('results.medal_rules_saved'));
    }

    /**
     * A file URL must never answer with the results page: bad ids give a plain 422, and a bad sort is
     * ignored (the board falls back to its default order).
     */
    private function options(Request $request, bool $export = false): array
    {
        if ($export) {
            $validator = Validator::make($request->query(), ['delegation' => 'nullable|integer|min:1', 'section' => 'nullable|integer|min:1']);
            abort_if($validator->fails(), 422, $validator->errors()->first());
            $query = $request->query();
            $sort = $query['sort'] ?? null;
            $dir = $query['dir'] ?? null;

            return array_map(fn ($v) => $v === null || $v === '' ? null : $v, [
                'delegation' => $query['delegation'] ?? null,
                'section' => $query['section'] ?? null,
                'sort' => is_string($sort) && in_array($sort, ResultsBoard::SORTS, true) ? $sort : null,
                'dir' => is_string($dir) && in_array($dir, ['asc', 'desc'], true) ? $dir : null,
            ]);
        }

        $data = $request->validate([
            'delegation' => 'nullable|integer|min:1',
            'section' => 'nullable|integer|min:1',
            'sort' => ['nullable', Rule::in(ResultsBoard::SORTS)],
            'dir' => ['nullable', Rule::in(['asc', 'desc'])],
        ]);

        return array_map(fn ($v) => $v === null || $v === '' ? null : $v, $data);
    }
}
