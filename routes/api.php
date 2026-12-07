<?php

use App\Http\Controllers\ActivityController;
use App\Http\Controllers\ReservationController;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;

Route::post('login', function (Request $request) {
    $data = $request->validate([
        'email' => ['required', 'email', 'max:255'],
        'password' => ['required', 'string', 'max:255'],
    ]);

    $user = User::where('email', strtolower($data['email']))->first();
    abort_unless($user && Hash::check($data['password'], $user->password) && $user->active, 401, 'Invalid credentials.');

    $token = $user->createToken('api', expiresAt: now()->addDay())->plainTextToken;

    return ['token' => explode('|', $token, 2)[1], 'user_id' => $user->uuid, 'role' => $user->role];
})->middleware('throttle:10,1');

Route::middleware(['auth:sanctum', App\Http\ActiveUser::class])->group(function () {
    Route::get('reservations', [ReservationController::class, 'index']);

    Route::middleware(App\Http\EmployeeOnly::class)->group(function () {
        Route::get('guests', function () {
            return User::where('role', 'guest')
                ->orderBy('name')->orderBy('id')
                ->select(['uuid', 'name'])->paginate(50);
        });
        Route::get('activities', [ActivityController::class, 'index']);
        Route::post('activities', [ActivityController::class, 'store']);
        Route::patch('activities/{activity}', [ActivityController::class, 'update']);
        Route::post('reservations', [ReservationController::class, 'store']);
    });
});
