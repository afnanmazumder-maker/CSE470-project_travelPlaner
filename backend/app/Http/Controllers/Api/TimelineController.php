<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\TimelineRequest;
use App\Models\Budget;
use App\Services\TimelineService;
use App\Services\TripMemberService;
use Illuminate\Http\JsonResponse;

/**
 * R18: one timeline of flights, stays, activities and deadlines, for all the
 * traveler's bookings or for one trip (an R7 budget, shared with R16 members).
 */
class TimelineController extends Controller
{
    public function __construct(private TimelineService $timeline) {}

    public function index(TimelineRequest $request): JsonResponse
    {
        return response()->json(
            $this->timeline->forUser($request->user(), $request->boolean('include_past'))
        );
    }

    public function budget(TimelineRequest $request, Budget $budget, TripMemberService $trips): JsonResponse
    {
        abort_unless($trips->canView($budget, $request->user()), 403, 'You are not on this trip.');

        return response()->json(
            ['trip' => ['id' => $budget->id, 'title' => $budget->title]]
                + $this->timeline->forBudget($budget, $request->boolean('include_past'))
        );
    }
}
