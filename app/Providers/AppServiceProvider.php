<?php

namespace App\Providers;

use App\Models\Proposal;
use Filament\Support\Facades\FilamentTimezone;
use Illuminate\Foundation\Events\DiagnosingHealth;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Database lưu giờ UTC, màn hình hiển thị giờ Việt Nam
        FilamentTimezone::set('Asia/Ho_Chi_Minh');

        Password::defaults(fn () => Password::min(12)->mixedCase()->numbers());

        // /up chỉ trả 200 khi đọc được database bằng role của app: script triển khai dựa vào đây để tự quay lui
        Event::listen(DiagnosingHealth::class, fn () => Proposal::query()->exists());
    }
}
