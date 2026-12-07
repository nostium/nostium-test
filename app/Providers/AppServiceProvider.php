<?php

namespace App\Providers;

use Illuminate\Support\Facades\Session;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        // Laravel's response factory resolves a session handler even for stateless JSON responses.
        Session::extend('stateless', fn () => new class implements \SessionHandlerInterface {
            public function open(string $path, string $name): bool { return true; }
            public function close(): bool { return true; }
            public function read(string $id): string { return ''; }
            public function write(string $id, string $data): bool { return true; }
            public function destroy(string $id): bool { return true; }
            public function gc(int $max_lifetime): int { return 0; }
            public function create_sid(): string { return bin2hex(random_bytes(20)); }
            public function validateId(string $id): bool { return false; }
            public function updateTimestamp(string $id, string $data): bool { return true; }
        });
    }
}
