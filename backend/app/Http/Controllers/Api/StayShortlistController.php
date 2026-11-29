<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreShortlistItemRequest;
use App\Http\Requests\UpdateShortlistItemRequest;
use App\Models\Budget;
use App\Models\StayShortlistItem;
use App\Models\User;
use App\Services\StayQuoteService;
use App\Services\TripMemberService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * R10: the stays a traveler is considering. Items saved for a group trip (R16)
 * are shared with its members; owners and editors can add or remove them.
 */
class StayShortlistController extends Controller
{
    public function __construct(private StayQuoteService $quotes, private TripMemberService $trips) {}

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate(['budget_id' => ['nullable', 'integer', 'exists:budgets,id']]);
        $user = $request->user();
        $budget = isset($data['budget_id']) ? Budget::findOrFail($data['budget_id']) : null;

        abort_if($budget !== null && ! $this->trips->canView($budget, $user), 403, 'You are not on this trip.');

        $items = StayShortlistItem::query()
            ->when($budget, fn ($query) => $query->where('budget_id', $budget->id), fn ($query) => $query->where('user_id', $user->id))
            ->with(['accommodation.destination:id,name,country', 'user:id,name', 'budget:id,title,user_id'])
            ->latest()
            ->latest('id')
            ->get();

        return response()->json($items->map(fn (StayShortlistItem $item): array => $this->present($item, $user))->values());
    }

    public function store(StoreShortlistItemRequest $request): JsonResponse
    {
        $data = $request->validated();
        $user = $request->user();
        $this->authorizeTrip($data['budget_id'] ?? null, $user);

        $item = StayShortlistItem::query()
            ->where('user_id', $user->id)
            ->where('accommodation_id', $data['accommodation_id'])
            ->when(isset($data['budget_id']), fn ($query) => $query->where('budget_id', $data['budget_id']), fn ($query) => $query->whereNull('budget_id'))
            ->first() ?? new StayShortlistItem;

        $created = ! $item->exists;
        $item->fill([
            'accommodation_id' => $data['accommodation_id'],
            'budget_id' => $data['budget_id'] ?? null,
            'check_in' => $data['check_in'],
            'check_out' => $data['check_out'],
            'guests' => $data['guests'],
            'rooms' => $data['rooms'] ?? 1,
            'note' => $data['note'] ?? $item->note,
        ]);
        $item->user()->associate($user);
        $item->save();

        return response()->json($this->present($item->load(['accommodation.destination:id,name,country', 'user:id,name', 'budget:id,title,user_id']), $user), $created ? 201 : 200);
    }

    public function update(UpdateShortlistItemRequest $request, StayShortlistItem $stayShortlistItem): JsonResponse
    {
        Gate::authorize('manage', $stayShortlistItem);
        $data = $request->validated();

        $stayShortlistItem->update([
            'check_in' => $data['check_in'],
            'check_out' => $data['check_out'],
            'guests' => $data['guests'],
            'rooms' => $data['rooms'] ?? 1,
            'note' => array_key_exists('note', $data) ? $data['note'] : $stayShortlistItem->note,
        ]);

        return response()->json($this->present($stayShortlistItem->load(['accommodation.destination:id,name,country', 'user:id,name', 'budget:id,title,user_id']), $request->user()));
    }

    public function destroy(StayShortlistItem $stayShortlistItem): JsonResponse
    {
        Gate::authorize('manage', $stayShortlistItem);
        $stayShortlistItem->delete();

        return response()->json(['message' => 'Removed from the shortlist']);
    }

    private function authorizeTrip(?int $budgetId, User $user): void
    {
        if ($budgetId !== null) {
            abort_unless($this->trips->canEdit(Budget::findOrFail($budgetId), $user), 403,
                'Only the trip owner or an editor can shortlist stays for this trip.');
        }
    }

    /**
     * The item with a fresh price quote; dates already passed get no quote.
     *
     * @return array<string, mixed>
     */
    private function present(StayShortlistItem $item, User $viewer): array
    {
        $datesPassed = $item->check_in->lt(now()->startOfDay());

        return $item->toArray() + [
            'dates_passed' => $datesPassed,
            'can_edit' => Gate::forUser($viewer)->allows('manage', $item),
            'quote' => $datesPassed ? null : $this->quotes->quote(
                $item->accommodation, $item->check_in->format('Y-m-d'), $item->check_out->format('Y-m-d'), $item->guests, $item->rooms
            ),
        ];
    }
}
