<?php

namespace App\Console\Commands;

use App\Http\Controllers\ActivityController;
use App\Models\Activity;
use App\Models\User;
use App\Services\ReservationBooking;
use App\Services\XlsxReader;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class ImportWorkbooks extends Command
{
    protected $signature = 'nostium:import {users} {activities} {reservations}';
    protected $description = 'Import users, activities and reservations from three Excel workbooks';

    public function handle(XlsxReader $reader, ReservationBooking $booking): int
    {
        $datasets = [
            'users' => ['ID', 'Naam', 'Email', 'Wachtwoord', 'Rol', 'Actief'],
            'activities' => ['Naam', 'Beschrijving', 'Prijs', 'Min Personen', 'Max Personen', 'Duur (minuten)', 'Actief'],
            'reservations' => ['ID', 'Activiteit', 'Gast', 'Personen', 'Start', 'Einde', 'Aangemaakt door'],
        ];

        // Read all headers before writing anything, so a wrong file fails the whole invocation.
        $workbooks = [];
        try {
            foreach ($datasets as $dataset => $headers) {
                $rows = $reader->rows($this->argument($dataset), $headers);
                $rows->rewind();
                $workbooks[$dataset] = $rows;
            }
        } catch (RuntimeException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        foreach ($workbooks as $dataset => $rows) {
            $counts = ['imported' => 0, 'existing' => 0, 'invalid' => 0];
            foreach ($rows as $number => $row) {
                try {
                    $imported = match ($dataset) {
                        'users' => $this->importUser($row),
                        'activities' => $this->importActivity($row),
                        'reservations' => $this->importReservation($row, $booking, $number),
                    };
                    $counts[$imported ? 'imported' : 'existing']++;
                } catch (ValidationException $exception) {
                    $counts['invalid']++;
                    $this->warn(sprintf('%s row %d: %s', $dataset, $number, implode(' ', array_merge(...array_values($exception->errors())))));
                } catch (ConflictHttpException $exception) {
                    $counts['invalid']++;
                    $this->warn(sprintf('%s row %d: %s', $dataset, $number, $exception->getMessage()));
                }
            }

            $this->info(sprintf('%s: %d imported, %d existing, %d invalid', $dataset, ...array_values($counts)));
        }

        return self::SUCCESS;
    }

    private function importUser(array $row): bool
    {
        $data = Validator::make([
            'source_id' => $this->text($row['ID']),
            'name' => $this->text($row['Naam']),
            'email' => strtolower($this->text($row['Email'])),
            'password' => $row['Wachtwoord'],
            'role' => $this->text($row['Rol']),
            'active' => $this->boolean($row['Actief']),
        ], [
            'source_id' => ['required', 'string', 'max:255'],
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'string', 'max:255', Password::min(5)->mixedCase()->numbers()->symbols()],
            'role' => ['required', 'in:employee,guest'],
            'active' => ['required', 'boolean'],
        ])->validate();

        if (User::where('email', $data['email'])->exists()) {
            return false;
        }
        if (User::where('source_id', $data['source_id'])->exists()) {
            throw ValidationException::withMessages(['source_id' => 'The user source ID is already in use.']);
        }

        $data['password'] = Hash::make($data['password']);
        User::create($data);

        return true;
    }

    private function importActivity(array $row): bool
    {
        $price = Validator::make(['price' => $row['Prijs']], [
            'price' => ['required', 'integer', 'min:0', 'max:9999999999'],
        ])->validate();
        $cents = (int) $price['price'];

        $data = [
            'name' => $this->text($row['Naam']),
            'description' => $this->text($row['Beschrijving']) ?: null,
            'price' => sprintf('%d.%02d', intdiv($cents, 100), $cents % 100),
            'min_people' => $row['Min Personen'],
            'max_people' => $row['Max Personen'],
            'duration_minutes' => $row['Duur (minuten)'],
            'active' => $this->boolean($row['Actief']),
        ];

        $existing = Activity::where('name', $data['name'])->first();
        $data = Validator::make($data, ActivityController::rules($existing))->validate();

        if ($existing) {
            return false;
        }
        Activity::create($data);

        return true;
    }

    private function importReservation(array $row, ReservationBooking $booking, int $number): bool
    {
        $data = Validator::make([
            'source_id' => $this->text($row['ID']),
            'activity_name' => $this->text($row['Activiteit']),
            'guest_email' => strtolower($this->text($row['Gast'])),
            'people' => $row['Personen'],
            'starts_at' => $this->text($row['Start']),
            'ends_at' => $this->text($row['Einde']),
        ], [
            'source_id' => ['required', 'string', 'max:255'],
            'activity_name' => ['required', 'string', 'max:255'],
            'guest_email' => ['required', 'email', 'max:255'],
            'people' => ['required', 'integer', 'min:1'],
            'starts_at' => ['required', 'date', ReservationBooking::TIMESTAMP_RULE],
            'ends_at' => ['required', 'date', ReservationBooking::TIMESTAMP_RULE],
        ])->validate();

        $guest = User::where('email', $data['guest_email'])->where('role', 'guest')->first();
        $activity = Activity::where('name', $data['activity_name'])->first();
        if (! $guest || ! $activity) {
            throw ValidationException::withMessages([
                'relationship' => ! $guest ? 'The guest was not found.' : 'The activity was not found.',
            ]);
        }

        $creatorId = $this->text($row['Aangemaakt door']);
        $creator = $creatorId === '' ? null : User::where('source_id', $creatorId)->first();
        $reservation = $booking->create($data, $guest, $activity, $creator, importing: true);
        if ($reservation && $creatorId !== '' && ! $creator) {
            $this->warn("reservations row {$number}: creator could not be linked.");
        }

        return $reservation !== null;
    }

    private function text(mixed $value): string
    {
        return is_string($value) ? trim($value) : '';
    }

    private function boolean(mixed $value): ?bool
    {
        return match (is_string($value) ? strtoupper(trim($value)) : $value) {
            true, '1', 'TRUE', 'JA', 'YES' => true,
            false, '0', 'FALSE', 'NEE', 'NO' => false,
            default => null,
        };
    }
}
