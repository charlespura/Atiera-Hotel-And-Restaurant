<?php

namespace App\Http\Controllers\Hr1\Applicants;

use App\Hr1\Recruitment\PipelineService;
use App\Support\Access;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

final class PipelineController
{
    public function __construct(private PipelineService $pipeline)
    {
    }

    public function index(Request $request, Access $access): Response
    {
        Gate::authorize('recruitment.application.view');
        $postingId = $request->string('posting')->trim()->toString();
        $search = $request->string('q')->trim()->toString();
        $showClosed = $request->query('closed') === '1';
        $scope = $access->scope($request->user(), 'recruitment.application.view');
        $byStage = $this->pipeline->byStage($request->user(), $postingId, $search);
        $rows = array_merge(...array_values($byStage));

        return Inertia::render('hr1/applicants/pipeline', [
            'byStage' => $byStage,
            'postingId' => $postingId,
            'postings' => $this->pipeline->postings(),
            'rows' => $rows,
            'total' => count($rows),
            'search' => $search,
            'showClosed' => $showClosed,
            'scope' => $scope,
        ]);
    }
}
