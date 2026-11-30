<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\AgentStayRequest;
use App\Http\Requests\BecomeAgentRequest;
use App\Models\Accommodation;
use App\Models\StayBookingDetail;
use App\Models\StayPolicy;
use App\Models\TravelAgent;
use App\Services\StayAvailabilityService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * R10: the Travel Agent actor. An agent lists stays (which appear in the stay search at once),
 * sets each stay's policy and rooms, and sees the bookings of their stays.
 */
class AgentController extends Controller
{
    public function __construct(private StayAvailabilityService $availability) {}

    public function profile(Request $request): JsonResponse
    {
        $user = $request->user();

        return response()->json([
            'is_agent' => TravelAgent::isAgent($user),
            'profile' => TravelAgent::where('user_id', $user->id)->first(),
        ]);
    }

    public function becomeAgent(BecomeAgentRequest $request): JsonResponse
    {
        $user = $request->user();

        if ($user->role === 'admin') {
            throw ValidationException::withMessages(['agency_name' => 'An administrator account cannot also be a travel agent.']);
        }

        $profile = DB::transaction(function () use ($user, $request): TravelAgent {
            $profile = TravelAgent::firstOrNew(['user_id' => $user->id]);
            $profile->fill($request->validated());
            $profile->user()->associate($user);
            $profile->save();
            $user->forceFill(['role' => TravelAgent::ROLE])->save();

            return $profile;
        });

        return response()->json(['is_agent' => true, 'profile' => $profile], 201);
    }

    public function stays(Request $request): JsonResponse
    {
        $stays = Accommodation::where('agent_id', $request->user()->id)
            ->with('destination:id,name,country')
            ->orderBy('name')
            ->get();

        return response()->json($stays->map(fn (Accommodation $stay): array => $this->present($stay))->values());
    }

    public function store(AgentStayRequest $request): JsonResponse
    {
        $stay = DB::transaction(function () use ($request): Accommodation {
            $stay = new Accommodation($request->listing() + ['rating' => 0, 'review_count' => 0]);
            $stay->forceFill(['agent_id' => $request->user()->id])->save();
            StayPolicy::create(['accommodation_id' => $stay->id] + $request->policy());

            return $stay;
        });

        return response()->json($this->present($stay->load('destination:id,name,country')), 201);
    }

    public function update(AgentStayRequest $request, Accommodation $accommodation): JsonResponse
    {
        $this->authorizeListing($request, $accommodation);
        $policy = $request->policy();
        $busiest = $this->busiestFutureNight($accommodation);

        if ($policy['total_rooms'] < $busiest) {
            throw ValidationException::withMessages([
                'total_rooms' => "{$busiest} rooms are already booked on the busiest upcoming night, so the stay needs at least {$busiest}.",
            ]);
        }

        DB::transaction(function () use ($request, $accommodation, $policy): void {
            $accommodation->update($request->listing());
            StayPolicy::updateOrCreate(['accommodation_id' => $accommodation->id], $policy);
        });

        return response()->json($this->present($accommodation->fresh('destination:id,name,country')));
    }

    public function destroy(Request $request, Accommodation $accommodation): JsonResponse
    {
        $this->authorizeListing($request, $accommodation);

        if ($this->upcomingBookings($accommodation) > 0) {
            throw ValidationException::withMessages(['listing' => 'This stay has upcoming bookings, so it cannot be removed.']);
        }

        $accommodation->delete();

        return response()->json(['message' => 'Listing removed']);
    }

    /**
     * Bookings of the agent's stays, upcoming first.
     */
    public function bookings(Request $request): JsonResponse
    {
        $details = StayBookingDetail::query()
            ->whereHas('accommodation', fn ($query) => $query->where('agent_id', $request->user()->id))
            ->with(['booking:id,user_id,status,confirmation_number,start_at,end_at,price', 'booking.user:id,name', 'accommodation:id,name'])
            ->orderBy('check_in')
            ->get();

        return response()->json($details->map(fn (StayBookingDetail $detail): array => [
            'booking_id' => $detail->booking_id,
            'stay' => $detail->accommodation?->name,
            'guest_name' => $detail->booking?->user?->name,
            'check_in' => $detail->check_in->format('Y-m-d'),
            'check_out' => $detail->check_out->format('Y-m-d'),
            'guests' => $detail->guests,
            'rooms' => $detail->rooms,
            'total' => $detail->total,
            'status' => $detail->booking?->status,
            'confirmation_number' => $detail->booking?->confirmation_number,
            'cancellation_fee' => $detail->cancellation_fee,
        ])->values());
    }

    private function authorizeListing(Request $request, Accommodation $accommodation): void
    {
        abort_unless((int) $accommodation->agent_id === (int) $request->user()->id, 403, 'You can only manage your own listings.');
    }

    private function upcomingBookings(Accommodation $stay): int
    {
        return StayBookingDetail::where('accommodation_id', $stay->id)
            ->whereNull('cancelled_at')
            ->where('check_out', '>', now()->toDateString())
            ->whereHas('booking', fn ($query) => $query->where('status', '!=', 'cancelled'))
            ->count();
    }

    private function busiestFutureNight(Accommodation $stay): int
    {
        $lastCheckOut = StayBookingDetail::where('accommodation_id', $stay->id)
            ->whereNull('cancelled_at')
            ->where('check_out', '>', now()->toDateString())
            ->max('check_out');

        return $lastCheckOut === null ? 0 : $this->availability->roomsBooked($stay, now()->toDateString(), (string) $lastCheckOut);
    }

    /**
     * @return array<string, mixed>
     */
    private function present(Accommodation $stay): array
    {
        return $stay->toArray() + [
            'policy' => StayPolicy::forStay($stay)->summary(),
            'upcoming_bookings' => $this->upcomingBookings($stay),
            'rooms_booked_tonight' => $this->availability->roomsBooked($stay, now()->toDateString(), now()->addDay()->toDateString()),
        ];
    }
}
