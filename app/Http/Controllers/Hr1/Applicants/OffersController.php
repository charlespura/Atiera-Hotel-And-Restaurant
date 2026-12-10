<?php

namespace App\Http\Controllers\Hr1\Applicants;

use App\Hr1\Recruitment\PipelineService;
use App\Support\Access;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class OffersController
{
    private const FILTERS = ['', 'Pending Approval', 'Sent', 'Accepted', 'Declined'];

    public function __construct(private PipelineService $pipeline, private Access $access)
    {
    }

    public function index(Request $request): Response
    {
        $user = $request->user();
        abort_unless($user, 401);
        $requestedStatus = $request->string('status')->trim()->toString();
        $status = in_array($requestedStatus, self::FILTERS, true) ? $requestedStatus : '';
        $offers = $this->pipeline->offers($user, $status);
        foreach ($offers as &$offer) {
            $offer['can_review'] = (string) $offer['created_by'] !== (string) $user->user_id
                && $this->access->can($user, 'recruitment.offer.approve', ['department_id' => $offer['department_id']]);
        }
        unset($offer);

        return Inertia::render('hr1/applicants/offers', [
            'offers' => $offers,
            'status' => $status,
            'filters' => [
                ['value' => '', 'label' => 'All'],
                ['value' => 'Pending Approval', 'label' => 'Needs approval'],
                ['value' => 'Sent', 'label' => 'Sent'],
                ['value' => 'Accepted', 'label' => 'Accepted'],
                ['value' => 'Declined', 'label' => 'Declined'],
            ],
            'myUserId' => (string) $user->user_id,
        ]);
    }
}
