<?php

namespace App\Services;

use App\Models\Activity;
use App\Models\Reservation;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class ReservationBooking
{
    public const TIMESTAMP_RULE = 'regex:/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:Z|[+-]\d{2}:\d{2})$/D';

    public function create(array $data, User $guest, Activity $activity, ?User $creator, bool $importing = false): ?Reservation
    {
        return DB::transaction(function () use ($data, $guest, $activity, $creator, $importing) {
            // Acquire SQLite's write lock before reading any reservation data.
            DB::table('reservation_resources')->where('id', 1)->increment('version');

            if ($importing && Reservation::where('source_id', $data['source_id'])->exists()) {
                return null;
            }

            $activity->refresh();
            if (! $importing && ! $activity->active) {
                throw ValidationException::withMessages(['activity_id' => 'This activity is inactive.']);
            }

            if ($data['people'] < $activity->min_people || $data['people'] > $activity->max_people) {
                throw ValidationException::withMessages(['people' => 'The group size is outside the activity capacity.']);
            }

            $start = $this->utc($data['starts_at']);
            $end = $this->utc($data['ends_at']);
            if ($start >= $end) {
                throw ValidationException::withMessages(['ends_at' => 'The end must be after the start.']);
            }

            if (Reservation::where('starts_at', '<', $end)->where('ends_at', '>', $start)->exists()) {
                throw new ConflictHttpException('This time window overlaps an existing reservation.');
            }

            return Reservation::create([
                'source_id' => $data['source_id'] ?? null,
                'user_id' => $guest->id,
                'activity_id' => $activity->id,
                'created_by' => $creator?->id,
                'people' => $data['people'],
                'starts_at' => $start,
                'ends_at' => $end,
            ]);
        }, 3);
    }

    private function utc(string $value): string
    {
        return (new \DateTimeImmutable($value))->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }
}
