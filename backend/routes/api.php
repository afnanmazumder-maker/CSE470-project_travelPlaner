<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\BudgetController;
use App\Http\Controllers\Api\DestinationController;
use App\Http\Controllers\Api\ExpenseController;
use App\Http\Controllers\Api\PreferenceController;
use App\Http\Controllers\Api\RecommendationController;

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');

Route::get('/health', function () {
    return ['status' => 'ok'];
});

Route::post('/register', [AuthController::class, 'register']);

Route::post('/login', [AuthController::class, 'login']);

Route::middleware('auth:sanctum')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);

    Route::get('/preferences', [PreferenceController::class, 'show']);
    Route::put('/preferences', [PreferenceController::class, 'update']);
    Route::post('/preferences/skip', [PreferenceController::class, 'skip']);

    Route::get('/recommendations', [RecommendationController::class, 'index']);
    Route::post('/attractions/{attraction}/feedback', [RecommendationController::class, 'feedback']);

    Route::post('/budgets/estimate', [BudgetController::class, 'estimate']);
    Route::get('/budgets/{budget}/suggestions', [BudgetController::class, 'suggestions']);
    Route::apiResource('budgets', BudgetController::class);
    Route::post('/budgets/{budget}/expenses', [ExpenseController::class, 'store']);
    Route::delete('/budgets/{budget}/expenses/{expense}', [ExpenseController::class, 'destroy']);
});

Route::get('/destinations', [DestinationController::class, 'index']);
Route::get('/destinations/{destination}', [DestinationController::class, 'show']);

// R15: language helper and cultural tips (browsing is public, favorites need a login).
Route::get('/phrases/languages', [\App\Http\Controllers\Api\PhraseController::class, 'languages']);
Route::get('/phrases', [\App\Http\Controllers\Api\PhraseController::class, 'index']);
Route::get('/cultural-tips/countries', [\App\Http\Controllers\Api\PhraseController::class, 'countries']);
Route::get('/cultural-tips', [\App\Http\Controllers\Api\PhraseController::class, 'tips']);
Route::middleware('auth:sanctum')->group(function () {
    Route::get('/phrases/favorites', [\App\Http\Controllers\Api\PhraseController::class, 'favorites']);
    Route::post('/phrases/{phrase}/favorite', [\App\Http\Controllers\Api\PhraseController::class, 'favorite']);
    Route::delete('/phrases/{phrase}/favorite', [\App\Http\Controllers\Api\PhraseController::class, 'unfavorite']);
});

// R9: flight and stay search, price alerts and bookings (flight data is admin-managed).
Route::middleware('auth:sanctum')->group(function () {
    Route::get('/flights/options', [\App\Http\Controllers\Api\FlightController::class, 'options']);
    Route::get('/flights/search', [\App\Http\Controllers\Api\FlightController::class, 'search']);
    Route::post('/flights/multi-city', [\App\Http\Controllers\Api\FlightController::class, 'multiCity']);
    Route::get('/flights/price-calendar', [\App\Http\Controllers\Api\FlightController::class, 'priceCalendar']);
    Route::get('/price-alerts', [\App\Http\Controllers\Api\FlightController::class, 'alerts']);
    Route::post('/price-alerts', [\App\Http\Controllers\Api\FlightController::class, 'storeAlert']);
    Route::delete('/price-alerts/{priceAlert}', [\App\Http\Controllers\Api\FlightController::class, 'destroyAlert']);
    Route::get('/stays/options', [\App\Http\Controllers\Api\AccommodationController::class, 'options']);
    Route::get('/stays/search', [\App\Http\Controllers\Api\AccommodationController::class, 'search']);
    Route::get('/stays/{accommodation}', [\App\Http\Controllers\Api\AccommodationController::class, 'show']);
    Route::apiResource('bookings', \App\Http\Controllers\Api\BookingController::class);

    Route::middleware(\App\Http\Middleware\EnsureUserIsAdmin::class)->prefix('admin')->group(function () {
        Route::get('/flights', [\App\Http\Controllers\Api\FlightController::class, 'adminIndex']);
        Route::post('/flights', [\App\Http\Controllers\Api\FlightController::class, 'adminStore']);
        Route::put('/flights/{flight}', [\App\Http\Controllers\Api\FlightController::class, 'adminUpdate']);
        Route::delete('/flights/{flight}', [\App\Http\Controllers\Api\FlightController::class, 'adminDestroy']);
    });
});

