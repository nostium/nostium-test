<?php

namespace App\Http\Controllers;

use App\Models\Activity;
use App\Models\Reservation;
use App\Models\User;
use App\Services\ReservationBooking;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ReservationController
{
    public function index(Request $request)
    {
        $reservations = Reservation::with(['guest', 'activity'])->orderBy('starts_at')->orderBy('id');

        if (! $request->user()->isEmployee()) {
            $reservations->where('user_id', $request->user()->id);
        }

        return $reservations->paginate(50)->through(fn (Reservation $reservation) => $reservation->publicData());
    }

    public function store(Request $request, ReservationBooking $booking)
    {
        $data = $request->validate([
            'guest_id' => ['bail', 'required', 'uuid', Rule::exists('users', 'uuid')->where('role', 'guest')],
            'activity_id' => ['bail', 'required', 'uuid', Rule::exists('activities', 'uuid')],
            'people' => ['required', 'integer', 'min:1'],
            'starts_at' => ['required', 'date', ReservationBooking::TIMESTAMP_RULE],
            'ends_at' => ['required', 'date', ReservationBooking::TIMESTAMP_RULE],
        ]);

        $guest = User::where('uuid', $data['guest_id'])->firstOrFail();
        $activity = Activity::where('uuid', $data['activity_id'])->firstOrFail();
        $reservation = $booking->create($data, $guest, $activity, $request->user());

        return response()->json($reservation->publicData(), 201);
    }
}