// R8: spend plan vs actual and the variance report (expenses are added through R7's expense routes).
Route::middleware('auth:sanctum')->group(function () {
    Route::get('/currencies', [\App\Http\Controllers\Api\SpendTrackerController::class, 'currencies']);
    Route::get('/budgets/{budget}/deviation', [\App\Http\Controllers\Api\SpendTrackerController::class, 'show']);
    Route::put('/budgets/{budget}/tracking', [\App\Http\Controllers\Api\SpendTrackerController::class, 'updateTracking']);
    Route::get('/budgets/{budget}/variance-report', [\App\Http\Controllers\Api\SpendTrackerController::class, 'report']);
    Route::get('/budgets/{budget}/variance-report.csv', [\App\Http\Controllers\Api\SpendTrackerController::class, 'reportCsv']);
});

// R16: group trip collaboration (members, invites, shared itinerary, votes, comments, history).
Route::get('/invites/{token}', [\App\Http\Controllers\Api\TripMemberController::class, 'showInvite']);
Route::middleware('auth:sanctum')->group(function () {
    Route::get('/trips', [\App\Http\Controllers\Api\TripMemberController::class, 'trips']);
    Route::post('/invites/{token}/accept', [\App\Http\Controllers\Api\TripMemberController::class, 'accept']);
    Route::get('/budgets/{budget}/members', [\App\Http\Controllers\Api\TripMemberController::class, 'index']);
    Route::post('/budgets/{budget}/invites', [\App\Http\Controllers\Api\TripMemberController::class, 'store']);
    Route::patch('/budgets/{budget}/members/{member}', [\App\Http\Controllers\Api\TripMemberController::class, 'update']);
    Route::delete('/budgets/{budget}/members/{member}', [\App\Http\Controllers\Api\TripMemberController::class, 'destroy']);
    Route::get('/budgets/{budget}/board', [\App\Http\Controllers\Api\ItineraryBoardController::class, 'show']);
    Route::get('/budgets/{budget}/activity', [\App\Http\Controllers\Api\ItineraryBoardController::class, 'activity']);
    Route::post('/budgets/{budget}/items/{booking}/comments', [\App\Http\Controllers\Api\CommentController::class, 'store']);
    Route::put('/budgets/{budget}/items/{booking}/vote', [\App\Http\Controllers\Api\CommentController::class, 'vote']);
    Route::delete('/comments/{comment}', [\App\Http\Controllers\Api\CommentController::class, 'destroy']);
});

// R6: visa and entry requirement checker (checking is public; saved passport, trip warning and admin need a login).
Route::get('/visa/countries', [\App\Http\Controllers\Api\VisaController::class, 'countries']);
Route::get('/visa/check', [\App\Http\Controllers\Api\VisaController::class, 'check']);
Route::middleware('auth:sanctum')->group(function () {
    Route::get('/visa/passport', [\App\Http\Controllers\Api\VisaController::class, 'passport']);
    Route::put('/visa/passport', [\App\Http\Controllers\Api\VisaController::class, 'updatePassport']);
    Route::get('/budgets/{budget}/visa', [\App\Http\Controllers\Api\VisaController::class, 'budget']);

    Route::middleware(\App\Http\Middleware\EnsureUserIsAdmin::class)->prefix('admin')->group(function () {
        Route::apiResource('visa-requirements', \App\Http\Controllers\Api\VisaAdminController::class)->except('show');
    });
});

// R18: notifications inbox, reminder settings, on-demand reminder scan and the trip timeline.
Route::middleware('auth:sanctum')->group(function () {
    Route::get('/notifications', [\App\Http\Controllers\Api\NotificationController::class, 'index']);
    Route::get('/notifications/unread-count', [\App\Http\Controllers\Api\NotificationController::class, 'unreadCount']);
    Route::post('/notifications/read-all', [\App\Http\Controllers\Api\NotificationController::class, 'markAllRead']);
    Route::post('/notifications/{notification}/read', [\App\Http\Controllers\Api\NotificationController::class, 'markRead']);
    Route::delete('/notifications/{notification}', [\App\Http\Controllers\Api\NotificationController::class, 'destroy']);
    Route::get('/notification-settings', [\App\Http\Controllers\Api\NotificationController::class, 'settings']);
    Route::put('/notification-settings', [\App\Http\Controllers\Api\NotificationController::class, 'updateSettings']);
    Route::post('/reminders/run', [\App\Http\Controllers\Api\NotificationController::class, 'runReminders']);
    Route::get('/timeline', [\App\Http\Controllers\Api\TimelineController::class, 'index']);
    Route::get('/budgets/{budget}/timeline', [\App\Http\Controllers\Api\TimelineController::class, 'budget']);
});

// R10: stay price breakdown, shortlist, side-by-side comparison, booking with policy deadlines and room
// availability, and cancelling or changing booked stays.
Route::middleware('auth:sanctum')->group(function () {
    Route::get('/stays/{accommodation}/quote', [\App\Http\Controllers\Api\StayComparisonController::class, 'quote']);
    Route::post('/stays/{accommodation}/book', [\App\Http\Controllers\Api\StayComparisonController::class, 'book']);
    Route::get('/stay-compare', [\App\Http\Controllers\Api\StayComparisonController::class, 'compare']);
    Route::get('/stay-shortlist', [\App\Http\Controllers\Api\StayShortlistController::class, 'index']);
    Route::post('/stay-shortlist', [\App\Http\Controllers\Api\StayShortlistController::class, 'store']);
    Route::put('/stay-shortlist/{stayShortlistItem}', [\App\Http\Controllers\Api\StayShortlistController::class, 'update']);
    Route::delete('/stay-shortlist/{stayShortlistItem}', [\App\Http\Controllers\Api\StayShortlistController::class, 'destroy']);
    Route::get('/stay-bookings', [\App\Http\Controllers\Api\StayBookingController::class, 'index']);
    Route::get('/stay-bookings/{booking}/cancellation', [\App\Http\Controllers\Api\StayBookingController::class, 'cancellation']);
    Route::post('/stay-bookings/{booking}/cancel', [\App\Http\Controllers\Api\StayBookingController::class, 'cancel']);
    Route::put('/stay-bookings/{booking}/dates', [\App\Http\Controllers\Api\StayBookingController::class, 'changeDates']);

    // R10 Travel Agent: become an agent, then manage your own stay listings and see their bookings.
    Route::get('/agent/profile', [\App\Http\Controllers\Api\AgentController::class, 'profile']);
    Route::post('/agent/profile', [\App\Http\Controllers\Api\AgentController::class, 'becomeAgent']);
    Route::middleware(\App\Http\Middleware\EnsureUserIsTravelAgent::class)->prefix('agent')->group(function () {
        Route::get('/stays', [\App\Http\Controllers\Api\AgentController::class, 'stays']);
        Route::post('/stays', [\App\Http\Controllers\Api\AgentController::class, 'store']);
        Route::put('/stays/{accommodation}', [\App\Http\Controllers\Api\AgentController::class, 'update']);
        Route::delete('/stays/{accommodation}', [\App\Http\Controllers\Api\AgentController::class, 'destroy']);
        Route::get('/bookings', [\App\Http\Controllers\Api\AgentController::class, 'bookings']);
    });
});

// R1: trip management (create, view, edit, duplicate, archive) and R5: the smart itinerary.
// Under /my-trips because /trips already belongs to the R16 group trips.
Route::middleware('auth:sanctum')->prefix('my-trips')->group(function () {
    Route::get('/', [\App\Http\Controllers\Api\TripController::class, 'index']);
    Route::post('/', [\App\Http\Controllers\Api\TripController::class, 'store']);
    Route::get('/{trip}', [\App\Http\Controllers\Api\TripController::class, 'show']);
    Route::put('/{trip}', [\App\Http\Controllers\Api\TripController::class, 'update']);
    Route::delete('/{trip}', [\App\Http\Controllers\Api\TripController::class, 'destroy']);
    Route::post('/{trip}/duplicate', [\App\Http\Controllers\Api\TripController::class, 'duplicate']);
    Route::post('/{trip}/archive', [\App\Http\Controllers\Api\TripController::class, 'archive']);
    Route::delete('/{trip}/archive', [\App\Http\Controllers\Api\TripController::class, 'restore']);

    Route::get('/{trip}/holidays', [\App\Http\Controllers\Api\TripHolidayController::class, 'show']);

    // R11: trip map with routes and travel times. R12: weather forecast and best time to visit.
    Route::get('/{trip}/map', [\App\Http\Controllers\Api\RouteController::class, 'show']);
    Route::get('/{trip}/weather', [\App\Http\Controllers\Api\WeatherController::class, 'show']);

    Route::get('/{trip}/itinerary', [\App\Http\Controllers\Api\ItineraryController::class, 'show']);
    Route::post('/{trip}/itinerary/generate', [\App\Http\Controllers\Api\ItineraryController::class, 'generate']);
    Route::post('/{trip}/itinerary/days/{dayNumber}/regenerate', [\App\Http\Controllers\Api\ItineraryController::class, 'regenerateDay'])->whereNumber('dayNumber');
    Route::post('/{trip}/itinerary/items', [\App\Http\Controllers\Api\ItineraryController::class, 'storeItem']);
    Route::patch('/{trip}/itinerary/items/{item}', [\App\Http\Controllers\Api\ItineraryController::class, 'moveItem']);
    Route::delete('/{trip}/itinerary/items/{item}', [\App\Http\Controllers\Api\ItineraryController::class, 'destroyItem']);
});

// Account: the traveler's own name, photo and password. The email is shown but cannot be changed.
// POST (not PUT) for the profile, because PHP does not read multipart bodies on PUT.
Route::middleware('auth:sanctum')->prefix('account')->group(function () {
    Route::post('/', [\App\Http\Controllers\Api\AccountController::class, 'update']);
    Route::put('/password', [\App\Http\Controllers\Api\AccountController::class, 'password']);
});
